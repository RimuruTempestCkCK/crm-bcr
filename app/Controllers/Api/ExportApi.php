<?php

namespace App\Controllers\Api;

use App\Libraries\ActivityLogger;
use App\Libraries\SalesSupport;
use App\Libraries\Workflow;
use App\Models\SubmissionModel;
use CodeIgniter\HTTP\ResponseInterface;

class ExportApi extends BaseApiController
{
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

        $combined              = SalesSupport::filterRekapRows(SalesSupport::buildRekapRows(), $yearParam, $statusParam, $searchParam);
        [$startYear, $endYear] = SalesSupport::resolveYearRange($yearParam, $combined);
        $cashCols              = $modeParam === 'summary' ? [] : SalesSupport::buildMonthColumns($startYear, $endYear);

        $esc        = static fn ($v): string => SalesSupport::excelEscape($v);
        $rangeLabel = strtolower($yearParam) === 'all' || $yearParam === ''
            ? 'Semua Tahun'
            : ($startYear === $endYear ? "Tahun {$startYear}" : "Periode {$startYear}–{$endYear}");

        $filterParts = [$rangeLabel, $modeParam === 'summary' ? 'Ringkasan' : 'Cash In Bulanan'];
        if ($statusParam !== '' && strtolower($statusParam) !== 'all') {
            $filterParts[] = 'Status: ' . SalesSupport::statusDisplayLabel($statusParam);
        }
        if ($searchParam !== '') {
            $filterParts[] = 'Pencarian: "' . $searchParam . '"';
        }
        $filterDesc = implode(' · ', $filterParts);

        $activeRules = SalesSupport::activeCommissionRules();
        $ratePct     = SalesSupport::commissionRatePct();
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
                : SalesSupport::resolveCommissionBreakdown(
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
            $html .= '<td class="center">' . $esc(SalesSupport::statusDisplayLabel((string) $row['status'], ! empty($row['is_expired_revisi']))) . '</td>';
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

        $esc         = static fn ($v): string => SalesSupport::excelEscape($v);
        $filterParts = ['Daftar Pengajuan'];
        if ($statusParam !== '' && strtolower($statusParam) !== 'all') {
            $filterParts[] = 'Status: ' . SalesSupport::statusDisplayLabel($statusParam);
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
            SubmissionApi::attachTimeoutMeta($s);
            $statusTxt = SalesSupport::statusDisplayLabel((string) ($s['status'] ?? 'Pending'), ! empty($s['is_expired_revisi']));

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
}
