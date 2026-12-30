<?php

namespace App\Libraries;

use App\Controllers\Api\SubmissionApi;
use App\Models\CommissionRuleModel;
use App\Models\PaymentSchemeModel;
use App\Models\SubmissionModel;
use Config\Database;

/**
 * Shared read/calculation helpers for submissions, payment schemes,
 * commissions, sales recap, and Excel export.
 */
class SalesSupport
{
    public static function findPaymentSchemeByName(string $name): ?array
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

    public static function lookupSchemeBookingFee(string $paymentMethod): int
    {
        $row = self::findPaymentSchemeByName($paymentMethod);
        if ($row !== null) {
            return max(0, (int) ($row['booking_fee'] ?? 0));
        }

        return 10000000;
    }

    /**
     * Counts units currently occupying each payment scheme quota (Pending, non-expired Revisi, Approved submissions + unlinked contracts).
     *
     * @return array<string, int>
     */
    public static function getSchemeUsedCounts(?int $excludeSubId = null, $db = null): array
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
    public static function enrichSchemesWithQuota(array $rows): array
    {
        $usedMap = self::getSchemeUsedCounts();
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

    public static function checkSchemeQuotaAvailable(string $paymentMethod, ?int $excludeSubId = null, $db = null): ?string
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
        $usedMap = self::getSchemeUsedCounts($excludeSubId, $db);
        $used    = $usedMap[strtolower($name)] ?? 0;
        if ($used >= $quota) {
            return 'Kuota skema "' . $name . '" sudah penuh (' . $used . '/' . $quota . ' unit terpakai). Silakan pilih skema pembayaran lain.';
        }

        return null;
    }

    public static function allCommissionRules(): array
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

    public static function activeCommissionRules(): array
    {
        return array_values(array_filter(
            self::allCommissionRules(),
            static fn (array $r): bool => (int) ($r['is_active'] ?? 1) === 1
        ));
    }

    public static function syncLegacyCommissionSetting(): void
    {
        $salesPct = 0.0;
        foreach (self::activeCommissionRules() as $r) {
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

    public static function hasCommissionSnapshotColumns($db): bool
    {
        return $db->fieldExists('commission_rate_pct', 'submissions')
            && $db->fieldExists('commission_amount', 'submissions');
    }

    /**
     * Resolves full itemized SOP commission breakdown consistently across Sales, Finance, Admin, Rekap, and Export.
     */
    public static function resolveCommissionBreakdown(array $submission, array $activeRules, float $fallbackRatePct = 1.5): array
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

    public static function commissionRatePct(): float
    {
        $rules = self::activeCommissionRules();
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

    public static function buildRekapRows(): array
    {
        $rows         = [];
        $linkedSubIds = [];
        $db           = Database::connect();
        $activeRules  = self::activeCommissionRules();
        $ratePct      = self::commissionRatePct();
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
            SubmissionApi::attachTimeoutMeta($metaCopy);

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

    public static function filterRekapRows(array $rows, string $yearParam, string $statusParam, string $searchParam): array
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

    public static function excelEscape($value): string
    {
        $str = (string) $value;
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
            $str = "'" . $str;
        }

        return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
    }

    public static function resolveYearRange(string $yearParam, array $rows = []): array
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

    public static function buildMonthColumns(int $startYear, int $endYear): array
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

    public static function statusDisplayLabel(string $status, bool $isExpired = false): string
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

    public static function parseIndonesianPeriodeYm(string $raw): ?string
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

    public static function indonesianMonthLabel(string $ym): string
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
