<?php

namespace App\Controllers\Api;

use App\Libraries\ActivityLogger;
use App\Libraries\Workflow;
use App\Models\CommissionRuleModel;
use App\Models\PaymentSchemeModel;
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

        self::expireOverdueSubmissions();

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
            self::attachTimeoutMeta($s);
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

        self::expireOverdueSubmissions();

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
        self::attachTimeoutMeta($sub);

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

        self::expireOverdueSubmissions();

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
        $activeUnitSubBuilder = $db->table('submissions')
            ->select('submission_code')
            ->where('unit_id', $unitId)
            ->whereIn('status', ['Pending', 'Revisi']);
        if ($db->fieldExists('expired_at', 'submissions')) {
            $activeUnitSubBuilder->where('expired_at IS NULL', null, false);
        }
        $activeUnitSub = $activeUnitSubBuilder->get()->getRowArray();
        if ($activeUnitSub) {
            $db->transRollback();

            return $this->jsonError('Unit ' . $unit['code'] . ' sudah memiliki pengajuan aktif (' . $activeUnitSub['submission_code'] . ').');
        }

        // Enforce authoritative price from unit pricelist (never trust client price or invalid scheme)
        $price = 0;
        if (! empty($unit['prices_json'])) {
            $priceMap = json_decode((string) $unit['prices_json'], true);
            if (is_array($priceMap) && $priceMap !== []) {
                if (! isset($priceMap[$paymentMethod]) || (int) $priceMap[$paymentMethod] <= 0) {
                    $db->transRollback();

                    return $this->jsonError('Skema "' . $paymentMethod . '" tidak tersedia pada pricelist unit ' . $unit['code'] . '.');
                }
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

        // Authoritative Booking Fee from Cara Bayar master (Sales cannot override)
        if ($quotaErr = $this->checkSchemeQuotaAvailable($paymentMethod, null, $db)) {
            $db->transRollback();

            return $this->jsonError($quotaErr, 422);
        }
        $bookingFee = $this->lookupSchemeBookingFee($paymentMethod);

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
            'payment_method'  => $paymentMethod !== '' ? $paymentMethod : 'KPR',
            'periode_label'   => $periodeLabel !== '' ? $periodeLabel : self::indonesianMonthLabel(date('Y-m')),
            'due_date_note'   => $dueDateNote !== '' ? $dueDateNote : null,
            'price'           => $price,
            'booking_fee'     => $bookingFee,
            'sales_note'      => $salesNote !== '' ? $salesNote : null,
            'current_stage'    => 1, // Tahap 1: SM
            'status'           => 'Pending',
            'submitted_at'     => $now,
            'stage_entered_at' => $now,
            'expired_at'       => null,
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
        self::attachTimeoutMeta($fresh);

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

        self::expireOverdueSubmissions();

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
            try {
                $unit = $db->query('SELECT * FROM `units` WHERE `id` = ? FOR UPDATE', [(int) ($sub['unit_id'] ?? 0)])->getRowArray();
            } catch (\Throwable $e) {
                $db->transRollback();
                log_message('error', 'Unit row lock failed in SubmissionApi::decide (revisi): {msg}', ['msg' => $e->getMessage()]);

                return $this->jsonError('Gagal mengunci data unit untuk revisi. Silakan coba lagi.', 500);
            }
            if (! $unit) {
                $db->transRollback();

                return $this->jsonError('Unit rumah terkait pengajuan tidak ditemukan.', 404);
            }

            $oldPm    = trim((string) ($sub['payment_method'] ?? ''));
            $targetPm = (array_key_exists('payment_method', $in) && trim((string) $in['payment_method']) !== '')
                ? trim((string) $in['payment_method'])
                : $oldPm;

            // Validate scheme against unit pricelist and use authoritative backend price (ignore frontend price/booking_fee)
            $officialPrice = 0;
            if (! empty($unit['prices_json'])) {
                $priceMap = json_decode((string) $unit['prices_json'], true);
                if (is_array($priceMap) && $priceMap !== []) {
                    if (! isset($priceMap[$targetPm]) || (int) $priceMap[$targetPm] <= 0) {
                        $db->transRollback();

                        return $this->jsonError('Skema "' . $targetPm . '" tidak tersedia pada pricelist unit ' . $unit['code'] . '.');
                    }
                    $officialPrice = (int) $priceMap[$targetPm];
                }
            }
            if ($officialPrice <= 0) {
                $officialPrice = max(0, (int) ($unit['base_price'] ?? 0));
            }
            if ($officialPrice <= 0) {
                $db->transRollback();

                return $this->jsonError('Harga untuk unit ' . $unit['code'] . ' pada skema "' . $targetPm . '" belum tersedia di pricelist. Hubungi Admin.');
            }

            $updates = [
                'status'           => 'Revisi',
                'current_stage'    => 0, // Return to Sales with Direksi's revision notes
                'stage_entered_at' => $now,
                'expired_at'       => null,
            ];
            $changes = [];

            if ($targetPm !== '' && $targetPm !== $oldPm) {
                if ($quotaErr = $this->checkSchemeQuotaAvailable($targetPm, $id, $db)) {
                    $db->transRollback();

                    return $this->jsonError($quotaErr, 422);
                }
                $changes[]                 = 'Cara Bayar: ' . ($oldPm !== '' ? $oldPm : '-') . ' -> ' . $targetPm;
                $updates['payment_method'] = $targetPm;
            }
            if ($officialPrice !== (int) ($sub['price'] ?? 0)) {
                $changes[]        = 'Harga: Rp ' . number_format((int) ($sub['price'] ?? 0), 0, ',', '.') . ' -> Rp ' . number_format($officialPrice, 0, ',', '.');
                $updates['price'] = $officialPrice;
            }

            // Sync Booking Fee from Cara Bayar master when scheme changes or booking_fee is unset
            $oldBf = (int) ($sub['booking_fee'] ?? 0);
            if ($targetPm !== $oldPm || ($sub['booking_fee'] ?? null) === null || $oldBf <= 0) {
                $syncedBf               = $this->lookupSchemeBookingFee($targetPm);
                $updates['booking_fee'] = $syncedBf;
                if ($syncedBf !== $oldBf) {
                    $changes[] = 'Booking Fee: Rp ' . number_format($oldBf, 0, ',', '.') . ' -> Rp ' . number_format($syncedBf, 0, ',', '.');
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
                    'current_stage'    => $nextStage,
                    'status'           => 'Pending',
                    'stage_entered_at' => $now,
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
                $activeRules = $this->activeCommissionRules();
                $breakdown   = self::resolveCommissionBreakdown(array_merge($sub, ['status' => 'Pending']), $activeRules, $this->commissionRatePct());
                if ($this->hasCommissionSnapshotColumns($db)) {
                    $finalUpdate['commission_rate_pct'] = $breakdown['sales_rate_pct'];
                    $finalUpdate['commission_amount']   = $breakdown['total_amount'];
                    if ($db->fieldExists('commission_detail_json', 'submissions')) {
                        $finalUpdate['commission_detail_json'] = json_encode($breakdown['items'], JSON_UNESCAPED_UNICODE);
                    }
                }
                $subModel->update($id, $finalUpdate);
                $unitModel->update((int) $sub['unit_id'], ['status' => 'Terjual']);

                // Automatically create linked sale_contracts record so Admin can track installments in Rekap Penjualan
                if ($db->tableExists('sale_contracts')) {
                    $existingContract = $db->query('SELECT * FROM `sale_contracts` WHERE `submission_id` = ? FOR UPDATE', [$id])->getRowArray();
                    if (! $existingContract) {
                        $subYm      = ! empty($sub['submitted_at']) ? substr((string) $sub['submitted_at'], 0, 7) : date('Y-m');
                        $periode    = ! empty($sub['periode_label']) ? (string) $sub['periode_label'] : self::indonesianMonthLabel($subYm);
                        $bookingFee = (int) ($sub['booking_fee'] ?? 0);
                        $contractInsert = [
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
                        ];
                        if ($db->fieldExists('booking_fee', 'sale_contracts')) {
                            $contractInsert['booking_fee'] = $bookingFee;
                        }
                        $db->table('sale_contracts')->insert($contractInsert);
                        $contractId = (int) $db->insertID();
                        if ($contractId > 0 && $db->tableExists('payment_schedules')) {
                            // Auto-generate monthly schedules following CARA BAYAR (DP 20% including Booking Fee + Sisa dibagi NX)
                            $pmStr     = (string) ($sub['payment_method'] ?? '');
                            $schemeRow = $this->findPaymentSchemeByName($pmStr);
                            $isInst    = ($schemeRow && ($schemeRow['scheme_type'] ?? '') === 'installment')
                                || (bool) preg_match('/(\d+)\s*[xX]\b/', $pmStr);
                            if ($isInst) {
                                $priceVal = max(0, (int) ($sub['price'] ?? 0));
                                $dpPct    = $schemeRow ? (float) ($schemeRow['dp_pct'] ?? 20) : 20.0;
                                $divisor  = $schemeRow ? (int) ($schemeRow['tenor_months'] ?? 0) : 0;
                                if ($divisor <= 0 && preg_match('/(\d+)\s*[xX]\b/', $pmStr, $tm)) {
                                    $divisor = (int) $tm[1];
                                }
                                $divisor = min(240, max(1, $divisor));
                                if ($priceVal > 0) {
                                    $startYm = self::parseIndonesianPeriodeYm($periode) ?? $subYm;
                                    $baseTs  = strtotime($startYm . '-01') ?: time();
                                    $dueNote = trim((string) ($sub['due_date_note'] ?? ''));
                                    $batch   = [];
                                    $monthOffset = 0;

                                    if ($dpPct > 0) {
                                        $dpTotal = (int) round($priceVal * ($dpPct / 100));
                                        $sisaDp  = max(0, $dpTotal - $bookingFee);
                                        $dpLabel = rtrim(rtrim(number_format($dpPct, 2, ',', ''), '0'), ',');
                                        $dpNote  = "DP {$dpLabel}% (Booking Fee Rp " . number_format($bookingFee, 0, ',', '.') . ' + Sisa DP Rp ' . number_format($sisaDp, 0, ',', '.') . ')';
                                        $batch[] = [
                                            'contract_id' => $contractId,
                                            'period_ym'   => date('Y-m', $baseTs),
                                            'amount_due'  => $dpTotal,
                                            'amount_paid' => 0,
                                            'status'      => 'Belum Bayar',
                                            'note'        => mb_substr($dpNote, 0, 160),
                                            'updated_by'  => $user['username'] ?? 'system',
                                            'created_at'  => $now,
                                            'updated_at'  => $now,
                                        ];
                                        $remaining   = max(0, $priceVal - $dpTotal);
                                        $monthOffset = 1;
                                    } else {
                                        $remaining = $priceVal;
                                    }

                                    $monthly = (int) floor($remaining / $divisor);
                                    $accum   = 0;
                                    for ($i = 0; $i < $divisor; $i++) {
                                        $ym     = date('Y-m', strtotime('+' . ($i + $monthOffset) . ' month', $baseTs));
                                        $due    = ($i === $divisor - 1) ? ($remaining - $accum) : $monthly;
                                        $accum += $due;
                                        $batch[] = [
                                            'contract_id' => $contractId,
                                            'period_ym'   => $ym,
                                            'amount_due'  => $due,
                                            'amount_paid' => 0,
                                            'status'      => 'Belum Bayar',
                                            'note'        => 'Cicilan ' . ($i + 1) . '/' . $divisor . ($dueNote !== '' ? ' · ' . $dueNote : ''),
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
        self::attachTimeoutMeta($fresh);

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

        self::expireOverdueSubmissions();

        $subModel = new SubmissionModel();
        $user     = $this->currentUser();
        $in       = $this->input();

        $db = Database::connect();
        $db->transBegin();

        // Lock submission row to prevent double-resubmit or quota race conditions
        try {
            $sub = $db->query('SELECT * FROM `submissions` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Submission row lock failed in SubmissionApi::resubmit: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonError('Gagal mengunci data pengajuan. Silakan coba lagi.', 500);
        }
        if (! $sub) {
            $db->transRollback();

            return $this->jsonError('Data pengajuan tidak ditemukan.', 404);
        }

        if ((int) $sub['sales_user_id'] !== $user['id']) {
            $db->transRollback();

            return $this->jsonError('Anda hanya dapat merevisi pengajuan Anda sendiri.', 403);
        }

        if (($sub['status'] ?? '') !== 'Revisi' || (int) ($sub['current_stage'] ?? 0) !== 0) {
            $db->transRollback();

            return $this->jsonError('Pengajuan ini tidak sedang menunggu revisi dari Sales.');
        }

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
            $db->transRollback();

            return $this->jsonError('Nama pembeli dan nomor HP pembeli wajib diisi.');
        }

        // Enforce authoritative pricelist price (never trust arbitrary client price or unavailable scheme)
        $unit  = $db->query('SELECT * FROM `units` WHERE `id` = ? FOR UPDATE', [(int) $sub['unit_id']])->getRowArray();
        if (! $unit) {
            $db->transRollback();

            return $this->jsonError('Unit rumah terkait pengajuan tidak ditemukan.', 404);
        }

        $wasExpired = ! empty($sub['expired_at']);
        if ($wasExpired) {
            $uStatus = strtolower(trim((string) ($unit['status'] ?? '')));
            $uOpen   = ! isset($unit['is_open']) || (int) $unit['is_open'] === 1;
            if (! $uOpen || $uStatus !== 'tersedia') {
                $db->transRollback();

                return $this->jsonError('Unit ' . $unit['code'] . ' sudah tidak tersedia (status: ' . ($unit['status'] ?? '-') . ') karena pengajuan sebelumnya kadaluarsa. Silakan buat pengajuan pada unit lain.', 422);
            }
            $otherSubBuilder = $db->table('submissions')
                ->select('submission_code')
                ->where('unit_id', (int) $unit['id'])
                ->where('id !=', $id)
                ->whereIn('status', ['Pending', 'Revisi']);
            if ($db->fieldExists('expired_at', 'submissions')) {
                $otherSubBuilder->where('expired_at IS NULL', null, false);
            }
            if ($otherSub = $otherSubBuilder->get()->getRowArray()) {
                $db->transRollback();

                return $this->jsonError('Unit ' . $unit['code'] . ' sedang diajukan oleh pengajuan lain (' . $otherSub['submission_code'] . ').', 422);
            }
        }

        $price = 0;
        if ($unit && ! empty($unit['prices_json'])) {
            $priceMap = json_decode((string) $unit['prices_json'], true);
            if (is_array($priceMap) && $priceMap !== []) {
                if (! isset($priceMap[$paymentMethod]) || (int) $priceMap[$paymentMethod] <= 0) {
                    $db->transRollback();

                    return $this->jsonError('Skema "' . $paymentMethod . '" tidak tersedia pada pricelist unit ' . $unit['code'] . '.');
                }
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
            $db->transRollback();

            return $this->jsonError('Harga untuk skema "' . $paymentMethod . '" belum tersedia di pricelist. Hubungi Admin.');
        }

        $finalPm = $paymentMethod !== '' ? $paymentMethod : (string) $sub['payment_method'];

        if ($finalPm !== (string) ($sub['payment_method'] ?? '')) {
            if ($quotaErr = $this->checkSchemeQuotaAvailable($finalPm, $id, $db)) {
                $db->transRollback();

                return $this->jsonError($quotaErr, 422);
            }
        }

        $bookingFee = ($finalPm !== (string) ($sub['payment_method'] ?? ''))
            ? $this->lookupSchemeBookingFee($finalPm)
            : (int) ($sub['booking_fee'] ?? $this->lookupSchemeBookingFee($finalPm));

        $now = date('Y-m-d H:i:s');

        $subModel->update($id, [
            'buyer_name'       => $buyerName,
            'buyer_phone'      => $buyerPhone,
            'payment_method'   => $finalPm,
            'periode_label'    => $periodeLabel !== '' ? $periodeLabel : (string) $sub['periode_label'],
            'due_date_note'    => $dueDateNote !== '' ? $dueDateNote : null,
            'price'            => $price,
            'booking_fee'      => $bookingFee,
            'sales_note'       => $salesNote !== '' ? $salesNote : ($sub['sales_note'] ?? null),
            'current_stage'    => 1, // Restart approval chain from SM
            'status'           => 'Pending',
            'stage_entered_at' => $now,
            'expired_at'       => null,
        ]);

        // Re-lock unit to Menunggu Approval when resubmitting an expired submission
        if ($wasExpired) {
            (new UnitModel())->update((int) $unit['id'], ['status' => 'Menunggu Approval']);
        }

        $resubmitNote = $wasExpired
            ? ($salesNote !== '' ? 'Pengajuan ulang setelah kadaluarsa 3 hari: ' . $salesNote : 'Pengajuan dikirim ulang oleh Sales setelah batas waktu approval 3 hari.')
            : ($salesNote !== '' ? 'Kirim ulang setelah revisi: ' . $salesNote : 'Pengajuan dikirim ulang oleh Sales setelah revisi Direksi.');

        (new SubmissionApprovalModel())->insert([
            'submission_id' => $id,
            'stage_no'      => 0,
            'stage_label'   => 'Sales',
            'decision'      => 'Submitted',
            'actor_user_id' => $user['id'],
            'actor_name'    => $user['name'],
            'actor_role'    => $user['role'],
            'note'          => $resubmitNote,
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
        self::attachTimeoutMeta($fresh);

        $actionLabel = $wasExpired ? 'Pengajuan Ulang Kadaluarsa' : 'Kirim Ulang Revisi';
        $logText     = $wasExpired
            ? "Pengajuan {$sub['submission_code']} dikirim ulang oleh Sales ke SM setelah kadaluarsa batas waktu 3 hari."
            : "Pengajuan {$sub['submission_code']} dikirim ulang oleh Sales ke SM setelah revisi Direksi.";
        $respMsg = $wasExpired
            ? 'Pengajuan ulang ' . $sub['submission_code'] . ' berhasil dikirim ke Sales Manager (SM).'
            : 'Revisi pengajuan ' . $sub['submission_code'] . ' berhasil dikirim ulang ke Sales Manager (SM).';

        ActivityLogger::log('SUBMISSION', $actionLabel, $logText, 'INFO');

        return $this->jsonOk([
            'message'    => $respMsg,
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
            'rules'    => $this->activeCommissionRules(),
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

        self::expireOverdueSubmissions();

        $userId = $this->currentUser()['id'];
        $rows   = (new SubmissionModel())
            ->where('sales_user_id', $userId)
            ->orderBy('id', 'DESC')
            ->findAll();

        $activeRules   = $this->activeCommissionRules();
        $ratePct       = $this->commissionRatePct();
        $ids           = array_map(static fn (array $s): int => (int) $s['id'], $rows);
        $apprs         = $ids === [] ? [] : (new SubmissionApprovalModel())
            ->whereIn('submission_id', $ids)
            ->orderBy('id', 'ASC')
            ->findAll();
        $bySub         = [];
        foreach ($apprs as $a) {
            $bySub[(int) $a['submission_id']][] = $a;
        }
        $totalDicair   = 0;
        $totalCair     = 0;
        $totalEstimasi = 0;
        $totalUnitOk   = 0;
        $totalNilaiOk  = 0;

        foreach ($rows as &$s) {
            $price      = (int) ($s['price'] ?? 0);
            $bd         = self::resolveCommissionBreakdown($s, $activeRules, $ratePct);
            $salesItems = array_values(array_filter($bd['items'], static fn (array $it): bool => ($it['recipient_role'] ?? 'Sales') === 'Sales'));
            $komisi     = $bd['sales_amount'];
            $status     = (string) ($s['status'] ?? 'Pending');
            $isPaid     = (int) ($s['commission_paid'] ?? 0) === 1;
            $s['approvals']           = $bySub[(int) $s['id']] ?? [];
            $s['komisi']              = $komisi;
            $s['komisi_items']        = $salesItems;
            $s['commission_rate_pct'] = $bd['sales_rate_pct'];
            $s['commission_paid']     = $isPaid ? 1 : 0;
            $s['stage_short']         = Workflow::stageShort((int) ($s['current_stage'] ?? 1));
            $s['stage_label']         = Workflow::stageLabel((int) ($s['current_stage'] ?? 1));
            self::attachTimeoutMeta($s);

            if ($status === 'Approved') {
                $totalUnitOk++;
                $totalNilaiOk += $price;
                if ($isPaid) {
                    $totalDicair += $komisi;
                } else {
                    $totalCair += $komisi;
                }
            } elseif (in_array($status, ['Pending', 'Revisi'], true) && empty($s['is_expired_revisi'])) {
                $totalEstimasi += $komisi;
            }
        }
        unset($s);

        $salesRules = array_values(array_filter($activeRules, static fn (array $r): bool => ($r['recipient_role'] ?? 'Sales') === 'Sales'));

        return $this->jsonOk([
            'rate_pct' => $ratePct,
            'rules'    => $salesRules,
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
     * Returns all Approved submissions for Finance & Admin with full SOP breakdown (Sales + SM + Custom).
     */
    public function komisiFinance(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_FINANCE, Workflow::ROLE_ADMIN], 'Hanya Finance dan Admin yang dapat melihat daftar pencairan komisi.')) {
            return $denied;
        }

        $activeRules = $this->activeCommissionRules();
        $ratePct     = $this->commissionRatePct();
        $rows        = (new SubmissionModel())
            ->where('status', 'Approved')
            ->orderBy('id', 'DESC')
            ->findAll();

        $totalUnpaid = 0;
        $totalPaid   = 0;
        $countUnpaid = 0;
        $countPaid   = 0;

        foreach ($rows as &$s) {
            $bd                       = self::resolveCommissionBreakdown($s, $activeRules, $ratePct);
            $komisi                   = $bd['total_amount'];
            $isPaid                   = (int) ($s['commission_paid'] ?? 0) === 1;
            $s['sales_komisi']        = $bd['sales_amount'];
            $s['sm_komisi']           = $bd['sm_amount'];
            $s['other_komisi']        = $bd['other_amount'];
            $s['komisi']              = $komisi;
            $s['komisi_items']        = $bd['items'];
            $s['commission_rate_pct'] = $bd['sales_rate_pct'];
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
            'rules'    => $this->allCommissionRules(),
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

        $activeRules = $this->activeCommissionRules();
        $activeRate  = $this->commissionRatePct();
        $bd          = self::resolveCommissionBreakdown($sub, $activeRules, $activeRate);
        $actor       = $user['username'] !== '' ? $user['username'] : 'finance';
        $paidNote    = $note !== '' ? $note : null;
        $detailJson  = json_encode($bd['items'], JSON_UNESCAPED_UNICODE);

        if ($this->hasCommissionSnapshotColumns($db) && $db->fieldExists('commission_detail_json', 'submissions')) {
            $db->query(
                "UPDATE `submissions` SET `commission_paid` = 1, `commission_paid_at` = ?, `commission_paid_by` = ?, `commission_paid_note` = ?, `commission_rate_pct` = COALESCE(`commission_rate_pct`, ?), `commission_amount` = COALESCE(`commission_amount`, ?), `commission_detail_json` = COALESCE(`commission_detail_json`, ?), `updated_at` = ? WHERE `id` = ? AND `status` = 'Approved' AND `commission_paid` = 0",
                [$now, $actor, $paidNote, $bd['sales_rate_pct'], $bd['total_amount'], $detailJson, $now, $id]
            );
        } elseif ($this->hasCommissionSnapshotColumns($db)) {
            $db->query(
                "UPDATE `submissions` SET `commission_paid` = 1, `commission_paid_at` = ?, `commission_paid_by` = ?, `commission_paid_note` = ?, `commission_rate_pct` = COALESCE(`commission_rate_pct`, ?), `commission_amount` = COALESCE(`commission_amount`, ?), `updated_at` = ? WHERE `id` = ? AND `status` = 'Approved' AND `commission_paid` = 0",
                [$now, $actor, $paidNote, $bd['sales_rate_pct'], $bd['total_amount'], $now, $id]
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

        $komisi = $bd['total_amount'];
        ActivityLogger::log(
            'KOMISI',
            'Cairkan Komisi',
            "Finance mencairkan komisi {$sub['submission_code']} ({$sub['sales_name']}, unit {$sub['unit_code']}) total Rp " . number_format($komisi, 0, ',', '.') . ' (Sales: Rp ' . number_format($bd['sales_amount'], 0, ',', '.') . ', SM: Rp ' . number_format($bd['sm_amount'], 0, ',', '.') . ')' . ($note !== '' ? " | {$note}" : '') . '.',
            'INFO'
        );

        return $this->jsonOk([
            'message' => 'Komisi ' . $sub['submission_code'] . ' (' . $sub['sales_name'] . ') berhasil dicairkan.',
        ]);
    }

    public function getPaymentSchemes(): ResponseInterface
    {
        self::expireOverdueSubmissions();

        $rows = (new PaymentSchemeModel())
            ->where('is_active', 1)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        return $this->jsonOk(['schemes' => $this->enrichSchemesWithQuota($rows)]);
    }

    public function savePaymentSchemeBookingFees(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mengubah Booking Fee Cara Bayar.')) {
            return $denied;
        }

        $in    = $this->input();
        $items = $in['schemes'] ?? [];
        if (! is_array($items) || $items === []) {
            return $this->jsonError('Data Booking Fee Cara Bayar tidak valid.');
        }

        $model   = new PaymentSchemeModel();
        $changes = [];
        $now     = date('Y-m-d H:i:s');
        $db      = Database::connect();
        $db->transBegin();

        foreach ($items as $item) {
            $sid = (int) ($item['id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            $row = $model->find($sid);
            if (! $row) {
                continue;
            }
            $newFee = max(0, (int) ($item['booking_fee'] ?? 0));
            $oldFee = (int) ($row['booking_fee'] ?? 0);
            if ($newFee !== $oldFee) {
                $model->update($sid, [
                    'booking_fee' => $newFee,
                    'updated_at'  => $now,
                ]);
                $changes[] = $row['name'] . ': Rp ' . number_format($oldFee, 0, ',', '.') . ' -> Rp ' . number_format($newFee, 0, ',', '.');
            }
        }

        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menyimpan Booking Fee Cara Bayar.', 500);
        }
        $db->transCommit();

        if ($changes !== []) {
            ActivityLogger::log('SETTING', 'Ubah Booking Fee', 'Admin memperbarui Booking Fee Cara Bayar: ' . implode(' | ', $changes), 'INFO');
        }

        $rows = $model->where('is_active', 1)->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'message' => $changes !== [] ? 'Booking Fee Cara Bayar berhasil diperbarui.' : 'Tidak ada perubahan Booking Fee.',
            'schemes' => $this->enrichSchemesWithQuota($rows),
        ]);
    }

    public function updateSubmissionBookingFee(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mengubah Booking Fee pengajuan.')) {
            return $denied;
        }

        $in = $this->input();
        if (! array_key_exists('booking_fee', $in) || $in['booking_fee'] === '' || $in['booking_fee'] === null || ! is_numeric($in['booking_fee'])) {
            return $this->jsonError('Nominal Booking Fee harus berupa angka yang valid.');
        }
        $rawFee = (float) $in['booking_fee'];
        if ($rawFee < 0) {
            return $this->jsonError('Nominal Booking Fee tidak boleh negatif.');
        }
        $newFee = (int) round($rawFee);

        $db = Database::connect();
        $db->transBegin();

        try {
            $sub = $db->query('SELECT * FROM `submissions` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable) {
            $db->transRollback();

            return $this->jsonError('Gagal mengunci data pengajuan.', 500);
        }
        if (! $sub) {
            $db->transRollback();

            return $this->jsonError('Data pengajuan tidak ditemukan.', 404);
        }

        $price  = max(0, (int) ($sub['price'] ?? 0));
        $oldFee = (int) ($sub['booking_fee'] ?? 0);
        $pmStr  = trim((string) ($sub['payment_method'] ?? ''));

        if ($price > 0 && $newFee > $price) {
            $db->transRollback();

            return $this->jsonError(
                'Nominal Booking Fee tidak boleh melebihi harga unit (Rp ' . number_format($price, 0, ',', '.') . ').'
            );
        }

        $schemeRow = $this->findPaymentSchemeByName($pmStr);
        $dpPct     = $schemeRow !== null
            ? (float) ($schemeRow['dp_pct'] ?? 0)
            : ((preg_match('/(\d+)\s*[xX]\b/', $pmStr) || stripos($pmStr, 'KPR') !== false) ? 20.0 : 0.0);
        if ($dpPct > 0 && $price > 0) {
            $dpTotal = (int) round($price * ($dpPct / 100));
            if ($newFee > $dpTotal) {
                $db->transRollback();
                $dpLabel = rtrim(rtrim(number_format($dpPct, 2, ',', ''), '0'), ',');

                return $this->jsonError(
                    "Nominal Booking Fee untuk skema {$pmStr} tidak boleh melebihi Total DP {$dpLabel}% (Rp " . number_format($dpTotal, 0, ',', '.') . ').'
                );
            }
        }

        if ($newFee === $oldFee) {
            $db->transRollback();

            return $this->jsonOk([
                'message'     => 'Tidak ada perubahan nominal Booking Fee.',
                'booking_fee' => $oldFee,
            ]);
        }

        $contract  = null;
        $schedules = [];
        if ($db->tableExists('sale_contracts')) {
            try {
                $contract = $db->query('SELECT * FROM `sale_contracts` WHERE `submission_id` = ? FOR UPDATE', [$id])->getRowArray();
            } catch (\Throwable) {
                $db->transRollback();

                return $this->jsonError('Gagal mengunci kontrak penjualan terkait.', 500);
            }
        }

        if ($contract) {
            $contractPrice = max(0, (int) ($contract['price'] ?? $price));
            if ($contractPrice > 0 && $newFee > $contractPrice) {
                $db->transRollback();

                return $this->jsonError(
                    'Nominal Booking Fee tidak boleh melebihi nilai kontrak (Rp ' . number_format($contractPrice, 0, ',', '.') . ').'
                );
            }

            if ($db->tableExists('payment_schedules')) {
                try {
                    $schedules = $db->query(
                        'SELECT * FROM `payment_schedules` WHERE `contract_id` = ? ORDER BY `period_ym` ASC, `id` ASC FOR UPDATE',
                        [(int) $contract['id']]
                    )->getResultArray();
                } catch (\Throwable) {
                    $db->transRollback();

                    return $this->jsonError('Gagal mengunci jadwal pembayaran terkait.', 500);
                }

                $paidSum    = 0;
                $hasPaidRow = false;
                foreach ($schedules as $sc) {
                    $amtPaid = (int) ($sc['amount_paid'] ?? 0);
                    $paidSum += $amtPaid;
                    if ($amtPaid > 0 || strtolower(trim((string) ($sc['status'] ?? ''))) === 'lunas') {
                        $hasPaidRow = true;
                    }
                }
                if ($hasPaidRow || $paidSum > 0) {
                    $db->transRollback();

                    return $this->jsonError(
                        'Booking Fee tidak dapat diubah karena pembayaran pada kontrak unit ' . ($sub['unit_code'] ?? '-') . ' sudah berjalan (tercatat Rp ' . number_format($paidSum, 0, ',', '.') . ').'
                    );
                }
            }
        }

        $now   = date('Y-m-d H:i:s');
        $actor = (string) (session()->get('user_username') ?? 'admin');

        // Synchronize unpaid DP schedule note (never create new schedules or modify paid rows)
        foreach ($schedules as $sc) {
            $noteTxt = trim((string) ($sc['note'] ?? ''));
            if ((int) ($sc['amount_paid'] ?? 0) === 0
                && strtolower(trim((string) ($sc['status'] ?? ''))) !== 'lunas'
                && preg_match('/^DP\s+/i', $noteTxt)
            ) {
                $dpDue = max(0, (int) ($sc['amount_due'] ?? 0));
                if ($dpDue > 0 && $newFee > $dpDue) {
                    $db->transRollback();

                    return $this->jsonError(
                        'Nominal Booking Fee melebihi tagihan DP terjadwal (Rp ' . number_format($dpDue, 0, ',', '.') . ').'
                    );
                }
                $sisaDp   = max(0, $dpDue - $newFee);
                $effDpPct = $dpPct > 0 ? $dpPct : 20.0;
                $dpLabel  = rtrim(rtrim(number_format($effDpPct, 2, ',', ''), '0'), ',');
                $dpNote   = "DP {$dpLabel}% (Booking Fee Rp " . number_format($newFee, 0, ',', '.') . ' + Sisa DP Rp ' . number_format($sisaDp, 0, ',', '.') . ')';
                $db->table('payment_schedules')->where('id', (int) $sc['id'])->update([
                    'note'       => mb_substr($dpNote, 0, 160),
                    'updated_by' => $actor,
                    'updated_at' => $now,
                ]);
                break;
            }
        }

        $db->table('submissions')->where('id', $id)->update([
            'booking_fee' => $newFee,
            'updated_at'  => $now,
        ]);

        if ($contract && $db->fieldExists('booking_fee', 'sale_contracts')) {
            $db->table('sale_contracts')->where('id', (int) $contract['id'])->update([
                'booking_fee' => $newFee,
                'updated_at'  => $now,
            ]);
        }

        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menyimpan Booking Fee pengajuan.', 500);
        }
        $db->transCommit();

        ActivityLogger::log(
            'SUBMISSION',
            'Ubah Booking Fee',
            "Admin mengubah Booking Fee {$sub['submission_code']} ({$sub['unit_code']}): Rp " . number_format($oldFee, 0, ',', '.') . ' -> Rp ' . number_format($newFee, 0, ',', '.') . '.',
            'INFO'
        );

        return $this->jsonOk([
            'message'     => 'Booking Fee ' . $sub['submission_code'] . ' berhasil diperbarui menjadi Rp ' . number_format($newFee, 0, ',', '.') . '.',
            'booking_fee' => $newFee,
        ]);
    }

    public function getCommissionRate(): ResponseInterface
    {
        return $this->jsonOk([
            'rate_pct' => $this->commissionRatePct(),
            'rules'    => $this->allCommissionRules(),
        ]);
    }

    public function createCommissionRule(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menambahkan komponen komisi.')) {
            return $denied;
        }

        $in        = $this->input();
        $name      = trim((string) ($in['name'] ?? ''));
        $recipient = trim((string) ($in['recipient_role'] ?? 'Sales'));
        $calcType  = strtolower(trim((string) ($in['calc_type'] ?? 'percent')));
        $rawVal    = str_replace(',', '.', trim((string) ($in['value'] ?? '')));

        if ($name === '') {
            return $this->jsonError('Nama komponen komisi wajib diisi.');
        }
        if (! in_array($recipient, ['Sales', 'SM'], true)) {
            $recipient = 'Sales';
        }
        if (! in_array($calcType, ['percent', 'fixed'], true)) {
            return $this->jsonError('Tipe perhitungan harus percent (%) atau fixed (Rp).');
        }
        if ($rawVal === '' || ! is_numeric($rawVal)) {
            return $this->jsonError('Nilai komisi harus berupa angka.');
        }
        $val = round((float) $rawVal, 2);
        if ($val < 0 || ($calcType === 'percent' && $val > 100)) {
            return $this->jsonError($calcType === 'percent' ? 'Persentase harus antara 0% dan 100%.' : 'Nominal komisi tidak boleh negatif.');
        }

        $model   = new CommissionRuleModel();
        $maxSort = (int) (Database::connect()->table('commission_rules')->selectMax('sort_order')->get()->getRowArray()['sort_order'] ?? 0);
        $newId   = $model->insert([
            'name'           => $name,
            'recipient_role' => $recipient,
            'calc_type'      => $calcType,
            'value'          => $val,
            'is_active'      => 1,
            'sort_order'     => $maxSort + 1,
        ], true);

        $this->syncLegacyCommissionSetting();
        ActivityLogger::log('SETTING', 'Tambah Komisi', "Menambahkan komponen komisi: {$name} ({$recipient}, {$calcType}: {$val}).", 'INFO');

        return $this->jsonOk([
            'message' => 'Komponen komisi "' . $name . '" berhasil ditambahkan.',
            'rule'    => $model->find($newId),
            'rules'   => $this->allCommissionRules(),
        ], 201);
    }

    public function updateCommissionRule(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mengubah komponen komisi.')) {
            return $denied;
        }

        $model = new CommissionRuleModel();
        $rule  = $model->find($id);
        if (! $rule) {
            return $this->jsonError('Komponen komisi tidak ditemukan.', 404);
        }

        $in        = $this->input();
        $name      = trim((string) ($in['name'] ?? $rule['name']));
        $recipient = trim((string) ($in['recipient_role'] ?? $rule['recipient_role']));
        $calcType  = strtolower(trim((string) ($in['calc_type'] ?? $rule['calc_type'])));
        $rawVal    = array_key_exists('value', $in) ? str_replace(',', '.', trim((string) $in['value'])) : (string) $rule['value'];

        if ($name === '') {
            return $this->jsonError('Nama komponen komisi wajib diisi.');
        }
        if (! in_array($recipient, ['Sales', 'SM'], true)) {
            $recipient = 'Sales';
        }
        if (! in_array($calcType, ['percent', 'fixed'], true)) {
            return $this->jsonError('Tipe perhitungan harus percent (%) atau fixed (Rp).');
        }
        if ($rawVal === '' || ! is_numeric($rawVal)) {
            return $this->jsonError('Nilai komisi harus berupa angka.');
        }
        $val = round((float) $rawVal, 2);
        if ($val < 0 || ($calcType === 'percent' && $val > 100)) {
            return $this->jsonError($calcType === 'percent' ? 'Persentase harus antara 0% dan 100%.' : 'Nominal komisi tidak boleh negatif.');
        }

        $model->update($id, [
            'name'           => $name,
            'recipient_role' => $recipient,
            'calc_type'      => $calcType,
            'value'          => $val,
        ]);

        $this->syncLegacyCommissionSetting();
        ActivityLogger::log('SETTING', 'Ubah Komisi', "Memperbarui komponen komisi #{$id}: {$name} ({$recipient}, {$calcType}: {$val}).", 'INFO');

        return $this->jsonOk([
            'message' => 'Komponen komisi "' . $name . '" berhasil diperbarui.',
            'rules'   => $this->allCommissionRules(),
        ]);
    }

    public function deleteCommissionRule(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menghapus komponen komisi.')) {
            return $denied;
        }

        $model = new CommissionRuleModel();
        $rule  = $model->find($id);
        if (! $rule) {
            return $this->jsonError('Komponen komisi tidak ditemukan.', 404);
        }

        $model->delete($id);
        $this->syncLegacyCommissionSetting();
        ActivityLogger::log('SETTING', 'Hapus Komisi', "Menghapus komponen komisi #{$id}: {$rule['name']} ({$rule['recipient_role']}).", 'WARNING');

        return $this->jsonOk([
            'message' => 'Komponen komisi "' . $rule['name'] . '" berhasil dihapus.',
            'rules'   => $this->allCommissionRules(),
        ]);
    }

    public function addCustomCommissionItem(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menambahkan item komisi/reward.')) {
            return $denied;
        }

        $in        = $this->input();
        $name      = trim((string) ($in['name'] ?? ''));
        $recipient = trim((string) ($in['recipient_role'] ?? 'Sales'));
        $calcType  = strtolower(trim((string) ($in['calc_type'] ?? 'fixed')));
        $rawVal    = str_replace(',', '.', trim((string) ($in['value'] ?? '')));

        if ($name === '' || $rawVal === '' || ! is_numeric($rawVal)) {
            return $this->jsonError('Nama item dan nilai komisi/reward wajib diisi.');
        }
        if (! in_array($recipient, ['Sales', 'SM'], true)) {
            $recipient = 'Sales';
        }
        if (! in_array($calcType, ['percent', 'fixed'], true)) {
            $calcType = 'fixed';
        }
        $val = round((float) $rawVal, 2);
        if ($val < 0 || ($calcType === 'percent' && $val > 100)) {
            return $this->jsonError('Nilai komisi/reward tidak valid.');
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $sub = $db->query('SELECT * FROM `submissions` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable) {
            $db->transRollback();

            return $this->jsonError('Gagal mengunci data pengajuan.', 500);
        }
        if (! $sub || ($sub['status'] ?? '') !== 'Approved') {
            $db->transRollback();

            return $this->jsonError('Item komisi hanya dapat diatur pada pengajuan yang sudah Disetujui Direksi.');
        }
        if ((int) ($sub['commission_paid'] ?? 0) === 1) {
            $db->transRollback();

            return $this->jsonError('Komisi sudah dicairkan dan tidak dapat diubah lagi.');
        }

        $bd     = self::resolveCommissionBreakdown($sub, $this->activeCommissionRules(), $this->commissionRatePct());
        $items  = $bd['items'];
        $price  = (int) ($sub['price'] ?? 0);
        $amount = $calcType === 'percent' ? (int) round($price * ($val / 100)) : (int) round($val);
        $items[] = [
            'name'           => $name,
            'recipient_role' => $recipient,
            'calc_type'      => $calcType,
            'value'          => $val,
            'amount'         => $amount,
            'is_custom'      => true,
        ];
        $total = array_sum(array_map(static fn (array $it): int => (int) ($it['amount'] ?? 0), $items));

        $db->table('submissions')->where('id', $id)->update([
            'commission_amount'      => $total,
            'commission_detail_json' => json_encode($items, JSON_UNESCAPED_UNICODE),
            'updated_at'             => date('Y-m-d H:i:s'),
        ]);
        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menambahkan item komisi.', 500);
        }
        $db->transCommit();

        ActivityLogger::log('KOMISI', 'Tambah Item Komisi', "Admin menambahkan item komisi '{$name}' ({$recipient}: Rp " . number_format($amount, 0, ',', '.') . ") pada {$sub['submission_code']}.", 'INFO');

        return $this->jsonOk([
            'message' => 'Item komisi "' . $name . '" berhasil ditambahkan.',
            'items'   => $items,
            'total'   => $total,
        ]);
    }

    public function deleteCustomCommissionItem(int $id, int $index): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menghapus item komisi.')) {
            return $denied;
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $sub = $db->query('SELECT * FROM `submissions` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable) {
            $db->transRollback();

            return $this->jsonError('Gagal mengunci data pengajuan.', 500);
        }
        if (! $sub || ($sub['status'] ?? '') !== 'Approved') {
            $db->transRollback();

            return $this->jsonError('Item komisi hanya dapat diatur pada pengajuan yang sudah Disetujui Direksi.');
        }
        if ((int) ($sub['commission_paid'] ?? 0) === 1) {
            $db->transRollback();

            return $this->jsonError('Komisi sudah dicairkan dan tidak dapat diubah lagi.');
        }

        $bd    = self::resolveCommissionBreakdown($sub, $this->activeCommissionRules(), $this->commissionRatePct());
        $items = $bd['items'];
        if (! isset($items[$index])) {
            $db->transRollback();

            return $this->jsonError('Item komisi tidak ditemukan.', 404);
        }
        $removed = $items[$index];
        array_splice($items, $index, 1);
        $total = array_sum(array_map(static fn (array $it): int => (int) ($it['amount'] ?? 0), $items));

        $db->table('submissions')->where('id', $id)->update([
            'commission_amount'      => $total,
            'commission_detail_json' => json_encode(array_values($items), JSON_UNESCAPED_UNICODE),
            'updated_at'             => date('Y-m-d H:i:s'),
        ]);
        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menghapus item komisi.', 500);
        }
        $db->transCommit();

        ActivityLogger::log('KOMISI', 'Hapus Item Komisi', "Admin menghapus item komisi '" . ($removed['name'] ?? '-') . "' pada {$sub['submission_code']}.", 'WARNING');

        return $this->jsonOk([
            'message' => 'Item komisi "' . ($removed['name'] ?? '') . '" berhasil dihapus.',
            'items'   => array_values($items),
            'total'   => $total,
        ]);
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

    private function findPaymentSchemeByName(string $name): ?array
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        try {
            $db = Database::connect();
            if ($db->tableExists('payment_schemes')) {
                $row = $db->table('payment_schemes')->where('name', $name)->get()->getRowArray();
                if ($row) {
                    return $row;
                }
            }
        } catch (\Throwable) {
        }

        return null;
    }

    private function lookupSchemeBookingFee(string $paymentMethod): int
    {
        $row = $this->findPaymentSchemeByName($paymentMethod);
        if ($row !== null) {
            return max(0, (int) ($row['booking_fee'] ?? 0));
        }

        return 10000000;
    }

    /**
     * Automatically returns Pending submissions that waited >= 72 hours (3 days) without approval
     * back to Sales for resubmission, records the stopped stage, and restores the unit to Tersedia.
     */
    public static function expireOverdueSubmissions(): int
    {
        $expiredCount = 0;
        try {
            $db = Database::connect();
            if (! $db->tableExists('submissions') || ! $db->tableExists('units')) {
                return 0;
            }
            $hasStageCol   = $db->fieldExists('stage_entered_at', 'submissions');
            $hasExpiredCol = $db->fieldExists('expired_at', 'submissions');
            $cutoffTs      = time() - (Workflow::APPROVAL_TIMEOUT_HOURS * 3600);
            $cutoff        = date('Y-m-d H:i:s', $cutoffTs);

            $baseSql = $hasStageCol
                ? "SELECT `id` FROM `submissions` WHERE `status` = 'Pending' AND `current_stage` BETWEEN 1 AND ? AND COALESCE(`stage_entered_at`, `submitted_at`, `created_at`) <= ?"
                : "SELECT `id` FROM `submissions` WHERE `status` = 'Pending' AND `current_stage` BETWEEN 1 AND ? AND COALESCE(`submitted_at`, `created_at`) <= ?";
            $candidates = $db->query($baseSql, [Workflow::FINAL_STAGE, $cutoff])->getResultArray();
            if ($candidates === []) {
                return 0;
            }

            $now = date('Y-m-d H:i:s');
            foreach ($candidates as $cand) {
                $sid = (int) ($cand['id'] ?? 0);
                if ($sid <= 0) {
                    continue;
                }
                $db->transBegin();
                $sub = $db->query('SELECT * FROM `submissions` WHERE `id` = ? FOR UPDATE', [$sid])->getRowArray();
                if (! $sub || ($sub['status'] ?? '') !== 'Pending') {
                    $db->transRollback();
                    continue;
                }
                $stageNo = (int) ($sub['current_stage'] ?? 0);
                if ($stageNo < 1 || $stageNo > Workflow::FINAL_STAGE) {
                    $db->transRollback();
                    continue;
                }
                $enteredAt = (string) (($hasStageCol ? ($sub['stage_entered_at'] ?? '') : '') ?: ($sub['submitted_at'] ?? ($sub['created_at'] ?? '')));
                $enteredTs = $enteredAt !== '' ? strtotime($enteredAt) : false;
                if ($enteredTs === false || $enteredTs > $cutoffTs) {
                    $db->transRollback();
                    continue;
                }

                $unitId = (int) ($sub['unit_id'] ?? 0);
                $unit   = $unitId > 0 ? $db->query('SELECT * FROM `units` WHERE `id` = ? FOR UPDATE', [$unitId])->getRowArray() : null;

                $stageLabel = Workflow::stageLabel($stageNo);
                $subUpdate  = [
                    'status'        => 'Revisi',
                    'current_stage' => 0,
                    'updated_at'    => $now,
                ];
                if ($hasStageCol) {
                    $subUpdate['stage_entered_at'] = $now;
                }
                if ($hasExpiredCol) {
                    $subUpdate['expired_at'] = $now;
                }
                $db->table('submissions')->where('id', $sid)->update($subUpdate);

                if ($db->tableExists('submission_approvals')) {
                    $db->table('submission_approvals')->insert([
                        'submission_id' => $sid,
                        'stage_no'      => $stageNo,
                        'stage_label'   => $stageLabel,
                        'decision'      => 'Expired',
                        'actor_user_id' => null,
                        'actor_name'    => 'Sistem (Otomatis)',
                        'actor_role'    => 'System',
                        'note'          => "Melewati batas waktu 3 hari (72 jam) tanpa approval di tahap {$stageLabel}. Pengajuan dikembalikan ke Sales untuk pengajuan ulang dan unit kembali Tersedia.",
                        'decided_at'    => $now,
                    ]);
                }

                $restoredStatus = '';
                if ($unit && strtolower(trim((string) ($unit['status'] ?? ''))) === 'menunggu approval') {
                    $restoredStatus = (isset($unit['is_open']) && (int) $unit['is_open'] === 0) ? 'Belum Dibuka' : 'Tersedia';
                    $db->table('units')->where('id', $unitId)->update([
                        'status'     => $restoredStatus,
                        'updated_at' => $now,
                    ]);
                }

                if ($db->transStatus() === false) {
                    $db->transRollback();
                    continue;
                }
                $db->transCommit();
                $expiredCount++;

                ActivityLogger::log(
                    'SUBMISSION',
                    'Kadaluarsa Approval',
                    "Pengajuan {$sub['submission_code']} (unit {$sub['unit_code']}) melewati batas waktu 3 hari di tahap {$stageLabel}. Dikembalikan ke Sales untuk pengajuan ulang" . ($restoredStatus !== '' ? " dan status unit kembali {$restoredStatus}." : '.'),
                    'WARNING'
                );
            }
        } catch (\Throwable $e) {
            log_message('warning', 'expireOverdueSubmissions skipped: {msg}', ['msg' => $e->getMessage()]);
        }

        return $expiredCount;
    }

    /**
     * Attaches timeout metadata (deadline timestamp + expired stage info) for UI clarity.
     */
    public static function attachTimeoutMeta(array &$sub): void
    {
        $status     = (string) ($sub['status'] ?? '');
        $stageNo    = (int) ($sub['current_stage'] ?? 0);
        $enteredAt  = (string) (($sub['stage_entered_at'] ?? '') ?: ($sub['submitted_at'] ?? ($sub['created_at'] ?? '')));
        $deadlineAt = null;
        if ($status === 'Pending' && $stageNo >= 1 && $stageNo <= Workflow::FINAL_STAGE && $enteredAt !== '') {
            $ts = strtotime($enteredAt);
            if ($ts !== false) {
                $deadlineAt = date('Y-m-d H:i:s', $ts + (Workflow::APPROVAL_TIMEOUT_HOURS * 3600));
            }
        }
        $sub['approval_deadline_at'] = $deadlineAt;

        $expiredAt = ! empty($sub['expired_at']) ? (string) $sub['expired_at'] : null;
        $lastExp   = null;
        $lastRev   = null;
        if (! empty($sub['approvals']) && is_array($sub['approvals'])) {
            for ($i = count($sub['approvals']) - 1; $i >= 0; $i--) {
                $dec = strtolower((string) ($sub['approvals'][$i]['decision'] ?? ''));
                if ($lastExp === null && $dec === 'expired') {
                    $lastExp = $sub['approvals'][$i];
                }
                if ($lastRev === null && $dec === 'revisi') {
                    $lastRev = $sub['approvals'][$i];
                }
                if ($lastExp !== null && $lastRev !== null) {
                    break;
                }
            }
        }
        $hasExpiredKey   = array_key_exists('expired_at', $sub);
        $fallbackExpired = ! $hasExpiredKey && $lastExp !== null && ($lastRev === null || (int) ($lastExp['id'] ?? 0) >= (int) ($lastRev['id'] ?? 0));
        $isExpiredRevisi            = $status === 'Revisi' && $stageNo === 0 && ($expiredAt !== null || $fallbackExpired);
        $sub['is_expired_revisi']   = $isExpiredRevisi;
        $sub['expired_stage_label'] = $isExpiredRevisi && $lastExp ? (string) ($lastExp['stage_label'] ?? '') : '';
        $sub['expired_stage_short'] = $isExpiredRevisi && $lastExp ? Workflow::stageShort((int) ($lastExp['stage_no'] ?? 0)) : '';
    }

    /**
     * Counts units currently occupying each payment scheme quota (Pending, non-expired Revisi, Approved submissions + unlinked contracts).
     *
     * @return array<string, int>
     */
    private function getSchemeUsedCounts(?int $excludeSubId = null, $db = null): array
    {
        $db     = $db ?? Database::connect();
        $counts = [];
        try {
            if ($db->tableExists('submissions')) {
                $b = $db->table('submissions')
                    ->select('payment_method, COUNT(*) AS cnt', false)
                    ->whereIn('status', ['Pending', 'Revisi', 'Approved']);
                if ($db->fieldExists('expired_at', 'submissions')) {
                    $b->where('expired_at IS NULL', null, false);
                }
                if ($excludeSubId !== null && $excludeSubId > 0) {
                    $b->where('id !=', $excludeSubId);
                }
                foreach ($b->groupBy('payment_method')->get()->getResultArray() as $r) {
                    $key          = strtolower(trim((string) ($r['payment_method'] ?? '')));
                    $counts[$key] = ($counts[$key] ?? 0) + (int) ($r['cnt'] ?? 0);
                }
            }
            if ($db->tableExists('sale_contracts')) {
                $rows = $db->table('sale_contracts')
                    ->select('payment_label, COUNT(*) AS cnt', false)
                    ->where('submission_id IS NULL', null, false)
                    ->groupBy('payment_label')
                    ->get()
                    ->getResultArray();
                foreach ($rows as $r) {
                    $key          = strtolower(trim((string) ($r['payment_label'] ?? '')));
                    $counts[$key] = ($counts[$key] ?? 0) + (int) ($r['cnt'] ?? 0);
                }
            }
        } catch (\Throwable) {
        }

        return $counts;
    }

    /**
     * Adds live used_units and remaining_quota to active payment_schemes rows.
     */
    private function enrichSchemesWithQuota(array $rows): array
    {
        $usedMap = $this->getSchemeUsedCounts();
        foreach ($rows as &$r) {
            $key    = strtolower(trim((string) ($r['name'] ?? '')));
            $used   = $usedMap[$key] ?? 0;
            $quota  = isset($r['quota_units']) && $r['quota_units'] !== null && (int) $r['quota_units'] > 0
                ? (int) $r['quota_units']
                : null;
            $r['used_units']      = $used;
            $r['remaining_quota'] = $quota !== null ? max(0, $quota - $used) : null;
        }
        unset($r);

        return $rows;
    }

    private function checkSchemeQuotaAvailable(string $paymentMethod, ?int $excludeSubId = null, $db = null): ?string
    {
        $db   = $db ?? Database::connect();
        $name = trim($paymentMethod);
        if ($name === '' || ! $db->tableExists('payment_schemes')) {
            return null;
        }
        $scheme = $db->query('SELECT `name`, `quota_units` FROM `payment_schemes` WHERE `name` = ? FOR UPDATE', [$name])->getRowArray();
        if (! $scheme) {
            return null;
        }
        $quota = isset($scheme['quota_units']) && $scheme['quota_units'] !== null ? (int) $scheme['quota_units'] : 0;
        if ($quota <= 0) {
            return null;
        }
        $usedMap = $this->getSchemeUsedCounts($excludeSubId, $db);
        $used    = $usedMap[strtolower($name)] ?? 0;
        if ($used >= $quota) {
            return 'Kuota skema "' . $name . '" sudah penuh (' . $used . '/' . $quota . ' unit terpakai). Silakan pilih skema pembayaran lain.';
        }

        return null;
    }

    private function allCommissionRules(): array
    {
        try {
            $db = Database::connect();
            if ($db->tableExists('commission_rules')) {
                return $db->table('commission_rules')
                    ->orderBy('sort_order', 'ASC')
                    ->orderBy('id', 'ASC')
                    ->get()
                    ->getResultArray();
            }
        } catch (\Throwable) {
        }

        return [];
    }

    private function activeCommissionRules(): array
    {
        return array_values(array_filter(
            $this->allCommissionRules(),
            static fn (array $r): bool => (int) ($r['is_active'] ?? 1) === 1
        ));
    }

    private function syncLegacyCommissionSetting(): void
    {
        $salesPct = 0.0;
        foreach ($this->activeCommissionRules() as $r) {
            if (($r['recipient_role'] ?? '') === 'Sales' && ($r['calc_type'] ?? '') === 'percent') {
                $salesPct += (float) ($r['value'] ?? 0);
            }
        }
        try {
            $db     = Database::connect();
            $valStr = rtrim(rtrim(number_format($salesPct, 2, '.', ''), '0'), '.') ?: '0';
            if ($db->tableExists('app_settings')) {
                $exists = $db->table('app_settings')->where('setting_key', 'commission_rate_pct')->get()->getRowArray();
                if ($exists) {
                    $db->table('app_settings')->where('setting_key', 'commission_rate_pct')->update([
                        'setting_value' => $valStr,
                        'updated_at'    => date('Y-m-d H:i:s'),
                    ]);
                }
            }
        } catch (\Throwable) {
        }
    }

    private function hasCommissionSnapshotColumns($db): bool
    {
        return $db->fieldExists('commission_rate_pct', 'submissions')
            && $db->fieldExists('commission_amount', 'submissions');
    }

    /**
     * Resolves full itemized SOP commission breakdown consistently across Sales, Finance, Admin, Rekap, and Export.
     */
    private static function resolveCommissionBreakdown(array $submission, array $activeRules, float $fallbackRatePct = 1.5): array
    {
        $status = (string) ($submission['status'] ?? 'Pending');
        $price  = (int) ($submission['price'] ?? 0);
        $items  = null;

        if ($status === 'Approved' && ! empty($submission['commission_detail_json'])) {
            $decoded = json_decode((string) $submission['commission_detail_json'], true);
            if (is_array($decoded)) {
                $items = $decoded;
            }
        }

        if ($items === null) {
            $items = [];
            if ($activeRules !== []) {
                foreach ($activeRules as $r) {
                    $calcType = (string) ($r['calc_type'] ?? 'percent');
                    $val      = (float) ($r['value'] ?? 0);
                    $amt      = $calcType === 'percent' ? (int) round($price * ($val / 100)) : (int) round($val);
                    $items[]  = [
                        'name'           => (string) ($r['name'] ?? 'Komisi'),
                        'recipient_role' => (string) ($r['recipient_role'] ?? 'Sales'),
                        'calc_type'      => $calcType,
                        'value'          => $val,
                        'amount'         => $amt,
                        'is_custom'      => false,
                    ];
                }
            } else {
                $items[] = [
                    'name'           => 'Komisi Sales',
                    'recipient_role' => 'Sales',
                    'calc_type'      => 'percent',
                    'value'          => $fallbackRatePct,
                    'amount'         => (int) round($price * ($fallbackRatePct / 100)),
                    'is_custom'      => false,
                ];
            }
        }

        $salesAmt   = 0;
        $smAmt      = 0;
        $otherAmt   = 0;
        $salesPct   = 0.0;
        foreach ($items as $it) {
            $amt  = (int) ($it['amount'] ?? 0);
            $role = (string) ($it['recipient_role'] ?? 'Sales');
            if ($role === 'Sales') {
                $salesAmt += $amt;
                if (($it['calc_type'] ?? '') === 'percent') {
                    $salesPct += (float) ($it['value'] ?? 0);
                }
            } elseif ($role === 'SM') {
                $smAmt += $amt;
            } else {
                $otherAmt += $amt;
            }
        }

        return [
            'items'          => $items,
            'sales_amount'   => $salesAmt,
            'sm_amount'      => $smAmt,
            'other_amount'   => $otherAmt,
            'total_amount'   => $salesAmt + $smAmt + $otherAmt,
            'sales_rate_pct' => round($salesPct, 2),
        ];
    }

    private function commissionRatePct(): float
    {
        $rules = $this->activeCommissionRules();
        if ($rules !== []) {
            $sum = 0.0;
            foreach ($rules as $r) {
                if (($r['recipient_role'] ?? '') === 'Sales' && ($r['calc_type'] ?? '') === 'percent') {
                    $sum += (float) ($r['value'] ?? 0);
                }
            }

            return round($sum, 2);
        }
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

        $activeRules = $this->activeCommissionRules();
        $ratePct     = $this->commissionRatePct();
        $baseHeaders = $modeParam === 'summary'
            ? ['No.', 'Blok / Unit', 'Nama Pembeli', 'Nilai Jual', 'Total Komisi (SOP)', 'Total Terbayar', 'Sisa Piutang', 'Progress (%)', 'Sales', 'Cara Bayar', 'Periode', 'Jatuh Tempo', 'Status']
            : ['No.', 'Blok / Unit', 'Nama Pembeli', 'Nilai Jual', 'Total Komisi (SOP)', 'Total Terbayar', 'Sisa Piutang', 'Sales', 'Cara Bayar', 'Periode', 'Jatuh Tempo', 'Status'];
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
            $komisiVal = isset($row['commission'])
                ? (int) $row['commission']
                : self::resolveCommissionBreakdown(
                    ['status' => (string) ($row['status'] ?? 'Pending'), 'price' => (int) ($row['price'] ?? 0)],
                    $activeRules,
                    $ratePct
                )['total_amount'];
            $sumPrice  += (int) $row['price'];
            $sumKomisi += $komisiVal;
            $sumPaid   += (int) $row['total_paid'];
            $sumRem    += (int) $row['remaining'];
            $cls        = ($idx % 2 === 1) ? ' class="zebra"' : '';

            $html .= '<tr' . $cls . '>';
            $html .= '<td class="center">' . $no++ . '</td>';
            $html .= '<td class="center">' . $esc($row['unit_code']) . '</td>';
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
            $html .= '<td class="center">' . $esc(self::statusDisplayLabel((string) $row['status'], ! empty($row['is_expired_revisi']))) . '</td>';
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

        $headers = ['No.', 'Kode Pengajuan', 'Tanggal', 'Blok / Unit', 'Nama Pembeli', 'No. HP', 'Sales', 'Cara Bayar', 'Periode', 'Jatuh Tempo', 'Nilai Jual', 'Booking Fee', 'Tahap', 'Status'];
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
        $sumBf    = 0;

        foreach ($filtered as $idx => $s) {
            $price     = (int) ($s['price'] ?? 0);
            $bf        = (int) ($s['booking_fee'] ?? 0);
            $sumPrice += $price;
            $sumBf    += $bf;
            $cls       = ($idx % 2 === 1) ? ' class="zebra"' : '';
            $subDate   = ! empty($s['submitted_at']) ? date('d/m/Y H:i', strtotime((string) $s['submitted_at'])) : '-';
            $stageTxt  = Workflow::stageShort((int) ($s['current_stage'] ?? 1));
            self::attachTimeoutMeta($s);
            $statusTxt = self::statusDisplayLabel((string) ($s['status'] ?? 'Pending'), ! empty($s['is_expired_revisi']));

            $html .= '<tr' . $cls . '>';
            $html .= '<td class="center">' . $no++ . '</td>';
            $html .= '<td class="center">' . $esc($s['submission_code'] ?? '') . '</td>';
            $html .= '<td class="center">' . $esc($subDate) . '</td>';
            $html .= '<td class="center">' . $esc($s['unit_code'] ?? '') . '</td>';
            $html .= '<td>' . $esc($s['buyer_name'] ?? '') . '</td>';
            $html .= '<td>' . $esc($s['buyer_phone'] ?? '') . '</td>';
            $html .= '<td>' . $esc($s['sales_name'] ?? '') . '</td>';
            $html .= '<td>' . $esc($s['payment_method'] ?? '') . '</td>';
            $html .= '<td class="center">' . $esc($s['periode_label'] ?? '-') . '</td>';
            $html .= '<td>' . $esc($s['due_date_note'] ?? '-') . '</td>';
            $html .= '<td class="num">' . $price . '</td>';
            $html .= '<td class="num">' . $bf . '</td>';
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
        $html .= '<td class="num">' . $sumBf . '</td>';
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
        $activeRules  = $this->activeCommissionRules();
        $ratePct      = $this->commissionRatePct();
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
                $bd        = $linkedSub !== null
                    ? self::resolveCommissionBreakdown($linkedSub, $activeRules, $ratePct)
                    : self::resolveCommissionBreakdown(['status' => 'Pending', 'price' => $price], $activeRules, $ratePct);

                $rows[] = [
                    'id'                  => $cid,
                    'source'              => 'contract',
                    'submission_code'     => $linkedSub !== null ? (string) ($linkedSub['submission_code'] ?? '') : '',
                    'unit_code'           => (string) ($c['unit_code'] ?? ''),
                    'buyer_name'          => (string) ($c['buyer_name'] ?? ''),
                    'price'               => $price,
                    'booking_fee'         => (int) ($c['booking_fee'] ?? ($linkedSub['booking_fee'] ?? 0)),
                    'commission'          => $bd['total_amount'],
                    'sales_commission'    => $bd['sales_amount'],
                    'sm_commission'       => $bd['sm_amount'],
                    'commission_rate_pct' => $bd['sales_rate_pct'],
                    'sales_name'          => (string) ($c['sales_name'] ?? ''),
                    'payment_method'      => (string) ($c['payment_label'] ?? ''),
                    'periode'             => (string) ($c['periode'] ?? ''),
                    'due_date_note'       => (string) ($c['due_date_note'] ?? ''),
                    'total_paid'          => $totalPaid,
                    'remaining'           => $remaining,
                    'progress_pct'        => $pct,
                    'paid_months'         => $paidCount,
                    'status'              => ($remaining === 0 && $price > 0) ? 'Lunas' : 'Approved',
                    'cash_in'             => $cashMap,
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
            $bd        = self::resolveCommissionBreakdown($s, $activeRules, $ratePct);
            $metaCopy  = $s;
            self::attachTimeoutMeta($metaCopy);

            $rows[] = [
                'id'                  => 0,
                'source'              => 'submission',
                'submission_code'     => (string) ($s['submission_code'] ?? ''),
                'unit_code'           => (string) ($s['unit_code'] ?? ''),
                'buyer_name'          => (string) ($s['buyer_name'] ?? ''),
                'price'               => $price,
                'booking_fee'         => (int) ($s['booking_fee'] ?? 0),
                'commission'          => $bd['total_amount'],
                'sales_commission'    => $bd['sales_amount'],
                'sm_commission'       => $bd['sm_amount'],
                'commission_rate_pct' => $bd['sales_rate_pct'],
                'sales_name'          => (string) ($s['sales_name'] ?? ''),
                'payment_method'      => (string) ($s['payment_method'] ?? ''),
                'periode'             => $periode,
                'due_date_note'       => (string) ($s['due_date_note'] ?? ''),
                'total_paid'          => $paid,
                'remaining'           => $remaining,
                'progress_pct'        => $pct,
                'paid_months'         => 0,
                'status'              => $rowStatus,
                'is_expired_revisi'   => ! empty($metaCopy['is_expired_revisi']),
                'cash_in'             => $cashIn,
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

    private static function statusDisplayLabel(string $status, bool $isExpired = false): string
    {
        if ($status === 'Revisi' && $isExpired) {
            return 'Kadaluarsa (3 Hari)';
        }

        return match ($status) {
            'Lunas'    => 'Lunas',
            'Approved' => 'Disetujui / Berjalan',
            'Pending'  => 'Diproses',
            'Revisi'   => 'Revisi / Kadaluarsa',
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
