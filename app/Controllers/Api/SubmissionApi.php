<?php

namespace App\Controllers\Api;

use App\Libraries\ActivityLogger;
use App\Libraries\SalesSupport;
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
        if ($quotaErr = SalesSupport::checkSchemeQuotaAvailable($paymentMethod, null, $db)) {
            $db->transRollback();

            return $this->jsonError($quotaErr, 422);
        }
        $bookingFee = SalesSupport::lookupSchemeBookingFee($paymentMethod);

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
            'periode_label'   => $periodeLabel !== '' ? $periodeLabel : SalesSupport::indonesianMonthLabel(date('Y-m')),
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
                if ($quotaErr = SalesSupport::checkSchemeQuotaAvailable($targetPm, $id, $db)) {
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
                $syncedBf               = SalesSupport::lookupSchemeBookingFee($targetPm);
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
                $activeRules = SalesSupport::activeCommissionRules();
                $breakdown   = SalesSupport::resolveCommissionBreakdown(array_merge($sub, ['status' => 'Pending']), $activeRules, SalesSupport::commissionRatePct());
                if (SalesSupport::hasCommissionSnapshotColumns($db)) {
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
                        $periode    = ! empty($sub['periode_label']) ? (string) $sub['periode_label'] : SalesSupport::indonesianMonthLabel($subYm);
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
                            $schemeRow = SalesSupport::findPaymentSchemeByName($pmStr);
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
                                    $startYm = SalesSupport::parseIndonesianPeriodeYm($periode) ?? $subYm;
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
            if ($quotaErr = SalesSupport::checkSchemeQuotaAvailable($finalPm, $id, $db)) {
                $db->transRollback();

                return $this->jsonError($quotaErr, 422);
            }
        }

        $bookingFee = ($finalPm !== (string) ($sub['payment_method'] ?? ''))
            ? SalesSupport::lookupSchemeBookingFee($finalPm)
            : (int) ($sub['booking_fee'] ?? SalesSupport::lookupSchemeBookingFee($finalPm));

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
}
