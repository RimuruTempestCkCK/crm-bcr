<?php

namespace App\Controllers\Api;

use App\Models\AdSpendModel;
use App\Models\AppointmentModel;
use App\Models\BookingApprovalModel;
use App\Models\BookingModel;
use App\Models\LeadLockLogModel;
use App\Models\LeadLogModel;
use App\Models\LeadModel;
use App\Models\MarketingContentModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class CrmApi extends BaseApiController
{
    public function bootstrap(): ResponseInterface
    {
        return $this->jsonOk($this->buildSnapshot());
    }

    protected function buildSnapshot(): array
    {
        $user     = $this->currentUser();
        $role     = $this->currentRole();
        $isSales  = $this->isSales();
        $isMgr    = $this->isManager();
        $isAppr   = $this->isApprover();
        $stage    = $this->approverStage();
        $picIndex = $isSales ? $this->getSalesPicIndex() : null;
        $mgrPics  = $isMgr ? $this->getManagedPicIndices() : [];
        $mgrUsers = $isMgr ? $this->getManagedSalesUsers() : [];
        $mgrUids  = array_map(static fn (array $u): int => (int) $u['id'], $mgrUsers);

        $allLeads    = (new LeadModel())->orderBy('id', 'ASC')->findAll();
        $allBookings = (new BookingModel())->orderBy('id', 'DESC')->findAll();
        $allAppts    = (new AppointmentModel())->orderBy('scheduled_date', 'ASC')->orderBy('scheduled_time', 'ASC')->findAll();

        $leads = $allLeads;
        if ($isSales) {
            $uid   = (int) $user['id'];
            $leads = array_values(array_filter(
                $allLeads,
                static fn (array $r): bool => ((int) ($r['is_locked'] ?? 1) === 0)
                    || ($picIndex !== null && (int) $r['pic_index'] === $picIndex)
                    || ((int) ($r['sales_user_id'] ?? 0) === $uid)
            ));
        } elseif ($isMgr) {
            $leads = array_values(array_filter(
                $allLeads,
                static fn (array $r): bool => in_array((int) $r['pic_index'], $mgrPics, true)
                    || in_array((int) ($r['sales_user_id'] ?? 0), $mgrUids, true)
            ));
        }

        $leadIds = array_map(static fn (array $r): int => (int) $r['id'], $leads);
        $logs    = ($isSales || $isMgr)
            ? ($leadIds === [] ? [] : (new LeadLogModel())->whereIn('lead_id', $leadIds)->orderBy('id', 'ASC')->findAll())
            : (new LeadLogModel())->orderBy('id', 'ASC')->findAll();

        $logsByLead = [];
        foreach ($logs as $log) {
            $logsByLead[(int) $log['lead_id']][] = $log;
        }
        $formattedLeads = array_map(
            fn (array $r): array => $this->formatLead($r, $logsByLead[(int) $r['id']] ?? []),
            $leads
        );

        $bookings = $allBookings;
        if ($isSales) {
            $uid      = (int) $user['id'];
            $bookings = array_values(array_filter(
                $allBookings,
                static fn (array $b): bool => ($picIndex !== null && (int) $b['pic_index'] === $picIndex)
                    || ((int) ($b['sales_user_id'] ?? 0) === $uid)
            ));
        } elseif ($isMgr) {
            $bookings = array_values(array_filter(
                $allBookings,
                static fn (array $b): bool => in_array((int) $b['pic_index'], $mgrPics, true)
                    || in_array((int) ($b['sales_user_id'] ?? 0), $mgrUids, true)
            ));
        }

        $bIds       = array_map(static fn (array $b): int => (int) $b['id'], $bookings);
        $apprRows   = $bIds === [] ? [] : (new BookingApprovalModel())->whereIn('booking_id', $bIds)->orderBy('id', 'ASC')->findAll();
        $apprByBook = [];
        foreach ($apprRows as $ar) {
            $apprByBook[(int) $ar['booking_id']][] = $ar;
        }
        foreach ($bookings as &$b) {
            $b['id']             = (int) $b['id'];
            $b['lead_id']        = (int) $b['lead_id'];
            $b['pic_index']      = (int) $b['pic_index'];
            $b['price']          = (int) $b['price'];
            $b['booking_fee']    = (int) $b['booking_fee'];
            $b['paid_amount']    = (int) $b['paid_amount'];
            $b['approval_stage'] = (int) $b['approval_stage'];
            $b['closing_fee_snapshot'] = (int) $b['closing_fee_snapshot'];
            $b['won_bonus_snapshot']   = (int) $b['won_bonus_snapshot'];
            $b['approvals']      = $apprByBook[$b['id']] ?? [];
        }
        unset($b);

        $appointments = $allAppts;
        if ($isSales) {
            $uid          = (int) $user['id'];
            $appointments = array_values(array_filter(
                $allAppts,
                static fn (array $a): bool => ($picIndex !== null && (int) $a['pic_index'] === $picIndex)
                    || ((int) ($a['sales_user_id'] ?? 0) === $uid)
            ));
        } elseif ($isMgr) {
            $appointments = array_values(array_filter(
                $allAppts,
                static fn (array $a): bool => in_array((int) $a['pic_index'], $mgrPics, true)
                    || in_array((int) ($a['sales_user_id'] ?? 0), $mgrUids, true)
            ));
        }

        $allowMarketing = in_array($role, ['Superadmin', 'Admin'], true) || ($isAppr && $stage >= 2);
        $rawSpends      = $allowMarketing ? (new AdSpendModel())->orderBy('spend_date', 'DESC')->findAll() : [];
        $spends         = array_map(fn (array $s): array => [$this->toDayNum($s['spend_date']), (int) $s['meta_cost'], (int) $s['tiktok_cost']], $rawSpends);
        $adSpends       = array_map(fn (array $s): array => [
            'id' => (int) $s['id'], 'spend_date' => $s['spend_date'], 'day_num' => $this->toDayNum($s['spend_date']),
            'meta_cost' => (int) $s['meta_cost'], 'tiktok_cost' => (int) $s['tiktok_cost'],
        ], $rawSpends);

        $contents = ! $allowMarketing ? [] : array_map(
            static fn (array $c): array => [
                'id' => (int) $c['id'], 'code' => $c['code'], 't' => $c['title'],
                'format' => $c['format'], 'ok' => (bool) $c['is_approved'], 'live' => (bool) $c['is_live'],
            ],
            (new MarketingContentModel())->orderBy('id', 'ASC')->findAll()
        );

        $salesRows = $this->getSalesRows();
        if ($isSales) {
            $salesRows = $picIndex === null ? [] : array_values(array_filter($salesRows, static fn (array $r): bool => (int) $r['pic_index'] === $picIndex));
        } elseif ($isMgr) {
            $salesRows = array_values(array_filter($salesRows, static fn (array $r): bool => in_array((int) $r['pic_index'], $mgrPics, true)));
        }
        $sales  = array_values(array_map(static fn (array $r): string => trim((string) ($r['pic_name'] ?? '')), $salesRows));
        $target = array_values(array_map(static fn (array $r): int => (int) $r['target_units'], $salesRows));

        $users = in_array($role, ['Superadmin', 'Admin'], true)
            ? array_map(static function (array $u): array {
                $u['role'] = self::normalizeRole($u['role'] ?? null) ?: ($u['role'] ?? '');
                $u['manager_id'] = $u['manager_id'] !== null ? (int) $u['manager_id'] : null;
                $u['approver_stage'] = $u['approver_stage'] !== null ? (int) $u['approver_stage'] : null;

                return $u;
            }, (new UserModel())->select('id, name, email, role, is_active, manager_id, approver_stage, team_label, created_at')->orderBy('id', 'ASC')->findAll())
            : [];

        $lockLogs = in_array($role, ['Superadmin', 'Admin'], true)
            ? (new LeadLockLogModel())->orderBy('id', 'DESC')->findAll(200)
            : [];

        $units = $this->computeSyncedUnits($allLeads, $allBookings);

        return [
            'leads'           => $formattedLeads,
            'bookings'        => $bookings,
            'appointments'    => $appointments,
            'lockLogs'        => $lockLogs,
            'spend'           => $spends,
            'adSpends'        => $adSpends,
            'content'         => $contents,
            'target'          => $target,
            'sales'           => $sales,
            'salesList'       => $salesRows,
            'teamMembers'     => $mgrUsers,
            'users'           => $users,
            'units'           => array_map(static fn (array $u): string => $u['code'], $units),
            'unitList'        => $units,
            'settings'        => $this->getSettingsMap(),
            'isSuperadmin'    => $this->isSuperadmin(),
            'isAdmin'         => $this->isAdmin(),
            'isManager'       => $isMgr,
            'isApprover'      => $isAppr,
            'approverStage'   => $stage ?: null,
            'isSales'         => $isSales,
            'canEditSettings' => $this->canEditSettings(),
            'salesPicIndex'   => $picIndex,
            'userRole'        => $role,
            'teamLabel'       => $user['team_label'] ?? '',
        ];
    }
}
