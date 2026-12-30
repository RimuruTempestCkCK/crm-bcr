<?php

namespace App\Controllers\Api;

use App\Libraries\Workflow;
use App\Models\SubmissionApprovalModel;
use App\Models\SubmissionModel;
use App\Models\UnitModel;
use CodeIgniter\HTTP\ResponseInterface;

class DashboardApi extends BaseApiController
{
    public function summary(): ResponseInterface
    {
        $role    = $this->currentRole();
        $userId  = $this->currentUser()['id'];
        $myStage = Workflow::stageForRole($role);

        $dateFrom = trim((string) $this->request->getGet('date_from'));
        $dateTo   = trim((string) $this->request->getGet('date_to'));
        if ($dateFrom !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $dateFrom = '';
        }
        if ($dateTo !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $dateTo = '';
        }
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        // Default to current year if neither date is provided
        $endDate   = $dateTo !== '' ? $dateTo : date('Y-m-d');
        $startDate = $dateFrom !== '' ? $dateFrom : date('Y-01-01', strtotime($endDate));
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }
        $dateFrom = $startDate;
        $dateTo   = $endDate;

        SubmissionApi::expireOverdueSubmissions();

        $subModel  = new SubmissionModel();
        $unitModel = new UnitModel();

        $allSubs = $subModel->orderBy('id', 'DESC')->findAll();
        if ($this->isSales()) {
            $allSubs = array_values(array_filter(
                $allSubs,
                static fn (array $s): bool => (int) $s['sales_user_id'] === $userId
            ));
        }

        // Filter by submitted_at date range
        $visibleSubs = array_values(array_filter($allSubs, static function (array $s) use ($dateFrom, $dateTo): bool {
            $d = ! empty($s['submitted_at']) ? substr((string) $s['submitted_at'], 0, 10) : substr((string) ($s['created_at'] ?? ''), 0, 10);
            return $d >= $dateFrom && $d <= $dateTo;
        }));

        // Build Line Chart trend series (daily if <= 31 days; monthly if > 31 days)
        $startTs     = strtotime($startDate);
        $endTs       = strtotime($endDate);
        $diffDay     = (int) round(($endTs - $startTs) / 86400);
        $trend       = [];
        $soldTotal   = 0;
        $soldRevenue = 0;
        foreach ($visibleSubs as $s) {
            if (($s['status'] ?? '') === 'Approved') {
                $soldTotal++;
                $soldRevenue += (int) ($s['price'] ?? 0);
            }
        }

        $linkedSubIds = [];
        $contracts    = [];
        $db           = \Config\Database::connect();
        if (! $this->isSales() && $db->tableExists('sale_contracts')) {
            $contracts = $db->table('sale_contracts')->get()->getResultArray();
            foreach ($contracts as $c) {
                if (! empty($c['submission_id'])) {
                    $linkedSubIds[(int) $c['submission_id']] = true;
                }
            }
        }

        if ($diffDay <= 31) {
            $buckets = [];
            for ($t = $startTs; $t <= $endTs; $t += 86400) {
                $k           = date('Y-m-d', $t);
                $buckets[$k] = ['label' => date('d M', $t), 'submitted' => 0, 'approved' => 0, 'revenue' => 0];
            }
            foreach ($visibleSubs as $s) {
                $k = ! empty($s['submitted_at']) ? substr((string) $s['submitted_at'], 0, 10) : substr((string) ($s['created_at'] ?? ''), 0, 10);
                if (isset($buckets[$k])) {
                    $buckets[$k]['submitted']++;
                    if (($s['status'] ?? '') === 'Approved') {
                        $buckets[$k]['approved']++;
                        $buckets[$k]['revenue'] += (int) ($s['price'] ?? 0);
                    }
                }
            }
            // Include finalized sale_contracts (not already linked to a submission) for non-Sales roles
            foreach ($contracts as $c) {
                if (! empty($c['submission_id']) && isset($linkedSubIds[(int) $c['submission_id']])) {
                    continue;
                }
                $mk = $this->parsePeriodMonth((string) ($c['periode'] ?? ''));
                $dk = $mk !== null ? $mk . '-01' : (! empty($c['created_at']) ? substr((string) $c['created_at'], 0, 10) : null);
                if ($dk !== null && isset($buckets[$dk])) {
                    $price = (int) ($c['price'] ?? 0);
                    $buckets[$dk]['approved']++;
                    $buckets[$dk]['revenue'] += $price;
                    $soldTotal++;
                    $soldRevenue += $price;
                }
            }
            $trend = array_values($buckets);
        } else {
            $buckets = [];
            $cur     = strtotime(date('Y-m-01', $startTs));
            $last    = strtotime(date('Y-m-01', $endTs));
            while ($cur <= $last) {
                $k           = date('Y-m', $cur);
                $buckets[$k] = ['label' => date('M y', $cur), 'submitted' => 0, 'approved' => 0, 'revenue' => 0];
                $cur         = strtotime('+1 month', $cur);
            }
            foreach ($visibleSubs as $s) {
                $k = ! empty($s['submitted_at']) ? substr((string) $s['submitted_at'], 0, 7) : substr((string) ($s['created_at'] ?? ''), 0, 7);
                if (isset($buckets[$k])) {
                    $buckets[$k]['submitted']++;
                    if (($s['status'] ?? '') === 'Approved') {
                        $buckets[$k]['approved']++;
                        $buckets[$k]['revenue'] += (int) ($s['price'] ?? 0);
                    }
                }
            }
            // Include finalized sale_contracts (not already linked to a submission) for non-Sales roles on monthly view
            foreach ($contracts as $c) {
                if (! empty($c['submission_id']) && isset($linkedSubIds[(int) $c['submission_id']])) {
                    continue;
                }
                $mk = $this->parsePeriodMonth((string) ($c['periode'] ?? ''));
                if ($mk !== null && isset($buckets[$mk])) {
                    $price = (int) ($c['price'] ?? 0);
                    $buckets[$mk]['approved']++;
                    $buckets[$mk]['revenue'] += $price;
                    $soldTotal++;
                    $soldRevenue += $price;
                }
            }
            $trend = array_values($buckets);
        }

        $units     = $unitModel->findAll();
        $unitTotal = count($units);
        $unitAvail = 0;
        foreach ($units as $u) {
            if (strtolower(trim((string) ($u['status'] ?? 'Tersedia'))) === 'tersedia') {
                $unitAvail++;
            }
        }

        $ids  = array_map(static fn (array $s): int => (int) $s['id'], $visibleSubs);
        $logs = $ids === [] ? [] : (new SubmissionApprovalModel())
            ->whereIn('submission_id', $ids)
            ->orderBy('id', 'ASC')
            ->findAll();
        $bySub = [];
        foreach ($logs as $l) {
            $bySub[(int) $l['submission_id']][] = $l;
        }
        foreach ($visibleSubs as &$r) {
            $r['approvals']   = $bySub[(int) $r['id']] ?? [];
            $r['stage_label'] = Workflow::stageLabel((int) $r['current_stage']);
            $r['stage_short'] = Workflow::stageShort((int) $r['current_stage']);
            $r['can_decide']   = $myStage !== null && in_array($r['status'], ['Pending', 'Revisi'], true) && (int) $r['current_stage'] === $myStage;
            $r['can_revisi']   = $r['can_decide'] && $myStage === Workflow::FINAL_STAGE;
            $r['can_resubmit'] = $this->isSales() && (int) $r['sales_user_id'] === $userId && $r['status'] === 'Revisi' && (int) $r['current_stage'] === 0;
            SubmissionApi::attachTimeoutMeta($r);
        }
        unset($r);

        $total    = count($visibleSubs);
        $pending  = 0;
        $approved = 0;
        $rejected = 0;
        $myQueue  = 0;

        foreach ($visibleSubs as $s) {
            $st  = (string) ($s['status'] ?? 'Pending');
            $stg = (int) ($s['current_stage'] ?? 1);
            if (in_array($st, ['Pending', 'Revisi'], true) && empty($s['is_expired_revisi'])) {
                $pending++;
                if ($myStage !== null && $stg === $myStage) {
                    $myQueue++;
                }
            } elseif ($st === 'Approved') {
                $approved++;
            } elseif ($st === 'Rejected') {
                $rejected++;
            }
        }

        return $this->jsonOk([
            'kpi' => [
                'submissions_total'    => $total,
                'submissions_pending'  => $pending,
                'submissions_approved' => $approved,
                'submissions_rejected' => $rejected,
                'sold_total'           => $soldTotal,
                'sold_revenue'         => $soldRevenue,
                'my_queue'             => $myQueue,
                'units_total'          => $unitTotal,
                'units_available'      => $unitAvail,
            ],
            'trend_mode' => $diffDay <= 31 ? 'day' : 'month',
            'date_from'  => $dateFrom,
            'date_to'    => $dateTo,
            'trend'      => $trend,
            'recent'     => $visibleSubs,
        ]);
    }

    private function parsePeriodMonth(string $raw): ?string
    {
        $raw = strtolower(trim($raw));
        if ($raw === '') {
            return null;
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
        $norm = strtr($raw, $map);
        $ts   = strtotime('1 ' . $norm);

        return $ts !== false ? date('Y-m', $ts) : null;
    }
}
