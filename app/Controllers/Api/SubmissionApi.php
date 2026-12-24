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
            $s['approvals']   = $bySub[(int) $s['id']] ?? [];
            $s['stage_label'] = Workflow::stageLabel((int) $s['current_stage']);
            $s['stage_short'] = Workflow::stageShort((int) $s['current_stage']);
            $s['can_decide']  = $myStage !== null && $s['status'] === 'Pending' && (int) $s['current_stage'] === $myStage;
        }
        unset($s);

        return $this->jsonOk([
            'submissions' => $rows,
            'my_stage'    => $myStage,
        ]);
    }

    public function show(int $id): ResponseInterface
    {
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
        $sub['can_decide']  = $myStage !== null && $sub['status'] === 'Pending' && (int) $sub['current_stage'] === $myStage;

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
        $price         = max(0, (int) ($in['price'] ?? 0));
        $bookingFee    = max(0, (int) ($in['booking_fee'] ?? 0));
        $salesNote     = trim((string) ($in['sales_note'] ?? ''));

        if ($unitId <= 0 || $buyerName === '' || $buyerPhone === '') {
            return $this->jsonError('Unit rumah, nama pembeli, dan nomor HP pembeli wajib diisi.');
        }

        $unitModel = new UnitModel();
        $unit      = $unitModel->find($unitId);
        if (! $unit) {
            return $this->jsonError('Unit rumah tidak ditemukan.', 404);
        }
        if (strtolower(trim((string) ($unit['status'] ?? ''))) !== 'tersedia') {
            return $this->jsonError('Unit ' . $unit['code'] . ' sedang tidak tersedia (status: ' . $unit['status'] . ').');
        }

        if ($price <= 0) {
            $price = (int) ($unit['base_price'] ?? 0);
        }

        $user     = $this->currentUser();
        $now      = date('Y-m-d H:i:s');
        $subModel = new SubmissionModel();

        $prefix = 'PGJ-' . date('ym') . '-';
        $count  = $subModel->like('submission_code', $prefix, 'after')->countAllResults();
        $code   = $prefix . str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
        while ($subModel->where('submission_code', $code)->first()) {
            $count++;
            $code = $prefix . str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
        }

        $db = Database::connect();
        $db->transStart();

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
            'booking_fee'     => $bookingFee,
            'sales_note'      => $salesNote !== '' ? $salesNote : null,
            'current_stage'   => 1, // Tahap 1: Admin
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

        $db->transComplete();

        if (! $db->transStatus()) {
            return $this->jsonError('Gagal menyimpan pengajuan. Silakan coba lagi.', 500);
        }

        $fresh                = $subModel->find($subId);
        $fresh['approvals']   = (new SubmissionApprovalModel())->where('submission_id', $subId)->orderBy('id', 'ASC')->findAll();
        $fresh['stage_label'] = Workflow::stageLabel(1);
        $fresh['stage_short'] = Workflow::stageShort(1);
        $fresh['can_decide']  = false;

        ActivityLogger::log('SUBMISSION', 'Pengajuan Baru', "Pengajuan {$code} untuk unit {$unit['code']} pembeli {$buyerName} (nilai: Rp " . number_format($price, 0, ',', '.') . ').', 'INFO');

        return $this->jsonOk([
            'message'    => 'Pengajuan ' . $code . ' berhasil dikirim ke Admin.',
            'submission' => $fresh,
        ], 201);
    }

    public function decide(int $id): ResponseInterface
    {
        $role    = $this->currentRole();
        $myStage = Workflow::stageForRole($role);
        if ($myStage === null) {
            return $this->jsonError('Hanya Admin, SM, GM, atau DM yang dapat memproses approval.', 403);
        }

        $subModel = new SubmissionModel();
        $sub      = $subModel->find($id);
        if (! $sub) {
            return $this->jsonError('Data pengajuan tidak ditemukan.', 404);
        }

        if (($sub['status'] ?? '') !== 'Pending') {
            return $this->jsonError('Pengajuan ini sudah selesai diproses (status: ' . $sub['status'] . ').');
        }

        $currentStage = (int) $sub['current_stage'];
        if ($currentStage !== $myStage) {
            $needed = Workflow::stageLabel($currentStage);

            return $this->jsonError('Pengajuan ini sedang menunggu persetujuan ' . $needed . '.', 403);
        }

        $in       = $this->input();
        $decision = strtolower(trim((string) ($in['decision'] ?? '')));
        $note     = trim((string) ($in['note'] ?? ''));

        if (! in_array($decision, ['approve', 'reject'], true)) {
            return $this->jsonError('Keputusan harus approve (setujui) atau reject (tolak).');
        }

        if ($decision === 'reject' && $note === '') {
            return $this->jsonError('Catatan wajib diisi saat menolak pengajuan.');
        }

        $user       = $this->currentUser();
        $stageLabel = Workflow::stageLabel($currentStage);
        $now        = date('Y-m-d H:i:s');
        $unitModel  = new UnitModel();

        $db = Database::connect();
        $db->transStart();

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
            $unitModel->update((int) $sub['unit_id'], ['status' => 'Tersedia']);
            $msg = 'Pengajuan ' . $sub['submission_code'] . ' ditolak oleh ' . $stageLabel . '. Unit ' . $sub['unit_code'] . ' kembali Tersedia.';
        } elseif ($currentStage < Workflow::FINAL_STAGE) {
            $nextStage = $currentStage + 1;
            $subModel->update($id, [
                'current_stage' => $nextStage,
            ]);
            $nextLabel = Workflow::stageLabel($nextStage);
            $msg       = 'Pengajuan ' . $sub['submission_code'] . ' disetujui oleh ' . $stageLabel . ' dan diteruskan ke ' . $nextLabel . '.';
        } else {
            // Tahap 4 (Direktur Marketing) = Final Approval
            $subModel->update($id, [
                'current_stage' => Workflow::FINAL_STAGE + 1,
                'status'        => 'Approved',
                'decided_at'    => $now,
            ]);
            $unitModel->update((int) $sub['unit_id'], ['status' => 'Terjual']);
            $msg = 'Pengajuan ' . $sub['submission_code'] . ' disetujui penuh (Final) oleh ' . $stageLabel . '. Unit ' . $sub['unit_code'] . ' kini berstatus Terjual.';
        }

        $db->transComplete();

        if (! $db->transStatus()) {
            return $this->jsonError('Gagal menyimpan keputusan approval. Silakan coba lagi.', 500);
        }

        $fresh                = $subModel->find($id);
        $fresh['approvals']   = (new SubmissionApprovalModel())->where('submission_id', $id)->orderBy('id', 'ASC')->findAll();
        $fresh['stage_label'] = Workflow::stageLabel((int) $fresh['current_stage']);
        $fresh['stage_short'] = Workflow::stageShort((int) $fresh['current_stage']);
        $fresh['can_decide']  = false;

        $logLvl = $decision === 'reject' ? 'WARNING' : 'INFO';
        ActivityLogger::log('SUBMISSION', $decision === 'reject' ? 'Tolak Pengajuan' : 'Setujui Pengajuan', $msg . ($note !== '' ? " | Catatan: {$note}" : ''), $logLvl);

        return $this->jsonOk([
            'message'    => $msg,
            'submission' => $fresh,
        ]);
    }

    /**
     * Returns structured JSON from normalized sale_contracts + payment_schedules
     * (with Ringkasan totals + max 12-month Cash In matrix for selected year).
     */
    public function rekap(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat melihat Rekap Data Penjualan.')) {
            return $denied;
        }

        $yearParam = trim((string) ($this->request->getGet('year') ?? '2026'));
        $startYear = 2026;
        $endYear   = 2026;
        if (strtolower($yearParam) === 'all') {
            $startYear = 2026;
            $endYear   = 2031;
        } elseif (is_numeric($yearParam)) {
            $y = (int) $yearParam;
            if ($y >= 2020 && $y <= 2100) {
                $startYear = $y;
                $endYear   = $y;
            }
        }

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

        $rows = [];
        $db   = Database::connect();

        // 1. Normalized sale_contracts + payment_schedules (primary source)
        if ($db->tableExists('sale_contracts') && $db->tableExists('payment_schedules')) {
            $contracts = $db->table('sale_contracts')->orderBy('id', 'ASC')->get()->getResultArray();
            $schedAll  = $db->table('payment_schedules')->orderBy('period_ym', 'ASC')->get()->getResultArray();
            $byContract = [];
            foreach ($schedAll as $sc) {
                $byContract[(int) $sc['contract_id']][] = $sc;
            }

            foreach ($contracts as $c) {
                $cid       = (int) $c['id'];
                $price     = (int) ($c['price'] ?? 0);
                $cashMap   = [];
                $totalPaid = 0;
                $paidCount = 0;

                foreach ($byContract[$cid] ?? [] as $sc) {
                    $ym   = (string) $sc['period_ym'];
                    $paid = (int) ($sc['amount_paid'] ?? 0);
                    $cashMap[$ym] = $paid;
                    $totalPaid += $paid;
                    if ($paid > 0) {
                        $paidCount++;
                    }
                }

                $remaining = max(0, $price - $totalPaid);
                $pct       = $price > 0 ? min(100, (int) round(($totalPaid / $price) * 100)) : 0;

                $rows[] = [
                    'id'             => $cid,
                    'source'         => 'contract',
                    'unit_code'      => (string) ($c['unit_code'] ?? ''),
                    'buyer_name'     => (string) ($c['buyer_name'] ?? ''),
                    'price'          => $price,
                    'sales_name'     => (string) ($c['sales_name'] ?? ''),
                    'payment_method' => (string) ($c['payment_label'] ?? ''),
                    'periode'        => (string) ($c['periode'] ?? ''),
                    'due_date_note'  => (string) ($c['due_date_note'] ?? ''),
                    'total_paid'     => $totalPaid,
                    'remaining'      => $remaining,
                    'progress_pct'   => $pct,
                    'paid_months'    => $paidCount,
                    'status'         => $remaining === 0 && $price > 0 ? 'Lunas' : 'Approved',
                    'cash_in'        => $cashMap,
                ];
            }
        }

        // 2. Live submissions not yet converted into sale_contracts
        $liveRaw = (new SubmissionModel())->orderBy('id', 'ASC')->findAll();
        foreach ($liveRaw as $s) {
            $subYm   = ! empty($s['submitted_at']) ? substr((string) $s['submitted_at'], 0, 7) : date('Y-m');
            $periode = ! empty($s['periode_label']) ? (string) $s['periode_label'] : self::indonesianMonthLabel($subYm);
            $fee     = (int) ($s['booking_fee'] ?? 0);
            $price   = (int) ($s['price'] ?? 0);
            $status  = (string) ($s['status'] ?? 'Pending');

            $cashIn = [];
            $paid   = ($fee > 0 && $status !== 'Rejected') ? $fee : 0;
            if ($paid > 0) {
                $cashIn[$subYm] = $paid;
            }
            $remaining = max(0, $price - $paid);
            $pct       = $price > 0 ? min(100, (int) round(($paid / $price) * 100)) : 0;

            $rows[] = [
                'id'             => 0,
                'source'         => 'submission',
                'unit_code'      => (string) ($s['unit_code'] ?? ''),
                'buyer_name'     => (string) ($s['buyer_name'] ?? ''),
                'price'          => $price,
                'sales_name'     => (string) ($s['sales_name'] ?? ''),
                'payment_method' => (string) ($s['payment_method'] ?? ''),
                'periode'        => $periode,
                'due_date_note'  => (string) ($s['due_date_note'] ?? ''),
                'total_paid'     => $paid,
                'remaining'      => $remaining,
                'progress_pct'   => $pct,
                'paid_months'    => $paid > 0 ? 1 : 0,
                'status'         => $status,
                'cash_in'        => $cashIn,
            ];
        }

        // Available years for dropdown
        $years = range(2026, 2036);

        return $this->jsonOk([
            'year'   => $yearParam,
            'years'  => $years,
            'months' => $months,
            'rows'   => $rows,
        ]);
    }

    /**
     * Returns vertical payment schedule for one contract (easy to view even for 10-13 year tenors).
     */
    public function rekapSchedule(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat melihat jadwal pembayaran.')) {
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

        $db       = Database::connect();
        $contract = $db->table('sale_contracts')->where('id', $id)->get()->getRowArray();
        if (! $contract) {
            return $this->jsonError('Data kontrak penjualan tidak ditemukan.', 404);
        }

        $in     = $this->input();
        $ym     = trim((string) ($in['ym'] ?? ''));
        $amount = max(0, (int) ($in['amount'] ?? 0));
        $note   = trim((string) ($in['note'] ?? ''));

        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            return $this->jsonError('Format bulan tidak valid (gunakan YYYY-MM).');
        }

        $now      = date('Y-m-d H:i:s');
        $actor    = (string) (session()->get('user_username') ?? 'admin');
        $existing = $db->table('payment_schedules')
            ->where('contract_id', $id)
            ->where('period_ym', $ym)
            ->get()
            ->getRowArray();

        $oldAmount = $existing ? (int) $existing['amount_paid'] : 0;

        if ($amount > 0) {
            if ($existing) {
                $db->table('payment_schedules')->where('id', (int) $existing['id'])->update([
                    'amount_due'  => $amount,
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
            $db->table('payment_schedules')->where('id', (int) $existing['id'])->delete();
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
     * Generates a clean, formatted Excel-compatible (.xls) report reading from
     * normalized sale_contracts + payment_schedules + live submissions.
     */
    public function exportExcel(): ResponseInterface
    {
        $yearParam = trim((string) ($this->request->getGet('year') ?? 'all'));
        $startYear = 2026;
        $endYear   = 2031;
        if ($yearParam !== '' && strtolower($yearParam) !== 'all' && is_numeric($yearParam)) {
            $y = (int) $yearParam;
            if ($y >= 2020 && $y <= 2100) {
                $startYear = $y;
                $endYear   = $y;
            }
        }

        $monthsId = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $cashCols = [];
        for ($yr = $startYear; $yr <= $endYear; $yr++) {
            $yy = substr((string) $yr, -2);
            for ($m = 1; $m <= 12; $m++) {
                $cashCols[] = [
                    'ym'    => sprintf('%04d-%02d', $yr, $m),
                    'label' => "Cash In {$monthsId[$m]}'{$yy}",
                ];
            }
        }

        $combined = [];
        $db       = Database::connect();

        if (! $this->isSales() && $db->tableExists('sale_contracts') && $db->tableExists('payment_schedules')) {
            $contracts  = $db->table('sale_contracts')->orderBy('id', 'ASC')->get()->getResultArray();
            $schedAll   = $db->table('payment_schedules')->orderBy('period_ym', 'ASC')->get()->getResultArray();
            $byContract = [];
            foreach ($schedAll as $sc) {
                $byContract[(int) $sc['contract_id']][] = $sc;
            }

            foreach ($contracts as $c) {
                $cid       = (int) $c['id'];
                $price     = (int) ($c['price'] ?? 0);
                $cashMap   = [];
                $totalPaid = 0;
                foreach ($byContract[$cid] ?? [] as $sc) {
                    $paid = (int) ($sc['amount_paid'] ?? 0);
                    $cashMap[(string) $sc['period_ym']] = $paid;
                    $totalPaid += $paid;
                }
                $combined[] = [
                    'unit_code'      => (string) ($c['unit_code'] ?? ''),
                    'buyer_name'     => (string) ($c['buyer_name'] ?? ''),
                    'price'          => $price,
                    'total_paid'     => $totalPaid,
                    'remaining'      => max(0, $price - $totalPaid),
                    'sales_name'     => (string) ($c['sales_name'] ?? ''),
                    'payment_method' => (string) ($c['payment_label'] ?? ''),
                    'periode'        => (string) ($c['periode'] ?? ''),
                    'due_date_note'  => (string) ($c['due_date_note'] ?? ''),
                    'cash_in'        => $cashMap,
                ];
            }
        }

        $rows = (new SubmissionModel())->orderBy('id', 'ASC')->findAll();
        if ($this->isSales()) {
            $uid  = $this->currentUser()['id'];
            $rows = array_values(array_filter(
                $rows,
                static fn (array $s): bool => (int) $s['sales_user_id'] === $uid
            ));
        }

        foreach ($rows as $s) {
            $subYm   = ! empty($s['submitted_at']) ? substr((string) $s['submitted_at'], 0, 7) : date('Y-m');
            $periode = ! empty($s['periode_label']) ? (string) $s['periode_label'] : self::indonesianMonthLabel($subYm);
            $fee     = (int) ($s['booking_fee'] ?? 0);
            $price   = (int) ($s['price'] ?? 0);
            $paid    = ($fee > 0 && ($s['status'] ?? '') !== 'Rejected') ? $fee : 0;
            $cashMap = $paid > 0 ? [$subYm => $paid] : [];
            $combined[] = [
                'unit_code'      => (string) ($s['unit_code'] ?? ''),
                'buyer_name'     => (string) ($s['buyer_name'] ?? ''),
                'price'          => $price,
                'total_paid'     => $paid,
                'remaining'      => max(0, $price - $paid),
                'sales_name'     => (string) ($s['sales_name'] ?? ''),
                'payment_method' => (string) ($s['payment_method'] ?? ''),
                'periode'        => $periode,
                'due_date_note'  => (string) ($s['due_date_note'] ?? ''),
                'cash_in'        => $cashMap,
            ];
        }

        $esc        = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $rangeLabel = $startYear === $endYear ? "Tahun {$startYear}" : "Periode {$startYear}–{$endYear}";
        $colspan    = 10 + count($cashCols);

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

        $html .= '<tr><td colspan="' . $colspan . '" class="title">Rekap Jadwal Pembayaran — Bumi Citra Regency</td></tr>';
        $html .= '<tr><td colspan="' . $colspan . '" class="subtitle">' . $esc($rangeLabel) . ' &middot; Diekspor ' . date('d/m/Y H:i') . '</td></tr>';
        $html .= '<tr>';
        foreach (['No.', 'Blok / Unit', 'Nama Pembeli', 'Nilai Jual', 'Total Terbayar', 'Sisa Piutang', 'Sales', 'Cara Bayar', 'Periode', 'Jatuh Tempo'] as $h) {
            $html .= '<th>' . $esc($h) . '</th>';
        }
        foreach ($cashCols as $cc) {
            $html .= '<th>' . $esc($cc['label']) . '</th>';
        }
        $html .= '</tr>';

        $no         = 1;
        $sumPrice   = 0;
        $sumPaid    = 0;
        $sumRem     = 0;
        $monthSums  = array_fill_keys(array_column($cashCols, 'ym'), 0);

        foreach ($combined as $idx => $row) {
            $sumPrice += (int) $row['price'];
            $sumPaid  += (int) $row['total_paid'];
            $sumRem   += (int) $row['remaining'];
            $cls       = ($idx % 2 === 1) ? ' class="zebra"' : '';

            $html .= '<tr' . $cls . '>';
            $html .= '<td class="center">' . $no++ . '</td>';
            $html .= '<td class="center"><b>' . $esc($row['unit_code']) . '</b></td>';
            $html .= '<td>' . $esc($row['buyer_name']) . '</td>';
            $html .= '<td class="num">' . (int) $row['price'] . '</td>';
            $html .= '<td class="num">' . (int) $row['total_paid'] . '</td>';
            $html .= '<td class="num">' . (int) $row['remaining'] . '</td>';
            $html .= '<td>' . $esc($row['sales_name']) . '</td>';
            $html .= '<td>' . $esc($row['payment_method']) . '</td>';
            $html .= '<td class="center">' . $esc($row['periode']) . '</td>';
            $html .= '<td>' . $esc($row['due_date_note']) . '</td>';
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

        // Bold summary footer row
        $html .= '<tr class="total">';
        $html .= '<td colspan="3">TOTAL (' . count($combined) . ' data)</td>';
        $html .= '<td class="num">' . $sumPrice . '</td>';
        $html .= '<td class="num">' . $sumPaid . '</td>';
        $html .= '<td class="num">' . $sumRem . '</td>';
        $html .= '<td colspan="4"></td>';
        foreach ($cashCols as $cc) {
            $mSum  = $monthSums[$cc['ym']];
            $html .= '<td class="num">' . ($mSum > 0 ? $mSum : '') . '</td>';
        }
        $html .= '</tr>';

        $html .= '</table></body></html>';

        ActivityLogger::log('SUBMISSION', 'Export Excel', 'Mengunduh laporan Rekap Data Penjualan (.xls, ' . $rangeLabel . ').', 'INFO');

        $filename = 'Rekap_Data_Penjualan_' . date('Ymd_His') . '.xls';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.ms-excel; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'max-age=0')
            ->setBody("\xEF\xBB\xBF" . $html);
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
