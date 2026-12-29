<?php

namespace App\Controllers\Api;

use App\Libraries\ActivityLogger;
use App\Libraries\Workflow;
use App\Models\SubmissionApprovalModel;
use App\Models\SubmissionModel;
use App\Models\UnitModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class SubmissionApi extends BaseApiController
{
    public function index(): ResponseInterface
    {
        if ($denied = $this->requireRoles([
            Workflow::ROLE_ADMIN,
            Workflow::ROLE_SALES,
            Workflow::ROLE_SM,
            Workflow::ROLE_GM,
            Workflow::ROLE_DM,
            Workflow::ROLE_COO,
            Workflow::ROLE_DIREKSI,
        ], 'Role Finance tidak memiliki akses ke daftar pengajuan.')) {
            return $denied;
        }

        $role    = $this->currentRole();
        $userId  = $this->currentUser()['id'];
        $myStage = Workflow::stageForRole($role);

        $rows = (new SubmissionModel())->orderBy('id', 'DESC')->findAll();
        if ($this->isSales()) {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $s): bool => (int) $s['sales_user_id'] === $userId
            ));
        }

        $ids   = array_map(static fn (array $s): int => (int) $s['id'], $rows);
        $apprs = $ids === [] ? [] : (new SubmissionApprovalModel())
            ->whereIn('submission_id', $ids)
            ->orderBy('id', 'ASC')
            ->findAll();
        $bySub = [];
        foreach ($apprs as $a) {
            $bySub[(int) $a['submission_id']][] = $a;
        }

        foreach ($rows as &$s) {
            $s['approvals']    = $bySub[(int) $s['id']] ?? [];
            $s['stage_label']  = Workflow::stageLabel((int) $s['current_stage']);
            $s['stage_short']  = Workflow::stageShort((int) $s['current_stage']);
            $isActiveStatus    = in_array($s['status'], ['Pending', 'Revisi'], true);
            $s['can_decide']   = $myStage !== null && $isActiveStatus && (int) $s['current_stage'] === $myStage;
            $s['can_revisi']   = $s['can_decide'] && $myStage === Workflow::FINAL_STAGE;
            $s['can_resubmit'] = $this->isSales() && (int) $s['sales_user_id'] === $userId && $s['status'] === 'Revisi' && (int) $s['current_stage'] === 0;
        }
        unset($s);

        return $this->jsonOk([
            'submissions' => $rows,
            'my_stage'    => $myStage,
        ]);
    }

    public function show(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([
            Workflow::ROLE_ADMIN,
            Workflow::ROLE_SALES,
            Workflow::ROLE_SM,
            Workflow::ROLE_GM,
            Workflow::ROLE_DM,
            Workflow::ROLE_COO,
            Workflow::ROLE_DIREKSI,
        ], 'Role Finance tidak memiliki akses ke detail pengajuan.')) {
            return $denied;
        }

        $sub = (new SubmissionModel())->find($id);
        if (! $sub) {
            return $this->jsonError('Data pengajuan tidak ditemukan.', 404);
        }

        if ($this->isSales() && (int) $sub['sales_user_id'] !== $this->currentUser()['id']) {
            return $this->jsonError('Anda tidak memiliki akses ke pengajuan ini.', 403);
        }

        $myStage            = Workflow::stageForRole($this->currentRole());
        $sub['approvals']   = (new SubmissionApprovalModel())
            ->where('submission_id', $id)
            ->orderBy('id', 'ASC')
            ->findAll();
        $sub['stage_label'] = Workflow::stageLabel((int) $sub['current_stage']);
        $sub['stage_short'] = Workflow::stageShort((int) $sub['current_stage']);
        $isActiveStatus      = in_array($sub['status'], ['Pending', 'Revisi'], true);
        $sub['can_decide']   = $myStage !== null && $isActiveStatus && (int) $sub['current_stage'] === $myStage;
        $sub['can_revisi']   = $sub['can_decide'] && $myStage === Workflow::FINAL_STAGE;
        $sub['can_resubmit'] = $this->isSales() && (int) $sub['sales_user_id'] === $this->currentUser()['id'] && $sub['status'] === 'Revisi' && (int) $sub['current_stage'] === 0;

        return $this->jsonOk(['submission' => $sub]);
    }

    public function create(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_SALES], 'Hanya role Sales yang dapat membuat pengajuan baru.')) {
            return $denied;
        }

        $in            = $this->input();
        $unitId        = (int) ($in['unit_id'] ?? 0);
        $buyerName     = trim((string) ($in['buyer_name'] ?? ''));
        $buyerPhone    = trim((string) ($in['buyer_phone'] ?? ''));
        $paymentMethod = trim((string) ($in['payment_method'] ?? 'KPR DP 0%'));
        $periodeLabel  = trim((string) ($in['periode_label'] ?? ''));
        $dueDateNote   = trim((string) ($in['due_date_note'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-(\d{2})$/', $dueDateNote, $dm)) {
            $dueDateNote = 'Setiap Tanggal ' . (int) $dm[1];
        }
        $salesNote     = trim((string) ($in['sales_note'] ?? ''));

        if ($unitId <= 0 || $buyerName === '' || $buyerPhone === '') {
            return $this->jsonError('Unit rumah, nama pembeli, dan nomor HP pembeli wajib diisi.');
        }

        $unitModel = new UnitModel();
        $user      = $this->currentUser();
        $now       = date('Y-m-d H:i:s');
        $subModel  = new SubmissionModel();

        $db = Database::connect();
        $db->transBegin();

        // Lock unit row inside transaction to prevent double-booking race conditions
        try {
            $unit = $db->query('SELECT * FROM `units` WHERE `id` = ? FOR UPDATE', [$unitId])->getRowArray();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Unit row lock failed in SubmissionApi::create: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonError('Gagal mengunci data unit untuk pengajuan. Silakan coba lagi.', 500);
        }
        if (! $unit) {
            $db->transRollback();

            return $this->jsonError('Unit rumah tidak ditemukan.', 404);
        }
        $unitStatusLower = strtolower(trim((string) ($unit['status'] ?? '')));
        $isUnitOpen      = ! isset($unit['is_open']) || (int) $unit['is_open'] === 1;
        if (! $isUnitOpen || $unitStatusLower === 'belum dibuka' || $unitStatusLower === 'tidak tersedia') {
            $db->transRollback();

            return $this->jsonError('Unit ' . $unit['code'] . ' belum dibuka (Tidak Tersedia) dan belum dapat diajukan.');
        }
        if ($unitStatusLower !== 'tersedia') {
            $db->transRollback();

            return $this->jsonError('Unit ' . $unit['code'] . ' sedang tidak tersedia (status: ' . $unit['status'] . ').');
        }
        $activeUnitSub = $db->table('submissions')
            ->select('submission_code')
            ->where('unit_id', $unitId)
            ->whereIn('status', ['Pending', 'Revisi'])
            ->get()
            ->getRowArray();
        if ($activeUnitSub) {
            $db->transRollback();

            return $this->jsonError('Unit ' . $unit['code'] . ' sudah memiliki pengajuan aktif (' . $activeUnitSub['submission_code'] . ').');
        }

        // Enforce authoritative price from unit pricelist / base_price (never trust client price)
        $price = 0;
        if (! empty($unit['prices_json'])) {
            $priceMap = json_decode((string) $unit['prices_json'], true);
            if (is_array($priceMap) && isset($priceMap[$paymentMethod]) && (int) $priceMap[$paymentMethod] > 0) {
                $price = (int) $priceMap[$paymentMethod];
            }
        }
        if ($price <= 0) {
            $price = max(0, (int) ($unit['base_price'] ?? 0));
        }
        if ($price <= 0) {
            $db->transRollback();

            return $this->jsonError('Harga untuk unit ' . $unit['code'] . ' pada skema "' . $paymentMethod . '" belum tersedia di pricelist. Hubungi Admin.');
        }

        $prefix = 'PGJ-' . date('ym') . '-';
        $count  = $subModel->like('submission_code', $prefix, 'after')->countAllResults();
        $code   = $prefix . str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
        while ($subModel->where('submission_code', $code)->first()) {
            $count++;
            $code = $prefix . str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
        }

        $subId = $subModel->insert([
            'submission_code' => $code,
            'unit_id'         => (int) $unit['id'],
            'unit_code'       => (string) $unit['code'],
            'sales_user_id'   => $user['id'],
            'sales_name'      => $user['name'],
            'buyer_name'      => $buyerName,
            'buyer_phone'     => $buyerPhone,
            'payment_method'  => $paymentMethod !== '' ? $paymentMethod : 'KPR DP 0%',
            'periode_label'   => $periodeLabel !== '' ? $periodeLabel : self::indonesianMonthLabel(date('Y-m')),
            'due_date_note'   => $dueDateNote !== '' ? $dueDateNote : null,
            'price'           => $price,
            'sales_note'      => $salesNote !== '' ? $salesNote : null,
            'current_stage'   => 1, // Tahap 1: SM
            'status'          => 'Pending',
            'submitted_at'    => $now,
        ], true);

        (new SubmissionApprovalModel())->insert([
            'submission_id' => $subId,
            'stage_no'      => 0,
            'stage_label'   => 'Sales',
            'decision'      => 'Submitted',
            'actor_user_id' => $user['id'],
            'actor_name'    => $user['name'],
            'actor_role'    => $user['role'],
            'note'          => $salesNote !== '' ? $salesNote : 'Pengajuan dikirim oleh Sales untuk unit ' . $unit['code'] . '.',
            'decided_at'    => $now,
        ]);

        $unitModel->update((int) $unit['id'], ['status' => 'Menunggu Approval']);

        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menyimpan pengajuan. Silakan coba lagi.', 500);
        }

        $db->transCommit();

        $fresh                = $subModel->find($subId);
        $fresh['approvals']   = (new SubmissionApprovalModel())->where('submission_id', $subId)->orderBy('id', 'ASC')->findAll();
        $fresh['stage_label'] = Workflow::stageLabel(1);
        $fresh['stage_short'] = Workflow::stageShort(1);
        $fresh['can_decide']  = false;
        $fresh['can_revisi']  = false;

        ActivityLogger::log('SUBMISSION', 'Pengajuan Baru', "Pengajuan {$code} untuk unit {$unit['code']} pembeli {$buyerName} (nilai: Rp " . number_format($price, 0, ',', '.') . ').', 'INFO');

        return $this->jsonOk([
            'message'    => 'Pengajuan ' . $code . ' berhasil dikirim ke Sales Manager (SM).',
            'submission' => $fresh,
        ], 201);
    }

    public function decide(int $id): ResponseInterface
    {
        $role    = $this->currentRole();
        $myStage = Workflow::stageForRole($role);
        if ($myStage === null) {
            return $this->jsonError('Hanya SM, GM, DM, COO, atau Direksi yang dapat memproses approval.', 403);
        }

        $in       = $this->input();
        $decision = strtolower(trim((string) ($in['decision'] ?? '')));
        $note     = trim((string) ($in['note'] ?? ''));

        if (! in_array($decision, ['approve', 'reject', 'revisi'], true)) {
            return $this->jsonError('Keputusan harus approve (setujui), reject (tolak), atau revisi.');
        }

        if ($decision === 'revisi' && $myStage !== Workflow::FINAL_STAGE) {
            return $this->jsonError('Opsi Revisi hanya tersedia pada tahap Direksi.', 403);
        }

        if ($decision === 'reject' && $note === '') {
            return $this->jsonError('Catatan wajib diisi saat menolak pengajuan.');
        }

        if ($decision === 'revisi' && $note === '') {
            return $this->jsonError('Catatan revisi wajib diisi oleh Direksi.');
        }

        $subModel   = new SubmissionModel();
        $unitModel  = new UnitModel();
        $user       = $this->currentUser();
        $now        = date('Y-m-d H:i:s');

        $db = Database::connect();
        $db->transBegin();

        // Lock submission row inside transaction to prevent double-approval race conditions
        try {
            $sub = $db->query('SELECT * FROM `submissions` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Submission row lock failed in SubmissionApi::decide: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonError('Gagal mengunci data pengajuan. Silakan coba lagi.', 500);
        }
        if (! $sub) {
            $db->transRollback();

            return $this->jsonError('Data pengajuan tidak ditemukan.', 404);
        }

        $subStatus = (string) ($sub['status'] ?? '');
        if (! in_array($subStatus, ['Pending', 'Revisi'], true)) {
            $db->transRollback();

            return $this->jsonError('Pengajuan ini sudah selesai diproses (status: ' . $subStatus . ').');
        }

        $currentStage = (int) $sub['current_stage'];
        if ($currentStage !== $myStage) {
            $db->transRollback();
            $needed = Workflow::stageLabel($currentStage);

            return $this->jsonError('Pengajuan ini sedang menunggu persetujuan ' . $needed . '.', 403);
        }

        $stageLabel = Workflow::stageLabel($currentStage);

        if ($decision === 'revisi') {
            $updates = [
                'status'        => 'Revisi',
                'current_stage' => 0, // Return to Sales with Direksi's revision notes
            ];
            $changes = [];

            if (array_key_exists('payment_method', $in) && trim((string) $in['payment_method']) !== '') {
                $newPm = trim((string) $in['payment_method']);
                if ($newPm !== (string) ($sub['payment_method'] ?? '')) {
                    $changes[]                 = 'Cara Bayar: ' . ($sub['payment_method'] ?? '-') . ' -> ' . $newPm;
                    $updates['payment_method'] = $newPm;
                }
            }
            if (array_key_exists('price', $in) && $in['price'] !== '' && $in['price'] !== null) {
                $newPrice = max(0, (int) $in['price']);
                if ($newPrice > 0 && $newPrice !== (int) ($sub['price'] ?? 0)) {
                    $changes[]        = 'Harga: Rp ' . number_format((int) ($sub['price'] ?? 0), 0, ',', '.') . ' -> Rp ' . number_format($newPrice, 0, ',', '.');
                    $updates['price'] = $newPrice;
                }
            }
            if (array_key_exists('periode_label', $in) && trim((string) $in['periode_label']) !== '') {
                $newPer = trim((string) $in['periode_label']);
                if ($newPer !== (string) ($sub['periode_label'] ?? '')) {
                    $changes[]                = 'Periode: ' . ($sub['periode_label'] ?? '-') . ' -> ' . $newPer;
                    $updates['periode_label'] = $newPer;
                }
            }
            if (array_key_exists('due_date_note', $in)) {
                $newDue = trim((string) $in['due_date_note']);
                if (preg_match('/^\d{4}-\d{2}-(\d{2})$/', $newDue, $dm)) {
                    $newDue = 'Setiap Tanggal ' . (int) $dm[1];
                }
                if ($newDue !== (string) ($sub['due_date_note'] ?? '')) {
                    $changes[]                = 'Jatuh Tempo: ' . ($sub['due_date_note'] ?? '-') . ' -> ' . ($newDue !== '' ? $newDue : '-');
                    $updates['due_date_note'] = $newDue !== '' ? $newDue : null;
                }
            }
            if (array_key_exists('buyer_name', $in) && trim((string) $in['buyer_name']) !== '') {
                $newBuyer = trim((string) $in['buyer_name']);
                if ($newBuyer !== (string) ($sub['buyer_name'] ?? '')) {
                    $changes[]             = 'Pembeli: ' . ($sub['buyer_name'] ?? '-') . ' -> ' . $newBuyer;
                    $updates['buyer_name'] = $newBuyer;
                }
            }
            if (array_key_exists('buyer_phone', $in) && trim((string) $in['buyer_phone']) !== '') {
                $newPhone = trim((string) $in['buyer_phone']);
                if ($newPhone !== (string) ($sub['buyer_phone'] ?? '')) {
                    $changes[]              = 'No. HP: ' . ($sub['buyer_phone'] ?? '-') . ' -> ' . $newPhone;
                    $updates['buyer_phone'] = $newPhone;
                }
            }

            $historyNote = $note;
            if ($changes !== []) {
                $historyNote .= "\nPenyesuaian: " . implode(' | ', $changes);
            }

            $subModel->update($id, $updates);
            (new SubmissionApprovalModel())->insert([
                'submission_id' => $id,
                'stage_no'      => $currentStage,
                'stage_label'   => $stageLabel,
                'decision'      => 'Revisi',
                'actor_user_id' => $user['id'],
                'actor_name'    => $user['name'],
                'actor_role'    => $user['role'],
                'note'          => $historyNote,
                'decided_at'    => $now,
            ]);
            $msg = 'Pengajuan ' . $sub['submission_code'] . ' dikembalikan ke Sales (' . ($sub['sales_name'] ?? 'Sales') . ') untuk revisi.';
        } else {
            (new SubmissionApprovalModel())->insert([
                'submission_id' => $id,
                'stage_no'      => $currentStage,
                'stage_label'   => $stageLabel,
                'decision'      => $decision === 'approve' ? 'Approved' : 'Rejected',
                'actor_user_id' => $user['id'],
                'actor_name'    => $user['name'],
                'actor_role'    => $user['role'],
                'note'          => $note !== '' ? $note : 'Disetujui oleh ' . $stageLabel . '.',
                'decided_at'    => $now,
            ]);

            if ($decision === 'reject') {
                $subModel->update($id, [
                    'status'     => 'Rejected',
                    'decided_at' => $now,
                ]);
                $unitRow      = $unitModel->find((int) $sub['unit_id']);
                $restoreStat  = ($unitRow && isset($unitRow['is_open']) && (int) $unitRow['is_open'] === 0) ? 'Belum Dibuka' : 'Tersedia';
                $unitModel->update((int) $sub['unit_id'], ['status' => $restoreStat]);
                $msg = 'Pengajuan ' . $sub['submission_code'] . ' ditolak oleh ' . $stageLabel . '. Unit ' . $sub['unit_code'] . ' kembali ' . $restoreStat . '.';
            } elseif ($currentStage < Workflow::FINAL_STAGE) {
                $nextStage = $currentStage + 1;
                $subModel->update($id, [
                    'current_stage' => $nextStage,
                    'status'        => 'Pending',
                ]);
                $nextLabel = Workflow::stageLabel($nextStage);
                $msg       = 'Pengajuan ' . $sub['submission_code'] . ' disetujui oleh ' . $stageLabel . ' dan diteruskan ke ' . $nextLabel . '.';
            } else {
                // Tahap 5 (Direksi) = Final Approval
                $finalUpdate = [
                    'current_stage' => Workflow::FINAL_STAGE + 1,
                    'status'        => 'Approved',
                    'decided_at'    => $now,
                ];
                if ($this->hasCommissionSnapshotColumns($db)) {
                    $snapRate                           = $this->commissionRatePct();
                    $finalUpdate['commission_rate_pct'] = $snapRate;
                    $finalUpdate['commission_amount']   = (int) round(((int) ($sub['price'] ?? 0)) * ($snapRate / 100));
                }
                $subModel->update($id, $finalUpdate);
                $unitModel->update((int) $sub['unit_id'], ['status' => 'Terjual']);

                // Automatically create linked sale_contracts record so Admin can track installments in Rekap Penjualan
                if ($db->tableExists('sale_contracts')) {
                    $existingContract = $db->query('SELECT * FROM `sale_contracts` WHERE `submission_id` = ? FOR UPDATE', [$id])->getRowArray();
                    if (! $existingContract) {
                        $subYm   = ! empty($sub['submitted_at']) ? substr((string) $sub['submitted_at'], 0, 7) : date('Y-m');
                        $periode = ! empty($sub['periode_label']) ? (string) $sub['periode_label'] : self::indonesianMonthLabel($subYm);
                        $db->table('sale_contracts')->insert([
                            'submission_id' => $id,
                            'unit_code'     => (string) ($sub['unit_code'] ?? ''),
                            'buyer_name'    => (string) ($sub['buyer_name'] ?? ''),
                            'price'         => (int) ($sub['price'] ?? 0),
                            'sales_name'    => (string) ($sub['sales_name'] ?? ''),
                            'payment_label' => (string) ($sub['payment_method'] ?? ''),
                            'periode'       => $periode,
                            'due_date_note' => (string) ($sub['due_date_note'] ?? ''),
                            'created_at'    => $now,
                            'updated_at'    => $now,
                        ]);
                        $contractId = (int) $db->insertID();
                        if ($contractId > 0 && $db->tableExists('payment_schedules')) {
                            // Auto-generate monthly installment schedules for Cash Bertahap {N}X
                            $pmStr = (string) ($sub['payment_method'] ?? '');
                            if (preg_match('/(\d+)\s*[xX]\b/', $pmStr, $tm)) {
                                $tenor     = min(240, max(1, (int) $tm[1]));
                                $remaining = max(0, (int) ($sub['price'] ?? 0));
                                if ($remaining > 0) {
                                    $startYm = self::parseIndonesianPeriodeYm($periode) ?? $subYm;
                                    $baseTs  = strtotime($startYm . '-01') ?: time();
                                    $monthly = (int) floor($remaining / $tenor);
                                    $batch   = [];
                                    $accum   = 0;
                                    $dueNote = trim((string) ($sub['due_date_note'] ?? ''));
                                    for ($i = 0; $i < $tenor; $i++) {
                                        $ym     = date('Y-m', strtotime("+{$i} month", $baseTs));
                                        $due    = ($i === $tenor - 1) ? ($remaining - $accum) : $monthly;
                                        $accum += $due;
                                        $batch[] = [
                                            'contract_id' => $contractId,
                                            'period_ym'   => $ym,
                                            'amount_due'  => $due,
                                            'amount_paid' => 0,
                                            'status'      => 'Belum Bayar',
                                            'note'        => 'Cicilan ' . ($i + 1) . '/' . $tenor . ($dueNote !== '' ? ' · ' . $dueNote : ''),
                                            'updated_by'  => $user['username'] ?? 'system',
                                            'created_at'  => $now,
                                            'updated_at'  => $now,
                                        ];
                                    }
                                    if ($batch !== []) {
                                        $db->table('payment_schedules')->insertBatch($batch);
                                    }
                                }
                            }
                        }
                    }
                }

                $msg = 'Pengajuan ' . $sub['submission_code'] . ' disetujui penuh (Final) oleh ' . $stageLabel . '. Unit ' . $sub['unit_code'] . ' kini berstatus Terjual.';
            }
        }

        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menyimpan keputusan approval. Silakan coba lagi.', 500);
        }

        $db->transCommit();

        $fresh                = $subModel->find($id);
        $fresh['approvals']    = (new SubmissionApprovalModel())->where('submission_id', $id)->orderBy('id', 'ASC')->findAll();
        $fresh['stage_label']  = Workflow::stageLabel((int) $fresh['current_stage']);
        $fresh['stage_short']  = Workflow::stageShort((int) $fresh['current_stage']);
        $isActiveAfter         = in_array($fresh['status'], ['Pending', 'Revisi'], true);
        $fresh['can_decide']   = $isActiveAfter && (int) $fresh['current_stage'] === $myStage;
        $fresh['can_revisi']   = $fresh['can_decide'] && $myStage === Workflow::FINAL_STAGE;
        $fresh['can_resubmit'] = false;

        $logAction = match ($decision) {
            'reject' => 'Tolak Pengajuan',
            'revisi' => 'Revisi Pengajuan',
            default  => 'Setujui Pengajuan',
        };
        $logLvl = $decision === 'reject' ? 'WARNING' : 'INFO';
        ActivityLogger::log('SUBMISSION', $logAction, $msg . ($note !== '' ? " | Catatan: {$note}" : ''), $logLvl);

        return $this->jsonOk([
            'message'    => $msg,
            'submission' => $fresh,
        ]);
    }

    /**
     * Allows the owning Sales user to revise and resubmit a submission returned by Direksi.
     */
    public function resubmit(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_SALES], 'Hanya role Sales yang dapat mengirim ulang revisi pengajuan.')) {
            return $denied;
        }

        $subModel = new SubmissionModel();
        $sub      = $subModel->find($id);
        if (! $sub) {
            return $this->jsonError('Data pengajuan tidak ditemukan.', 404);
        }

        $user = $this->currentUser();
        if ((int) $sub['sales_user_id'] !== $user['id']) {
            return $this->jsonError('Anda hanya dapat merevisi pengajuan Anda sendiri.', 403);
        }

        if (($sub['status'] ?? '') !== 'Revisi' || (int) ($sub['current_stage'] ?? 0) !== 0) {
            return $this->jsonError('Pengajuan ini tidak sedang menunggu revisi dari Sales.');
        }

        $in            = $this->input();
        $buyerName     = trim((string) ($in['buyer_name'] ?? $sub['buyer_name']));
        $buyerPhone    = trim((string) ($in['buyer_phone'] ?? $sub['buyer_phone']));
        $paymentMethod = trim((string) ($in['payment_method'] ?? $sub['payment_method']));
        $periodeLabel  = trim((string) ($in['periode_label'] ?? $sub['periode_label']));
        $dueDateNote   = trim((string) ($in['due_date_note'] ?? ($sub['due_date_note'] ?? '')));
        if (preg_match('/^\d{4}-\d{2}-(\d{2})$/', $dueDateNote, $dm)) {
            $dueDateNote = 'Setiap Tanggal ' . (int) $dm[1];
        }
        $salesNote = trim((string) ($in['sales_note'] ?? ''));

        if ($buyerName === '' || $buyerPhone === '') {
            return $this->jsonError('Nama pembeli dan nomor HP pembeli wajib diisi.');
        }

        // Enforce authoritative pricelist / base_price (never trust arbitrary client price)
        $unit  = (new UnitModel())->find((int) $sub['unit_id']);
        $price = 0;
        if ($unit && ! empty($unit['prices_json'])) {
            $priceMap = json_decode((string) $unit['prices_json'], true);
            if (is_array($priceMap) && isset($priceMap[$paymentMethod]) && (int) $priceMap[$paymentMethod] > 0) {
                $price = (int) $priceMap[$paymentMethod];
            }
        }
        if ($price <= 0 && $unit) {
            $price = max(0, (int) ($unit['base_price'] ?? 0));
        }
        if ($price <= 0) {
            $price = max(0, (int) ($sub['price'] ?? 0));
        }
        if ($price <= 0) {
            return $this->jsonError('Harga untuk skema "' . $paymentMethod . '" belum tersedia di pricelist. Hubungi Admin.');
        }

        $now = date('Y-m-d H:i:s');
        $db  = Database::connect();
        $db->transBegin();

        $subModel->update($id, [
            'buyer_name'     => $buyerName,
            'buyer_phone'    => $buyerPhone,
            'payment_method' => $paymentMethod !== '' ? $paymentMethod : (string) $sub['payment_method'],
            'periode_label'  => $periodeLabel !== '' ? $periodeLabel : (string) $sub['periode_label'],
            'due_date_note'  => $dueDateNote !== '' ? $dueDateNote : null,
            'price'          => $price,
            'sales_note'     => $salesNote !== '' ? $salesNote : ($sub['sales_note'] ?? null),
            'current_stage'  => 1, // Restart approval chain from SM
            'status'         => 'Pending',
        ]);

        (new SubmissionApprovalModel())->insert([
            'submission_id' => $id,
            'stage_no'      => 0,
            'stage_label'   => 'Sales',
            'decision'      => 'Submitted',
            'actor_user_id' => $user['id'],
            'actor_name'    => $user['name'],
            'actor_role'    => $user['role'],
            'note'          => $salesNote !== '' ? 'Kirim ulang setelah revisi: ' . $salesNote : 'Pengajuan dikirim ulang oleh Sales setelah revisi Direksi.',
            'decided_at'    => $now,
        ]);

        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal mengirim ulang revisi pengajuan.', 500);
        }
        $db->transCommit();

        $fresh                 = $subModel->find($id);
        $fresh['approvals']    = (new SubmissionApprovalModel())->where('submission_id', $id)->orderBy('id', 'ASC')->findAll();
        $fresh['stage_label']  = Workflow::stageLabel(1);
        $fresh['stage_short']  = Workflow::stageShort(1);
        $fresh['can_decide']   = false;
        $fresh['can_revisi']   = false;
        $fresh['can_resubmit'] = false;

        ActivityLogger::log('SUBMISSION', 'Kirim Ulang Revisi', "Pengajuan {$sub['submission_code']} dikirim ulang oleh Sales ke SM setelah revisi Direksi.", 'INFO');

        return $this->jsonOk([
            'message'    => 'Revisi pengajuan ' . $sub['submission_code'] . ' berhasil dikirim ulang ke Sales Manager (SM).',
            'submission' => $fresh,
        ]);
    }

    /**
     * Returns structured JSON from normalized sale_contracts + payment_schedules
     * (with Ringkasan totals + max 12-month Cash In matrix for selected year).
     */
    public function rekap(): ResponseInterface
    {
        if ($denied = $this->requireRoles([
            Workflow::ROLE_ADMIN,
            Workflow::ROLE_SM,
            Workflow::ROLE_GM,
            Workflow::ROLE_DM,
            Workflow::ROLE_COO,
            Workflow::ROLE_DIREKSI,
            Workflow::ROLE_FINANCE,
        ], 'Role Sales tidak dapat melihat Rekap Data Penjualan.')) {
            return $denied;
        }

        $yearParam   = trim((string) ($this->request->getGet('year') ?? '2026'));
        $statusParam = trim((string) ($this->request->getGet('status') ?? 'all'));
        $searchParam = trim((string) ($this->request->getGet('q') ?? ''));

        $allRows               = $this->buildRekapRows();
        [$startYear, $endYear] = self::resolveYearRange($yearParam, $allRows);
        $months                = self::buildMonthColumns($startYear, $endYear);
        $rows                  = self::filterRekapRows($allRows, $yearParam, $statusParam, $searchParam);
        $years                 = range(2026, 2036);
        $ratePct               = $this->commissionRatePct();

        return $this->jsonOk([
            'year'     => $yearParam,
            'status'   => $statusParam,
            'q'        => $searchParam,
            'rate_pct' => $ratePct,
            'years'    => $years,
            'months'   => $months,
            'rows'     => $rows,
        ]);
    }

    /**
     * Returns vertical payment schedule for one contract (easy to view even for 10-13 year tenors).
     */
    public function rekapSchedule(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([
            Workflow::ROLE_ADMIN,
            Workflow::ROLE_SM,
            Workflow::ROLE_GM,
            Workflow::ROLE_DM,
            Workflow::ROLE_COO,
            Workflow::ROLE_DIREKSI,
            Workflow::ROLE_FINANCE,
        ], 'Role Sales tidak dapat melihat jadwal pembayaran.')) {
            return $denied;
        }

        $db       = Database::connect();
        $contract = $db->table('sale_contracts')->where('id', $id)->get()->getRowArray();
        if (! $contract) {
            return $this->jsonError('Kontrak tidak ditemukan.', 404);
        }

        $schedules = $db->table('payment_schedules')
            ->where('contract_id', $id)
            ->orderBy('period_ym', 'ASC')
            ->get()
            ->getResultArray();

        return $this->jsonOk([
            'contract'  => $contract,
            'schedules' => $schedules,
        ]);
    }

    /**
     * Records or updates a monthly installment payment in payment_schedules
     * (and mirrors to sales_rekap.cash_in_json for backup consistency).
     */
    public function saveRekapPayment(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mencatat pembayaran cicilan.')) {
            return $denied;
        }

        $in     = $this->input();
        $ym     = trim((string) ($in['ym'] ?? ''));
        $amount = max(0, (int) ($in['amount'] ?? 0));
        $note   = trim((string) ($in['note'] ?? ''));

        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            return $this->jsonError('Format bulan tidak valid (gunakan YYYY-MM).');
        }

        $db = Database::connect();
        $db->transBegin();

        try {
            $contract = $db->query('SELECT * FROM `sale_contracts` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Contract row lock failed in saveRekapPayment: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonError('Gagal mengunci data kontrak penjualan. Silakan coba lagi.', 500);
        }
        if (! $contract) {
            $db->transRollback();

            return $this->jsonError('Data kontrak penjualan tidak ditemukan.', 404);
        }

        $now   = date('Y-m-d H:i:s');
        $actor = (string) (session()->get('user_username') ?? 'admin');

        try {
            $existing = $db->query(
                'SELECT * FROM `payment_schedules` WHERE `contract_id` = ? AND `period_ym` = ? FOR UPDATE',
                [$id, $ym]
            )->getRowArray();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Schedule row lock failed in saveRekapPayment: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonError('Gagal mengunci jadwal pembayaran. Silakan coba lagi.', 500);
        }

        $oldAmount = $existing ? (int) $existing['amount_paid'] : 0;

        // Prevent total paid from exceeding contract price
        $contractPrice = (int) ($contract['price'] ?? 0);
        if ($amount > 0 && $contractPrice > 0) {
            $sumRow = $db->query(
                'SELECT COALESCE(SUM(amount_paid), 0) AS total_other FROM `payment_schedules` WHERE `contract_id` = ? AND `period_ym` <> ?',
                [$id, $ym]
            )->getRowArray();
            $otherPaid = (int) ($sumRow['total_other'] ?? 0);
            if ($otherPaid + $amount > $contractPrice) {
                $db->transRollback();
                $maxAllowed = max(0, $contractPrice - $otherPaid);

                return $this->jsonError(
                    'Total pembayaran melebihi nilai kontrak (Rp ' . number_format($contractPrice, 0, ',', '.') . '). Maksimal untuk bulan ' . $ym . ' adalah Rp ' . number_format($maxAllowed, 0, ',', '.') . '.'
                );
            }
        }

        if ($amount > 0) {
            if ($existing) {
                $db->table('payment_schedules')->where('id', (int) $existing['id'])->update([
                    'amount_due'  => max((int) ($existing['amount_due'] ?? 0), $amount),
                    'amount_paid' => $amount,
                    'status'      => 'Lunas',
                    'note'        => $note !== '' ? $note : $existing['note'],
                    'updated_by'  => $actor,
                    'updated_at'  => $now,
                ]);
            } else {
                $db->table('payment_schedules')->insert([
                    'contract_id' => $id,
                    'period_ym'   => $ym,
                    'amount_due'  => $amount,
                    'amount_paid' => $amount,
                    'status'      => 'Lunas',
                    'note'        => $note !== '' ? $note : null,
                    'updated_by'  => $actor,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }
        } elseif ($existing) {
            if ((int) ($existing['amount_due'] ?? 0) > 0) {
                $db->table('payment_schedules')->where('id', (int) $existing['id'])->update([
                    'amount_paid' => 0,
                    'status'      => 'Belum Bayar',
                    'note'        => $note !== '' ? $note : $existing['note'],
                    'updated_by'  => $actor,
                    'updated_at'  => $now,
                ]);
            } else {
                $db->table('payment_schedules')->where('id', (int) $existing['id'])->delete();
            }
        }

        // Mirror to legacy sales_rekap backup if linked
        if (! empty($contract['legacy_rekap_id']) && $db->tableExists('sales_rekap')) {
            $lid = (int) $contract['legacy_rekap_id'];
            $old = $db->table('sales_rekap')->where('id', $lid)->get()->getRowArray();
            if ($old) {
                $map = json_decode((string) ($old['cash_in_json'] ?? '{}'), true);
                if (! is_array($map)) {
                    $map = [];
                }
                if ($amount > 0) {
                    $map[$ym] = $amount;
                } else {
                    unset($map[$ym]);
                }
                $db->table('sales_rekap')->where('id', $lid)->update([
                    'cash_in_json' => json_encode($map, JSON_UNESCAPED_UNICODE),
                    'updated_at'   => $now,
                ]);
            }
        }

        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menyimpan pembayaran. Silakan coba lagi.', 500);
        }
        $db->transCommit();

        ActivityLogger::log(
            'DATABASE',
            'Catat Cicilan',
            "Pembayaran {$contract['unit_code']} ({$contract['buyer_name']}) bulan {$ym}: Rp " . number_format($oldAmount, 0, ',', '.') . ' -> Rp ' . number_format($amount, 0, ',', '.') . ($note !== '' ? " | {$note}" : '') . '.',
            'INFO'
        );

        return $this->jsonOk([
            'message' => "Pembayaran {$contract['unit_code']} bulan {$ym} berhasil disimpan.",
        ]);
    }

    /**
     * Returns Sales' personal commission summary (1.5% of payment scheme price):
     * - total_cair     : Approved by Direksi (siap dicairkan)
     * - total_estimasi : Pending / Revisi (estimasi)
     */
    public function komisi(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_SALES], 'Halaman komisi hanya untuk role Sales.')) {
            return $denied;
        }

        $userId = $this->currentUser()['id'];
        $rows   = (new SubmissionModel())
            ->where('sales_user_id', $userId)
            ->orderBy('id', 'DESC')
            ->findAll();

        $ratePct       = $this->commissionRatePct();
        $totalDicair   = 0;
        $totalCair     = 0;
        $totalEstimasi = 0;
        $totalUnitOk   = 0;
        $totalNilaiOk  = 0;

        foreach ($rows as &$s) {
            $price      = (int) ($s['price'] ?? 0);
            $resolved   = self::resolveCommission($s, $ratePct);
            $komisi     = $resolved['amount'];
            $status     = (string) ($s['status'] ?? 'Pending');
            $isPaid     = (int) ($s['commission_paid'] ?? 0) === 1;
            $s['komisi']              = $komisi;
            $s['commission_rate_pct'] = $resolved['rate_pct'];
            $s['commission_paid']     = $isPaid ? 1 : 0;
            $s['stage_short']         = Workflow::stageShort((int) ($s['current_stage'] ?? 1));
            $s['stage_label']         = Workflow::stageLabel((int) ($s['current_stage'] ?? 1));

            if ($status === 'Approved') {
                $totalUnitOk++;
                $totalNilaiOk += $price;
                if ($isPaid) {
                    $totalDicair += $komisi;
                } else {
                    $totalCair += $komisi;
                }
            } elseif (in_array($status, ['Pending', 'Revisi'], true)) {
                $totalEstimasi += $komisi;
            }
        }
        unset($s);

        return $this->jsonOk([
            'rate_pct' => $ratePct,
            'summary'  => [
                'total_dicairkan' => $totalDicair,
                'total_cair'      => $totalCair,
                'total_estimasi'  => $totalEstimasi,
                'total_unit_ok'   => $totalUnitOk,
                'total_nilai_ok'  => $totalNilaiOk,
            ],
            'rows' => $rows,
        ]);
    }

    /**
     * Returns all Approved submissions for Finance to disburse Sales commissions.
     */
    public function komisiFinance(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_FINANCE, Workflow::ROLE_ADMIN], 'Hanya Finance dan Admin yang dapat melihat daftar pencairan komisi.')) {
            return $denied;
        }

        $ratePct = $this->commissionRatePct();
        $rows    = (new SubmissionModel())
            ->where('status', 'Approved')
            ->orderBy('id', 'DESC')
            ->findAll();

        $totalUnpaid = 0;
        $totalPaid   = 0;
        $countUnpaid = 0;
        $countPaid   = 0;

        foreach ($rows as &$s) {
            $resolved                 = self::resolveCommission($s, $ratePct);
            $komisi                   = $resolved['amount'];
            $isPaid                   = (int) ($s['commission_paid'] ?? 0) === 1;
            $s['komisi']              = $komisi;
            $s['commission_rate_pct'] = $resolved['rate_pct'];
            $s['commission_paid']     = $isPaid ? 1 : 0;

            if ($isPaid) {
                $totalPaid += $komisi;
                $countPaid++;
            } else {
                $totalUnpaid += $komisi;
                $countUnpaid++;
            }
        }
        unset($s);

        return $this->jsonOk([
            'rate_pct' => $ratePct,
            'summary'  => [
                'total_unpaid' => $totalUnpaid,
                'total_paid'   => $totalPaid,
                'count_unpaid' => $countUnpaid,
                'count_paid'   => $countPaid,
            ],
            'rows' => $rows,
        ]);
    }

    /**
     * Marks an Approved submission's commission as disbursed by Finance.
     */
    public function disburseKomisi(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_FINANCE], 'Hanya role Finance yang dapat mencairkan komisi sales.')) {
            return $denied;
        }

        $in   = $this->input();
        $note = trim((string) ($in['note'] ?? ''));
        $now  = date('Y-m-d H:i:s');
        $user = $this->currentUser();
        $db   = Database::connect();
        $db->transBegin();

        try {
            $sub = $db->query('SELECT * FROM `submissions` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Submission row lock failed in disburseKomisi: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonError('Gagal mengunci data komisi. Silakan coba lagi.', 500);
        }
        if (! $sub) {
            $db->transRollback();

            return $this->jsonError('Data pengajuan tidak ditemukan.', 404);
        }
        if (($sub['status'] ?? '') !== 'Approved') {
            $db->transRollback();

            return $this->jsonError('Komisi hanya dapat dicairkan untuk pengajuan yang sudah Disetujui Direksi.');
        }
        if ((int) ($sub['commission_paid'] ?? 0) === 1) {
            $db->transRollback();

            return $this->jsonError('Komisi untuk pengajuan ini sudah dicairkan sebelumnya.');
        }

        $activeRate = $this->commissionRatePct();
        $resolved   = self::resolveCommission($sub, $activeRate);
        $actor      = $user['username'] !== '' ? $user['username'] : 'finance';
        $paidNote   = $note !== '' ? $note : null;

        if ($this->hasCommissionSnapshotColumns($db)) {
            $db->query(
                "UPDATE `submissions` SET `commission_paid` = 1, `commission_paid_at` = ?, `commission_paid_by` = ?, `commission_paid_note` = ?, `commission_rate_pct` = COALESCE(`commission_rate_pct`, ?), `commission_amount` = COALESCE(`commission_amount`, ?), `updated_at` = ? WHERE `id` = ? AND `status` = 'Approved' AND `commission_paid` = 0",
                [$now, $actor, $paidNote, $resolved['rate_pct'], $resolved['amount'], $now, $id]
            );
        } else {
            $db->query(
                "UPDATE `submissions` SET `commission_paid` = 1, `commission_paid_at` = ?, `commission_paid_by` = ?, `commission_paid_note` = ?, `updated_at` = ? WHERE `id` = ? AND `status` = 'Approved' AND `commission_paid` = 0",
                [$now, $actor, $paidNote, $now, $id]
            );
        }
        if ($db->affectedRows() !== 1 || $db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Komisi untuk pengajuan ini sudah dicairkan sebelumnya.');
        }
        $db->transCommit();

        $komisi = $resolved['amount'];
        ActivityLogger::log(
            'KOMISI',
            'Cairkan Komisi',
            "Finance mencairkan komisi {$sub['submission_code']} ({$sub['sales_name']}, unit {$sub['unit_code']}) sebesar Rp " . number_format($komisi, 0, ',', '.') . " (tarif {$resolved['rate_pct']}%)" . ($note !== '' ? " | {$note}" : '') . '.',
            'INFO'
        );

        return $this->jsonOk([
            'message' => 'Komisi ' . $sub['submission_code'] . ' (' . $sub['sales_name'] . ') berhasil dicairkan.',
        ]);
    }

    public function getCommissionRate(): ResponseInterface
    {
        return $this->jsonOk(['rate_pct' => $this->commissionRatePct()]);
    }

    public function saveCommissionRate(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mengubah persentase komisi.')) {
            return $denied;
        }

        $in      = $this->input();
        $raw     = str_replace(',', '.', trim((string) ($in['rate_pct'] ?? '')));
        if ($raw === '' || ! is_numeric($raw)) {
            return $this->jsonError('Persentase komisi harus berupa angka (contoh: 1.5).');
        }
        $ratePct = round((float) $raw, 2);
        if ($ratePct < 0 || $ratePct > 100) {
            return $this->jsonError('Persentase komisi harus di antara 0% dan 100%.');
        }

        $oldRate = $this->commissionRatePct();
        $db      = Database::connect();
        $now     = date('Y-m-d H:i:s');
        $actor   = (string) (session()->get('user_username') ?? 'admin');
        $valStr  = rtrim(rtrim(number_format($ratePct, 2, '.', ''), '0'), '.');
        if ($valStr === '') {
            $valStr = '0';
        }

        $exists = $db->table('app_settings')->where('setting_key', 'commission_rate_pct')->get()->getRowArray();
        if ($exists) {
            $db->table('app_settings')->where('setting_key', 'commission_rate_pct')->update([
                'setting_value' => $valStr,
                'updated_by'    => $actor,
                'updated_at'    => $now,
            ]);
        } else {
            $db->table('app_settings')->insert([
                'setting_key'   => 'commission_rate_pct',
                'setting_value' => $valStr,
                'updated_by'    => $actor,
                'updated_at'    => $now,
            ]);
        }

        ActivityLogger::log('SETTING', 'Ubah Komisi', "Persentase komisi diubah: {$oldRate}% -> {$ratePct}%.", 'INFO');

        return $this->jsonOk([
            'message'  => 'Persentase komisi berhasil diperbarui menjadi ' . str_replace('.', ',', $valStr) . '%.',
            'rate_pct' => $ratePct,
        ]);
    }

    private function hasCommissionSnapshotColumns($db): bool
    {
        return $db->fieldExists('commission_rate_pct', 'submissions')
            && $db->fieldExists('commission_amount', 'submissions');
    }

    /**
     * Resolves commission rate & amount consistently across Sales, Finance, Rekap, and Export.
     * Approved rows with a stored snapshot always keep their snapshot values.
     */
    private static function resolveCommission(array $submission, float $activeRatePct): array
    {
        $status = (string) ($submission['status'] ?? 'Pending');
        if (
            $status === 'Approved'
            && array_key_exists('commission_amount', $submission)
            && $submission['commission_amount'] !== null
            && $submission['commission_amount'] !== ''
            && is_numeric($submission['commission_amount'])
        ) {
            $snapRate = (
                array_key_exists('commission_rate_pct', $submission)
                && $submission['commission_rate_pct'] !== null
                && $submission['commission_rate_pct'] !== ''
                && is_numeric($submission['commission_rate_pct'])
            ) ? (float) $submission['commission_rate_pct'] : $activeRatePct;

            return [
                'rate_pct' => $snapRate,
                'amount'   => (int) $submission['commission_amount'],
            ];
        }

        $price = (int) ($submission['price'] ?? 0);

        return [
            'rate_pct' => $activeRatePct,
            'amount'   => (int) round($price * ($activeRatePct / 100)),
        ];
    }

    private function commissionRatePct(): float
    {
        try {
            $db = Database::connect();
            if ($db->tableExists('app_settings')) {
                $row = $db->table('app_settings')->where('setting_key', 'commission_rate_pct')->get()->getRowArray();
                if ($row && is_numeric($row['setting_value'])) {
                    $v = (float) $row['setting_value'];
                    if ($v >= 0 && $v <= 100) {
                        return $v;
                    }
                }
            }
        } catch (\Throwable) {
        }

        return 1.5;
    }

    /**
     * Generates a clean, formatted Excel-compatible (.xls) report respecting active filters.
     * Supports two scopes:
     *  - scope=submissions : exports filtered rows from /pengajuan (all roles, Sales sees own)
     *  - scope=rekap       : exports filtered rows from /admin/rekap-penjualan (Admin only)
     */
    public function exportExcel(): ResponseInterface
    {
        $scope       = strtolower(trim((string) ($this->request->getGet('scope') ?? '')));
        $statusParam = trim((string) ($this->request->getGet('status') ?? 'all'));
        $searchParam = trim((string) ($this->request->getGet('q') ?? ''));

        if ($scope === '' && $this->isSales()) {
            $scope = 'submissions';
        }
        if ($scope === 'submissions') {
            return $this->exportSubmissionsExcel($statusParam, $searchParam);
        }

        // Default / explicit rekap scope: Admin + SM/GM/DM/COO/Direksi (read-only)
        if ($denied = $this->requireRoles([
            Workflow::ROLE_ADMIN,
            Workflow::ROLE_SM,
            Workflow::ROLE_GM,
            Workflow::ROLE_DM,
            Workflow::ROLE_COO,
            Workflow::ROLE_DIREKSI,
            Workflow::ROLE_FINANCE,
        ], 'Role Sales tidak dapat mengekspor Rekap Data Penjualan.')) {
            return $denied;
        }

        $yearParam = trim((string) ($this->request->getGet('year') ?? 'all'));
        $modeParam = strtolower(trim((string) ($this->request->getGet('mode') ?? 'matrix')));
        if (! in_array($modeParam, ['summary', 'matrix'], true)) {
            $modeParam = 'matrix';
        }

        $combined              = self::filterRekapRows($this->buildRekapRows(), $yearParam, $statusParam, $searchParam);
        [$startYear, $endYear] = self::resolveYearRange($yearParam, $combined);
        $cashCols              = $modeParam === 'summary' ? [] : self::buildMonthColumns($startYear, $endYear);

        $esc        = static fn ($v): string => self::excelEscape($v);
        $rangeLabel = strtolower($yearParam) === 'all' || $yearParam === ''
            ? 'Semua Tahun'
            : ($startYear === $endYear ? "Tahun {$startYear}" : "Periode {$startYear}–{$endYear}");

        $filterParts = [$rangeLabel, $modeParam === 'summary' ? 'Ringkasan' : 'Cash In Bulanan'];
        if ($statusParam !== '' && strtolower($statusParam) !== 'all') {
            $filterParts[] = 'Status: ' . self::statusDisplayLabel($statusParam);
        }
        if ($searchParam !== '') {
            $filterParts[] = 'Pencarian: "' . $searchParam . '"';
        }
        $filterDesc = implode(' · ', $filterParts);

        $ratePct     = $this->commissionRatePct();
        $rateLabel   = str_replace('.', ',', rtrim(rtrim(number_format($ratePct, 2, '.', ''), '0'), '.')) ?: '0';
        $baseHeaders = $modeParam === 'summary'
            ? ['No.', 'Blok / Unit', 'Nama Pembeli', 'Nilai Jual', "Komisi ({$rateLabel}%)", 'Total Terbayar', 'Sisa Piutang', 'Progress (%)', 'Sales', 'Cara Bayar', 'Periode', 'Jatuh Tempo', 'Status']
            : ['No.', 'Blok / Unit', 'Nama Pembeli', 'Nilai Jual', "Komisi ({$rateLabel}%)", 'Total Terbayar', 'Sisa Piutang', 'Sales', 'Cara Bayar', 'Periode', 'Jatuh Tempo', 'Status'];
        $colspan = count($baseHeaders) + count($cashCols);

        $html  = '<!doctype html><html><head><meta charset="utf-8"><style>';
        $html .= 'body{font-family:Inter,Calibri,Arial,sans-serif;font-size:10pt;color:#11241f}';
        $html .= 'table{border-collapse:collapse}';
        $html .= 'th,td{border:1px solid #cbd5e1;padding:6px 10px;white-space:nowrap;vertical-align:middle}';
        $html .= 'th{background:#113B31;color:#ffffff;font-weight:bold;text-align:center}';
        $html .= '.title{font-size:15pt;font-weight:bold;color:#113B31;border:none;text-align:left;padding:6px 0 2px}';
        $html .= '.subtitle{font-size:10pt;color:#4b6059;border:none;text-align:left;padding:0 0 12px}';
        $html .= '.zebra td{background:#f7faf8}';
        $html .= '.total td{background:#e6f2ee;color:#113B31;font-weight:bold;border-top:2px solid #113B31}';
        $html .= '.num{mso-number-format:"#,##0";text-align:right}';
        $html .= '.center{text-align:center}';
        $html .= '</style></head><body><table>';

        $html .= '<tr><td colspan="' . $colspan . '" class="title">Rekap Jadwal Pembayaran - Bumi Citra Regency</td></tr>';
        $html .= '<tr><td colspan="' . $colspan . '" class="subtitle">' . $esc($filterDesc) . ' &middot; Diekspor ' . date('d/m/Y H:i') . '</td></tr>';
        $html .= '<tr>';
        foreach ($baseHeaders as $h) {
            $html .= '<th>' . $esc($h) . '</th>';
        }
        foreach ($cashCols as $cc) {
            $html .= '<th>' . $esc($cc['label']) . '</th>';
        }
        $html .= '</tr>';

        $no        = 1;
        $sumPrice  = 0;
        $sumKomisi = 0;
        $sumPaid   = 0;
        $sumRem    = 0;
        $monthSums = array_fill_keys(array_column($cashCols, 'ym'), 0);

        foreach ($combined as $idx => $row) {
            $komisiVal = (int) ($row['commission'] ?? round(((int) $row['price']) * ($ratePct / 100)));
            $sumPrice  += (int) $row['price'];
            $sumKomisi += $komisiVal;
            $sumPaid   += (int) $row['total_paid'];
            $sumRem    += (int) $row['remaining'];
            $cls        = ($idx % 2 === 1) ? ' class="zebra"' : '';

            $html .= '<tr' . $cls . '>';
            $html .= '<td class="center">' . $no++ . '</td>';
            $html .= '<td class="center"><b>' . $esc($row['unit_code']) . '</b></td>';
            $html .= '<td>' . $esc($row['buyer_name']) . '</td>';
            $html .= '<td class="num">' . (int) $row['price'] . '</td>';
            $html .= '<td class="num">' . $komisiVal . '</td>';
            $html .= '<td class="num">' . (int) $row['total_paid'] . '</td>';
            $html .= '<td class="num">' . (int) $row['remaining'] . '</td>';
            if ($modeParam === 'summary') {
                $html .= '<td class="center">' . (int) $row['progress_pct'] . '%</td>';
            }
            $html .= '<td>' . $esc($row['sales_name']) . '</td>';
            $html .= '<td>' . $esc($row['payment_method']) . '</td>';
            $html .= '<td class="center">' . $esc($row['periode']) . '</td>';
            $html .= '<td>' . $esc($row['due_date_note']) . '</td>';
            $html .= '<td class="center">' . $esc(self::statusDisplayLabel((string) $row['status'])) . '</td>';
            foreach ($cashCols as $cc) {
                $ym  = $cc['ym'];
                $has = array_key_exists($ym, $row['cash_in']);
                $val = $has ? (int) $row['cash_in'][$ym] : '';
                if ($has) {
                    $monthSums[$ym] += (int) $row['cash_in'][$ym];
                }
                $html .= '<td class="num">' . $val . '</td>';
            }
            $html .= '</tr>';
        }

        if ($combined === []) {
            $html .= '<tr><td colspan="' . $colspan . '" class="center">Tidak ada data yang sesuai dengan filter.</td></tr>';
        }

        $tailSpan = $modeParam === 'summary' ? 6 : 5;
        $html    .= '<tr class="total">';
        $html    .= '<td colspan="3">TOTAL (' . count($combined) . ' data)</td>';
        $html    .= '<td class="num">' . $sumPrice . '</td>';
        $html    .= '<td class="num">' . $sumKomisi . '</td>';
        $html    .= '<td class="num">' . $sumPaid . '</td>';
        $html    .= '<td class="num">' . $sumRem . '</td>';
        $html    .= '<td colspan="' . $tailSpan . '"></td>';
        foreach ($cashCols as $cc) {
            $mSum  = $monthSums[$cc['ym']];
            $html .= '<td class="num">' . ($mSum > 0 ? $mSum : '') . '</td>';
        }
        $html .= '</tr>';

        $html .= '</table></body></html>';

        ActivityLogger::log('SUBMISSION', 'Export Excel', 'Mengunduh laporan Rekap Data Penjualan (.xls, ' . $filterDesc . ', ' . count($combined) . ' baris).', 'INFO');

        $filename = 'Rekap_Data_Penjualan_' . date('Ymd_His') . '.xls';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'max-age=0')
            ->setBody("\xEF\xBB\xBF" . $html);
    }

    private function exportSubmissionsExcel(string $statusParam, string $searchParam): ResponseInterface
    {
        if ($denied = $this->requireRoles([
            Workflow::ROLE_ADMIN,
            Workflow::ROLE_SALES,
            Workflow::ROLE_SM,
            Workflow::ROLE_GM,
            Workflow::ROLE_DM,
            Workflow::ROLE_COO,
            Workflow::ROLE_DIREKSI,
        ], 'Role Finance tidak memiliki akses untuk mengekspor data pengajuan.')) {
            return $denied;
        }

        $role    = $this->currentRole();
        $userId  = $this->currentUser()['id'];
        $myStage = Workflow::stageForRole($role);

        $rows = (new SubmissionModel())->orderBy('id', 'DESC')->findAll();
        if ($this->isSales()) {
            $rows = array_values(array_filter(
                $rows,
                static fn (array $s): bool => (int) $s['sales_user_id'] === $userId
            ));
        }

        $qLower = strtolower(trim($searchParam));
        $filtered = array_values(array_filter($rows, static function (array $s) use ($statusParam, $qLower, $myStage): bool {
            $status = (string) ($s['status'] ?? 'Pending');
            $stage  = (int) ($s['current_stage'] ?? 1);
            $canDec = $myStage !== null && in_array($status, ['Pending', 'Revisi'], true) && $stage === $myStage;

            if ($statusParam === 'mine') {
                if (! $canDec) {
                    return false;
                }
            } elseif (in_array($statusParam, ['Pending', 'Revisi', 'Approved', 'Rejected'], true)) {
                if ($status !== $statusParam) {
                    return false;
                }
            }

            if ($qLower !== '') {
                $hay = strtolower(implode(' ', [
                    (string) ($s['submission_code'] ?? ''),
                    (string) ($s['unit_code'] ?? ''),
                    (string) ($s['buyer_name'] ?? ''),
                    (string) ($s['buyer_phone'] ?? ''),
                    (string) ($s['sales_name'] ?? ''),
                    (string) ($s['payment_method'] ?? ''),
                    (string) ($s['periode_label'] ?? ''),
                    (string) ($s['due_date_note'] ?? ''),
                ]));
                if (! str_contains($hay, $qLower)) {
                    return false;
                }
            }

            return true;
        }));

        $esc         = static fn ($v): string => self::excelEscape($v);
        $filterParts = ['Daftar Pengajuan'];
        if ($statusParam !== '' && strtolower($statusParam) !== 'all') {
            $filterParts[] = 'Status: ' . self::statusDisplayLabel($statusParam);
        }
        if ($searchParam !== '') {
            $filterParts[] = 'Pencarian: "' . $searchParam . '"';
        }
        $filterDesc = implode(' · ', $filterParts);

        $headers = ['No.', 'Kode Pengajuan', 'Tanggal', 'Blok / Unit', 'Nama Pembeli', 'No. HP', 'Sales', 'Cara Bayar', 'Periode', 'Jatuh Tempo', 'Nilai Jual', 'Tahap', 'Status'];
        $colspan = count($headers);

        $html  = '<!doctype html><html><head><meta charset="utf-8"><style>';
        $html .= 'body{font-family:Inter,Calibri,Arial,sans-serif;font-size:10pt;color:#11241f}';
        $html .= 'table{border-collapse:collapse}';
        $html .= 'th,td{border:1px solid #cbd5e1;padding:6px 10px;white-space:nowrap;vertical-align:middle}';
        $html .= 'th{background:#113B31;color:#ffffff;font-weight:bold;text-align:center}';
        $html .= '.title{font-size:15pt;font-weight:bold;color:#113B31;border:none;text-align:left;padding:6px 0 2px}';
        $html .= '.subtitle{font-size:10pt;color:#4b6059;border:none;text-align:left;padding:0 0 12px}';
        $html .= '.zebra td{background:#f7faf8}';
        $html .= '.total td{background:#e6f2ee;color:#113B31;font-weight:bold;border-top:2px solid #113B31}';
        $html .= '.num{mso-number-format:"#,##0";text-align:right}';
        $html .= '.center{text-align:center}';
        $html .= '</style></head><body><table>';

        $html .= '<tr><td colspan="' . $colspan . '" class="title">Data Pengajuan &amp; Approval - Bumi Citra Regency</td></tr>';
        $html .= '<tr><td colspan="' . $colspan . '" class="subtitle">' . $esc($filterDesc) . ' &middot; Diekspor ' . date('d/m/Y H:i') . '</td></tr>';
        $html .= '<tr>';
        foreach ($headers as $h) {
            $html .= '<th>' . $esc($h) . '</th>';
        }
        $html .= '</tr>';

        $no       = 1;
        $sumPrice = 0;

        foreach ($filtered as $idx => $s) {
            $price     = (int) ($s['price'] ?? 0);
            $sumPrice += $price;
            $cls       = ($idx % 2 === 1) ? ' class="zebra"' : '';
            $subDate   = ! empty($s['submitted_at']) ? date('d/m/Y H:i', strtotime((string) $s['submitted_at'])) : '-';
            $stageTxt  = Workflow::stageShort((int) ($s['current_stage'] ?? 1));
            $statusTxt = self::statusDisplayLabel((string) ($s['status'] ?? 'Pending'));

            $html .= '<tr' . $cls . '>';
            $html .= '<td class="center">' . $no++ . '</td>';
            $html .= '<td class="center"><b>' . $esc($s['submission_code'] ?? '') . '</b></td>';
            $html .= '<td class="center">' . $esc($subDate) . '</td>';
            $html .= '<td class="center">' . $esc($s['unit_code'] ?? '') . '</td>';
            $html .= '<td>' . $esc($s['buyer_name'] ?? '') . '</td>';
            $html .= '<td>' . $esc($s['buyer_phone'] ?? '') . '</td>';
            $html .= '<td>' . $esc($s['sales_name'] ?? '') . '</td>';
            $html .= '<td>' . $esc($s['payment_method'] ?? '') . '</td>';
            $html .= '<td class="center">' . $esc($s['periode_label'] ?? '-') . '</td>';
            $html .= '<td>' . $esc($s['due_date_note'] ?? '-') . '</td>';
            $html .= '<td class="num">' . $price . '</td>';
            $html .= '<td class="center">' . $esc($stageTxt) . '</td>';
            $html .= '<td class="center">' . $esc($statusTxt) . '</td>';
            $html .= '</tr>';
        }

        if ($filtered === []) {
            $html .= '<tr><td colspan="' . $colspan . '" class="center">Tidak ada data pengajuan yang sesuai dengan filter.</td></tr>';
        }

        $html .= '<tr class="total">';
        $html .= '<td colspan="10">TOTAL (' . count($filtered) . ' pengajuan)</td>';
        $html .= '<td class="num">' . $sumPrice . '</td>';
        $html .= '<td colspan="2"></td>';
        $html .= '</tr>';

        $html .= '</table></body></html>';

        ActivityLogger::log('SUBMISSION', 'Export Excel', 'Mengunduh data Pengajuan (.xls, ' . $filterDesc . ', ' . count($filtered) . ' baris).', 'INFO');

        $filename = 'Data_Pengajuan_' . date('Ymd_His') . '.xls';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'max-age=0')
            ->setBody("\xEF\xBB\xBF" . $html);
    }

    private function buildRekapRows(): array
    {
        $rows         = [];
        $linkedSubIds = [];
        $db           = Database::connect();
        $ratePct      = $this->commissionRatePct();
        $rate         = $ratePct / 100;
        $liveRaw      = (new SubmissionModel())->orderBy('id', 'ASC')->findAll();
        $subsById     = [];
        foreach ($liveRaw as $sr) {
            $subsById[(int) ($sr['id'] ?? 0)] = $sr;
        }

        // 1. Normalized sale_contracts + payment_schedules (primary source)
        if ($db->tableExists('sale_contracts') && $db->tableExists('payment_schedules')) {
            $contracts  = $db->table('sale_contracts')->orderBy('id', 'ASC')->get()->getResultArray();
            $schedAll   = $db->table('payment_schedules')->orderBy('period_ym', 'ASC')->get()->getResultArray();
            $byContract = [];
            foreach ($schedAll as $sc) {
                $byContract[(int) $sc['contract_id']][] = $sc;
            }

            foreach ($contracts as $c) {
                $linkedSub = null;
                if (! empty($c['submission_id'])) {
                    $sid                = (int) $c['submission_id'];
                    $linkedSubIds[$sid] = true;
                    $linkedSub          = $subsById[$sid] ?? null;
                }
                $cid       = (int) $c['id'];
                $price     = (int) ($c['price'] ?? 0);
                $cashMap   = [];
                $totalPaid = 0;
                $paidCount = 0;

                foreach ($byContract[$cid] ?? [] as $sc) {
                    $ym   = (string) $sc['period_ym'];
                    $paid = (int) ($sc['amount_paid'] ?? 0);
                    if ($paid > 0) {
                        $cashMap[$ym] = $paid;
                        $totalPaid   += $paid;
                        $paidCount++;
                    }
                }

                $remaining = max(0, $price - $totalPaid);
                $pct       = $price > 0 ? min(100, (int) round(($totalPaid / $price) * 100)) : 0;
                $commInfo  = $linkedSub !== null
                    ? self::resolveCommission($linkedSub, $ratePct)
                    : ['rate_pct' => $ratePct, 'amount' => (int) round($price * $rate)];

                $rows[] = [
                    'id'              => $cid,
                    'source'          => 'contract',
                    'submission_code' => $linkedSub !== null ? (string) ($linkedSub['submission_code'] ?? '') : '',
                    'unit_code'       => (string) ($c['unit_code'] ?? ''),
                    'buyer_name'      => (string) ($c['buyer_name'] ?? ''),
                    'price'           => $price,
                    'commission'      => $commInfo['amount'],
                    'commission_rate_pct' => $commInfo['rate_pct'],
                    'sales_name'      => (string) ($c['sales_name'] ?? ''),
                    'payment_method'  => (string) ($c['payment_label'] ?? ''),
                    'periode'         => (string) ($c['periode'] ?? ''),
                    'due_date_note'   => (string) ($c['due_date_note'] ?? ''),
                    'total_paid'      => $totalPaid,
                    'remaining'       => $remaining,
                    'progress_pct'    => $pct,
                    'paid_months'     => $paidCount,
                    'status'          => ($remaining === 0 && $price > 0) ? 'Lunas' : 'Approved',
                    'cash_in'         => $cashMap,
                ];
            }
        }

        // 2. Live submissions not yet linked to sale_contracts
        foreach ($liveRaw as $s) {
            if (isset($linkedSubIds[(int) ($s['id'] ?? 0)])) {
                continue;
            }
            $subYm   = ! empty($s['submitted_at']) ? substr((string) $s['submitted_at'], 0, 7) : date('Y-m');
            $periode = ! empty($s['periode_label']) ? (string) $s['periode_label'] : self::indonesianMonthLabel($subYm);
            $price   = (int) ($s['price'] ?? 0);
            $status  = (string) ($s['status'] ?? 'Pending');

            $cashIn    = [];
            $paid      = 0;
            $remaining = max(0, $price);
            $pct       = 0;
            $rowStatus = ($status === 'Approved' && $remaining === 0 && $price > 0) ? 'Lunas' : $status;
            $commInfo  = self::resolveCommission($s, $ratePct);

            $rows[] = [
                'id'              => 0,
                'source'          => 'submission',
                'submission_code' => (string) ($s['submission_code'] ?? ''),
                'unit_code'       => (string) ($s['unit_code'] ?? ''),
                'buyer_name'      => (string) ($s['buyer_name'] ?? ''),
                'price'           => $price,
                'commission'      => $commInfo['amount'],
                'commission_rate_pct' => $commInfo['rate_pct'],
                'sales_name'      => (string) ($s['sales_name'] ?? ''),
                'payment_method'  => (string) ($s['payment_method'] ?? ''),
                'periode'         => $periode,
                'due_date_note'   => (string) ($s['due_date_note'] ?? ''),
                'total_paid'      => $paid,
                'remaining'       => $remaining,
                'progress_pct'    => $pct,
                'paid_months'     => $paid > 0 ? 1 : 0,
                'status'          => $rowStatus,
                'cash_in'         => $cashIn,
            ];
        }

        return $rows;
    }

    private static function filterRekapRows(array $rows, string $yearParam, string $statusParam, string $searchParam): array
    {
        $yearStr = trim($yearParam);
        $filterByYear = $yearStr !== '' && strtolower($yearStr) !== 'all' && ctype_digit($yearStr);
        $qLower  = strtolower(trim($searchParam));
        $stNorm  = trim($statusParam);

        return array_values(array_filter($rows, static function (array $r) use ($filterByYear, $yearStr, $stNorm, $qLower): bool {
            if ($stNorm !== '' && strtolower($stNorm) !== 'all' && ($r['status'] ?? '') !== $stNorm) {
                return false;
            }

            if ($filterByYear) {
                $matchYear = false;
                $prefix    = $yearStr . '-';
                foreach (($r['cash_in'] ?? []) as $ym => $amt) {
                    if (str_starts_with((string) $ym, $prefix)) {
                        $matchYear = true;
                        break;
                    }
                }
                if (! $matchYear && preg_match('/\b(20\d{2})\b/', (string) ($r['periode'] ?? ''), $m)) {
                    $matchYear = $m[1] === $yearStr;
                }
                if (! $matchYear) {
                    return false;
                }
            }

            if ($qLower !== '') {
                $hay = strtolower(implode(' ', [
                    (string) ($r['unit_code'] ?? ''),
                    (string) ($r['buyer_name'] ?? ''),
                    (string) ($r['sales_name'] ?? ''),
                    (string) ($r['payment_method'] ?? ''),
                    (string) ($r['periode'] ?? ''),
                    (string) ($r['due_date_note'] ?? ''),
                    (string) ($r['submission_code'] ?? ''),
                ]));
                if (! str_contains($hay, $qLower)) {
                    return false;
                }
            }

            return true;
        }));
    }

    private static function excelEscape($value): string
    {
        $str = (string) $value;
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
            $str = "'" . $str;
        }

        return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
    }

    private static function resolveYearRange(string $yearParam, array $rows = []): array
    {
        $trimmed = trim($yearParam);
        if (is_numeric($trimmed)) {
            $y = (int) $trimmed;
            if ($y >= 2020 && $y <= 2100) {
                return [$y, $y];
            }
        }

        $minYear = null;
        $maxYear = null;
        foreach ($rows as $r) {
            foreach (array_keys($r['cash_in'] ?? []) as $ym) {
                if (preg_match('/^(20\d{2})-/', (string) $ym, $m)) {
                    $y       = (int) $m[1];
                    $minYear = $minYear === null ? $y : min($minYear, $y);
                    $maxYear = $maxYear === null ? $y : max($maxYear, $y);
                }
            }
            if (preg_match('/\b(20\d{2})\b/', (string) ($r['periode'] ?? ''), $m)) {
                $y       = (int) $m[1];
                $minYear = $minYear === null ? $y : min($minYear, $y);
                $maxYear = $maxYear === null ? $y : max($maxYear, $y);
            }
        }

        if ($minYear !== null && $maxYear !== null) {
            return [$minYear, $maxYear];
        }

        $curYear = max(2026, (int) date('Y'));

        return [2026, $curYear];
    }

    private static function buildMonthColumns(int $startYear, int $endYear): array
    {
        $monthsId = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $months = [];
        for ($yr = $startYear; $yr <= $endYear; $yr++) {
            $yy = substr((string) $yr, -2);
            for ($m = 1; $m <= 12; $m++) {
                $months[] = [
                    'ym'    => sprintf('%04d-%02d', $yr, $m),
                    'label' => "Cash In {$monthsId[$m]}'{$yy}",
                ];
            }
        }

        return $months;
    }

    private static function statusDisplayLabel(string $status): string
    {
        return match ($status) {
            'Lunas'    => 'Lunas',
            'Approved' => 'Disetujui / Berjalan',
            'Pending'  => 'Diproses',
            'Revisi'   => 'Revisi (Direksi)',
            'Rejected' => 'Ditolak',
            'mine'     => 'Menunggu Saya',
            default    => $status,
        };
    }

    private static function parseIndonesianPeriodeYm(string $raw): ?string
    {
        $raw = strtolower(trim($raw));
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}$/', $raw)) {
            return $raw;
        }
        $map = [
            'januari'  => 'january',
            'februari' => 'february',
            'maret'    => 'march',
            'mei'      => 'may',
            'juni'     => 'june',
            'juli'     => 'july',
            'agustus'  => 'august',
            'oktober'  => 'october',
            'desember' => 'december',
            'agt'      => 'aug',
            'ags'      => 'aug',
            'okt'      => 'oct',
            'des'      => 'dec',
        ];
        $ts = strtotime('1 ' . strtr($raw, $map));

        return $ts !== false ? date('Y-m', $ts) : null;
    }

    private static function indonesianMonthLabel(string $ym): string
    {
        $parts    = explode('-', $ym);
        $y        = $parts[0] ?? date('Y');
        $m        = (int) ($parts[1] ?? date('n'));
        $monthsId = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return ($monthsId[$m] ?? 'Januari') . ' ' . $y;
    }
}
