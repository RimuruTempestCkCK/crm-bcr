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
     * Returns structured JSON matching "Rekap Data Penjualan.xlsx" Sheet 1
     * ("Rekap Jadwal Pembayaran") for the Admin web table (2026–2031).
     */
    public function rekap(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat melihat Rekap Data Penjualan.')) {
            return $denied;
        }

        $yearParam = trim((string) ($this->request->getGet('year') ?? 'all'));
        $startYear = 2026;
        $endYear   = 2031;
        if ($yearParam !== '' && strtolower($yearParam) !== 'all') {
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

        // 1. Imported baseline records from "Rekap Data Penjualan.xlsx" (sales_rekap table)
        if ($db->tableExists('sales_rekap')) {
            $rekapRaw = $db->table('sales_rekap')->orderBy('id', 'ASC')->get()->getResultArray();
            foreach ($rekapRaw as $r) {
                $cashMap = json_decode((string) ($r['cash_in_json'] ?? '{}'), true);
                if (! is_array($cashMap)) {
                    $cashMap = [];
                }
                $rows[] = [
                    'id'             => (int) $r['id'],
                    'source'         => 'excel',
                    'unit_code'      => (string) ($r['unit_code'] ?? ''),
                    'buyer_name'     => (string) ($r['buyer_name'] ?? ''),
                    'price'          => (int) ($r['price'] ?? 0),
                    'sales_name'     => (string) ($r['sales_name'] ?? ''),
                    'payment_method' => (string) ($r['payment_method'] ?? ''),
                    'periode'        => (string) ($r['periode'] ?? ''),
                    'due_date_note'  => (string) ($r['due_date_note'] ?? ''),
                    'status'         => 'Approved',
                    'cash_in'        => $cashMap,
                ];
            }
        }

        // 2. Live submissions from the web workflow
        $liveRaw = (new SubmissionModel())->orderBy('id', 'ASC')->findAll();
        foreach ($liveRaw as $s) {
            $subYm   = ! empty($s['submitted_at']) ? substr((string) $s['submitted_at'], 0, 7) : date('Y-m');
            $periode = ! empty($s['periode_label']) ? (string) $s['periode_label'] : self::indonesianMonthLabel($subYm);
            $fee     = (int) ($s['booking_fee'] ?? 0);
            $status  = (string) ($s['status'] ?? 'Pending');

            $cashIn = [];
            if ($fee > 0 && $status !== 'Rejected') {
                $cashIn[$subYm] = $fee;
            }

            $rows[] = [
                'source'         => 'submission',
                'unit_code'      => (string) ($s['unit_code'] ?? ''),
                'buyer_name'     => (string) ($s['buyer_name'] ?? ''),
                'price'          => (int) ($s['price'] ?? 0),
                'sales_name'     => (string) ($s['sales_name'] ?? ''),
                'payment_method' => (string) ($s['payment_method'] ?? ''),
                'periode'        => $periode,
                'due_date_note'  => (string) ($s['due_date_note'] ?? ''),
                'status'         => $status,
                'cash_in'        => $cashIn,
            ];
        }

        return $this->jsonOk([
            'year'   => $yearParam,
            'months' => $months,
            'rows'   => $rows,
        ]);
    }

    /**
     * Records or updates a monthly installment (Cash In) payment in sales_rekap.
     */
    public function saveRekapPayment(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mencatat pembayaran cicilan.')) {
            return $denied;
        }

        $db = Database::connect();
        if (! $db->tableExists('sales_rekap')) {
            return $this->jsonError('Tabel sales_rekap belum tersedia.', 500);
        }

        $row = $db->table('sales_rekap')->where('id', $id)->get()->getRowArray();
        if (! $row) {
            return $this->jsonError('Data rekap penjualan tidak ditemukan.', 404);
        }

        $in     = $this->input();
        $ym     = trim((string) ($in['ym'] ?? ''));
        $amount = max(0, (int) ($in['amount'] ?? 0));

        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            return $this->jsonError('Format bulan tidak valid (gunakan YYYY-MM).');
        }

        $cashMap = json_decode((string) ($row['cash_in_json'] ?? '{}'), true);
        if (! is_array($cashMap)) {
            $cashMap = [];
        }

        $oldAmount = isset($cashMap[$ym]) ? (int) $cashMap[$ym] : 0;
        if ($amount > 0) {
            $cashMap[$ym] = $amount;
        } else {
            unset($cashMap[$ym]);
        }

        $db->table('sales_rekap')->where('id', $id)->update([
            'cash_in_json' => json_encode($cashMap, JSON_UNESCAPED_UNICODE),
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log(
            'DATABASE',
            'Catat Cicilan',
            "Pembayaran {$row['unit_code']} ({$row['buyer_name']}) bulan {$ym}: Rp " . number_format($oldAmount, 0, ',', '.') . ' -> Rp ' . number_format($amount, 0, ',', '.') . '.',
            'INFO'
        );

        return $this->jsonOk([
            'message' => "Pembayaran {$row['unit_code']} bulan {$ym} berhasil disimpan.",
            'cash_in' => $cashMap,
        ]);
    }

    /**
     * Generates an Excel-compatible (.xls) report matching "Rekap Data Penjualan.xlsx"
     * Sheet 1 layout: Rekap Jadwal Pembayaran (combines sales_rekap + live submissions).
     */
    public function exportExcel(): ResponseInterface
    {
        $yearParam = trim((string) ($this->request->getGet('year') ?? 'all'));
        $startYear = 2026;
        $endYear   = 2031;
        if ($yearParam !== '' && strtolower($yearParam) !== 'all') {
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

        if (! $this->isSales() && $db->tableExists('sales_rekap')) {
            $rekapRaw = $db->table('sales_rekap')->orderBy('id', 'ASC')->get()->getResultArray();
            foreach ($rekapRaw as $r) {
                $cashMap = json_decode((string) ($r['cash_in_json'] ?? '{}'), true);
                if (! is_array($cashMap)) {
                    $cashMap = [];
                }
                $combined[] = [
                    'unit_code'      => (string) ($r['unit_code'] ?? ''),
                    'buyer_name'     => (string) ($r['buyer_name'] ?? ''),
                    'price'          => (int) ($r['price'] ?? 0),
                    'sales_name'     => (string) ($r['sales_name'] ?? ''),
                    'payment_method' => (string) ($r['payment_method'] ?? ''),
                    'periode'        => (string) ($r['periode'] ?? ''),
                    'due_date_note'  => (string) ($r['due_date_note'] ?? ''),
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
            $cashMap = [];
            if ($fee > 0 && ($s['status'] ?? '') !== 'Rejected') {
                $cashMap[$subYm] = $fee;
            }
            $combined[] = [
                'unit_code'      => (string) ($s['unit_code'] ?? ''),
                'buyer_name'     => (string) ($s['buyer_name'] ?? ''),
                'price'          => (int) ($s['price'] ?? 0),
                'sales_name'     => (string) ($s['sales_name'] ?? ''),
                'payment_method' => (string) ($s['payment_method'] ?? ''),
                'periode'        => $periode,
                'due_date_note'  => (string) ($s['due_date_note'] ?? ''),
                'cash_in'        => $cashMap,
            ];
        }

        $esc = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        $html  = '<!doctype html><html><head><meta charset="utf-8"><style>';
        $html .= 'body{font-family:Inter,Arial,sans-serif;font-size:11pt;color:#11241f}';
        $html .= 'table{border-collapse:collapse}';
        $html .= 'th,td{border:1px solid #cbd5e1;padding:6px 10px;white-space:nowrap}';
        $html .= 'th{background:#113B31;color:#ffffff;font-weight:bold;text-align:center}';
        $html .= '.title{font-size:14pt;font-weight:bold;color:#113B31;border:none;text-align:left;padding:4px 0}';
        $html .= '.subtitle{font-size:11pt;color:#4b6059;border:none;text-align:left;padding:0 0 10px}';
        $html .= '.num{mso-number-format:"#,##0";text-align:right}';
        $html .= '.center{text-align:center}';
        $html .= '</style></head><body><table>';

        $colspan = 8 + count($cashCols);
        $html   .= '<tr><td colspan="' . $colspan . '" class="title">Rekap Jadwal Pembayaran</td></tr>';
        $html   .= '<tr><td colspan="' . $colspan . '" class="subtitle">Bumi Citra Regency</td></tr>';
        $html   .= '<tr>';
        foreach (['No.', 'Blok / Unit', 'Nama Pembeli', 'Nilai Jual', 'Sales', 'Cara Bayar', 'Periode', 'Jatuh Tempo'] as $h) {
            $html .= '<th>' . $esc($h) . '</th>';
        }
        foreach ($cashCols as $cc) {
            $html .= '<th>' . $esc($cc['label']) . '</th>';
        }
        $html .= '</tr>';

        $no = 1;
        foreach ($combined as $row) {
            $html .= '<tr>';
            $html .= '<td class="center">' . $no++ . '</td>';
            $html .= '<td class="center">' . $esc($row['unit_code']) . '</td>';
            $html .= '<td>' . $esc($row['buyer_name']) . '</td>';
            $html .= '<td class="num">' . (int) $row['price'] . '</td>';
            $html .= '<td>' . $esc($row['sales_name']) . '</td>';
            $html .= '<td>' . $esc($row['payment_method']) . '</td>';
            $html .= '<td class="center">' . $esc($row['periode']) . '</td>';
            $html .= '<td>' . $esc($row['due_date_note']) . '</td>';
            foreach ($cashCols as $cc) {
                $val   = array_key_exists($cc['ym'], $row['cash_in']) ? (int) $row['cash_in'][$cc['ym']] : '';
                $html .= '<td class="num">' . $val . '</td>';
            }
            $html .= '</tr>';
        }

        $html .= '</table></body></html>';

        ActivityLogger::log('SUBMISSION', 'Export Excel', 'Mengunduh laporan Rekap Data Penjualan (.xls, tahun: ' . $yearParam . ').', 'INFO');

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
