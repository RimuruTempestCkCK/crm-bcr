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

        $subModel  = new SubmissionModel();
        $unitModel = new UnitModel();

        $allSubs = $subModel->orderBy('id', 'DESC')->findAll();
        if ($this->isSales()) {
            $allSubs = array_values(array_filter(
                $allSubs,
                static fn (array $s): bool => (int) $s['sales_user_id'] === $userId
            ));
        }

        // Filter by submitted_at date range when provided
        $visibleSubs = array_values(array_filter($allSubs, static function (array $s) use ($dateFrom, $dateTo): bool {
            $d = ! empty($s['submitted_at']) ? substr((string) $s['submitted_at'], 0, 10) : substr((string) ($s['created_at'] ?? ''), 0, 10);
            if ($dateFrom !== '' && $d < $dateFrom) {
                return false;
            }
            if ($dateTo !== '' && $d > $dateTo) {
                return false;
            }

            return true;
        }));

        $total    = count($visibleSubs);
        $pending  = 0;
        $approved = 0;
        $rejected = 0;
        $myQueue  = 0;

        foreach ($visibleSubs as $s) {
            $st  = (string) ($s['status'] ?? 'Pending');
            $stg = (int) ($s['current_stage'] ?? 1);
            if ($st === 'Pending') {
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

        // Build Line Chart trend series (last 7 days by default, or selected range up to 31 days; monthly if > 31 days)
        $endDate   = $dateTo !== '' ? $dateTo : date('Y-m-d');
        $startDate = $dateFrom !== '' ? $dateFrom : date('Y-m-d', strtotime($endDate . ' -6 days'));
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $startTs = strtotime($startDate);
        $endTs   = strtotime($endDate);
        $diffDay = (int) round(($endTs - $startTs) / 86400);
        $trend   = [];

        if ($diffDay <= 31) {
            $buckets = [];
            for ($t = $startTs; $t <= $endTs; $t += 86400) {
                $k           = date('Y-m-d', $t);
                $buckets[$k] = ['label' => date('d M', $t), 'submitted' => 0, 'approved' => 0];
            }
            foreach ($visibleSubs as $s) {
                $k = ! empty($s['submitted_at']) ? substr((string) $s['submitted_at'], 0, 10) : substr((string) ($s['created_at'] ?? ''), 0, 10);
                if (isset($buckets[$k])) {
                    $buckets[$k]['submitted']++;
                    if (($s['status'] ?? '') === 'Approved') {
                        $buckets[$k]['approved']++;
                    }
                }
            }
            $trend = array_values($buckets);
        } else {
            $buckets = [];
            $cur     = strtotime(date('Y-m-01', $startTs));
            $last    = strtotime(date('Y-m-01', $endTs));
            while ($cur <= $last) {
                $k           = date('Y-m', $cur);
                $buckets[$k] = ['label' => date('M y', $cur), 'submitted' => 0, 'approved' => 0];
                $cur         = strtotime('+1 month', $cur);
            }
            foreach ($visibleSubs as $s) {
                $k = ! empty($s['submitted_at']) ? substr((string) $s['submitted_at'], 0, 7) : substr((string) ($s['created_at'] ?? ''), 0, 7);
                if (isset($buckets[$k])) {
                    $buckets[$k]['submitted']++;
                    if (($s['status'] ?? '') === 'Approved') {
                        $buckets[$k]['approved']++;
                    }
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
            $r['can_decide']  = $myStage !== null && $r['status'] === 'Pending' && (int) $r['current_stage'] === $myStage;
        }
        unset($r);

        return $this->jsonOk([
            'kpi' => [
                'submissions_total'    => $total,
                'submissions_pending'  => $pending,
                'submissions_approved' => $approved,
                'submissions_rejected' => $rejected,
                'my_queue'             => $myQueue,
                'units_total'          => $unitTotal,
                'units_available'      => $unitAvail,
            ],
            'trend'  => $trend,
            'recent' => $visibleSubs,
        ]);
    }
}
