<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\AdSpendModel;
use App\Models\LeadLogModel;
use App\Models\LeadModel;
use App\Models\MarketingContentModel;
use App\Models\SalesTargetModel;
use App\Models\UnitModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

abstract class BaseApiController extends BaseController
{
    protected const STAGES = [
        'Baru',
        'Dihubungi',
        'Terkualifikasi',
        'Janji kunjungan',
        'Sudah berkunjung',
        'Negosiasi',
        'Booking',
        'Terjual',
        'Serah terima',
        'Tidak lanjut',
        'Batal booking',
    ];

    protected const TEAM = [
        'Nadia Putri',
        'Arif Rahman',
        'Dina Safitri',
        'Rizky Pratama',
    ];

    protected const CHANNELS = [
        'Meta Ads',
        'TikTok Ads',
        'Website',
        'Event',
        'Referensi',
    ];

    protected function jsonOk(array $payload = [], int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(array_merge($payload, [
            'ok'        => true,
            'csrf_hash' => csrf_hash(),
        ]));
    }

    protected function jsonError(string $message, int $status = 422): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON([
            'ok'        => false,
            'message'   => $message,
            'csrf_hash' => csrf_hash(),
        ]);
    }

    protected function input(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json)) {
            return $json;
        }

        return $this->request->getPost() ?: [];
    }

    protected function toDayNum(?string $date): ?int
    {
        if (! $date) {
            return null;
        }
        $ts = strtotime($date . ' 00:00:00 UTC');

        return $ts === false ? null : (int) floor($ts / 86400);
    }

    protected function fromDayInput($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return gmdate('Y-m-d', ((int) $value) * 86400);
        }
        $str = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
            return $str;
        }
        $ts = strtotime($str);

        return $ts === false ? null : date('Y-m-d', $ts);
    }

    protected function formatLead(array $row, array $logs): array
    {
        return [
            'id'       => (int) $row['id'],
            'name'     => $row['name'],
            'phone'    => $row['phone'],
            'src'      => (int) $row['source'],
            'pic'      => (int) $row['pic_index'],
            's'        => (int) $row['stage'],
            'c'        => $this->toDayNum($row['created_date']),
            'visit'    => $this->toDayNum($row['visit_date']),
            'b'        => $this->toDayNum($row['booking_date']),
            'sold'     => $this->toDayNum($row['sold_date']),
            'handover' => $this->toDayNum($row['handover_date']),
            'cancel'   => $this->toDayNum($row['cancel_date']),
            'unit'     => $row['unit_code'] ?? '',
            'mode'     => (int) $row['payment_mode'],
            'price'    => (int) $row['price'],
            'paid'     => (int) $row['paid'],
            'bank'     => $row['bank'] ?? '',
            'loan'     => $row['loan_status'] ?? '',
            'due'      => $this->toDayNum($row['due_date']),
            'next'     => $this->toDayNum($row['next_date']),
            'action'   => $row['next_action'] ?? '',
            'time'     => $row['next_time'] ?? '',
            'budget'   => (int) $row['budget'],
            'logs'     => array_map(fn (array $l): array => [
                'd' => $this->toDayNum($l['log_date']),
                't' => $l['note'],
            ], $logs),
        ];
    }

    protected function currentRole(): string
    {
        $uid = (int) session()->get('user_id');
        if ($uid > 0) {
            $row = (new UserModel())->select('name, role, is_active')->find($uid);
            if ($row && (int) $row['is_active'] === 1 && in_array($row['role'], ['Superadmin', 'Admin', 'Sales'], true)) {
                session()->set([
                    'user_name' => $row['name'],
                    'user_role' => $row['role'],
                ]);

                return $row['role'];
            }
        }

        return (string) (session()->get('user_role') ?? 'Admin');
    }

    protected function isSuperadmin(): bool
    {
        return $this->currentRole() === 'Superadmin';
    }

    protected function isSales(): bool
    {
        return $this->currentRole() === 'Sales';
    }

    protected function forbidSales(string $message = 'Akses ditolak. Fitur ini hanya untuk Admin atau Superadmin.'): ?ResponseInterface
    {
        if ($this->isSales()) {
            return $this->jsonError($message, 403);
        }

        return null;
    }

    protected function getSalesPicIndex(): ?int
    {
        $name = strtolower(trim((string) session()->get('user_name')));
        if ($name === '') {
            return null;
        }

        foreach ($this->getSalesRows() as $row) {
            if (strtolower(trim((string) ($row['pic_name'] ?? ''))) === $name) {
                return (int) $row['pic_index'];
            }
        }

        return null;
    }

    protected function forbidNonSuperadmin(): ?ResponseInterface
    {
        if (! $this->isSuperadmin()) {
            return $this->jsonError('Akses ditolak. Hanya Superadmin yang dapat mengelola akun, role, atau kata sandi pengguna.', 403);
        }

        return null;
    }

    protected function getSalesRows(): array
    {
        return (new SalesTargetModel())
            ->where('pic_name !=', 'Cadangan Tim')
            ->orderBy('pic_index', 'ASC')
            ->findAll();
    }

    protected function getSalesNames(): array
    {
        $rows  = $this->getSalesRows();
        $names = array_values(array_filter(array_map(
            static fn (array $r): string => trim((string) ($r['pic_name'] ?? '')),
            $rows
        )));

        return $names !== [] ? $names : self::TEAM;
    }

    protected function getTargetValues(): array
    {
        $rows = $this->getSalesRows();

        return $rows !== []
            ? array_map(static fn (array $r): int => (int) $r['target_units'], $rows)
            : [4, 4, 4, 4];
    }

    protected function getPicName(int $picIndex): string
    {
        foreach ($this->getSalesRows() as $row) {
            if ((int) $row['pic_index'] === $picIndex) {
                return trim((string) $row['pic_name']) ?: 'Sales';
            }
        }

        return self::TEAM[$picIndex] ?? 'Sales';
    }

    protected function computeSyncedUnits(?array $allLeads = null): array
    {
        $units = (new UnitModel())->orderBy('code', 'ASC')->findAll();
        if ($allLeads === null) {
            $allLeads = (new LeadModel())
                ->select('unit_code, stage')
                ->whereIn('stage', [6, 7, 8])
                ->findAll();
        }

        $dealStatusByUnit = [];
        foreach ($allLeads as $lead) {
            $code  = trim((string) ($lead['unit_code'] ?? ''));
            $stage = (int) ($lead['stage'] ?? 0);
            if ($code !== '' && in_array($stage, [6, 7, 8], true)) {
                $dealStatusByUnit[$code] = match ($stage) {
                    6 => 'Booking',
                    7 => 'Terjual',
                    8 => 'Serah terima',
                };
            }
        }

        foreach ($units as &$u) {
            $code = (string) ($u['code'] ?? '');
            if (isset($dealStatusByUnit[$code])) {
                $u['status'] = $dealStatusByUnit[$code];
            }
        }
        unset($u);

        return $units;
    }

    protected function syncSalesTargetForUser(string $name, ?string $oldName = null): void
    {
        $name = trim($name);
        if ($name === '') {
            return;
        }

        $model = new SalesTargetModel();
        $rows  = $this->getSalesRows();

        $matchNew = null;
        $matchOld = null;
        foreach ($rows as $row) {
            $rowName = trim((string) ($row['pic_name'] ?? ''));
            if (strtolower($rowName) === strtolower($name)) {
                $matchNew = $row;
            }
            if ($oldName !== null && strtolower($rowName) === strtolower(trim($oldName))) {
                $matchOld = $row;
            }
        }

        if ($matchOld !== null && $matchNew === null && strtolower(trim((string) $oldName)) !== strtolower($name)) {
            $model->update($matchOld['id'], ['pic_name' => $name]);

            return;
        }

        if ($matchNew === null) {
            $maxRow  = $model->selectMax('pic_index')->first();
            $nextIdx = $maxRow && $maxRow['pic_index'] !== null ? ((int) $maxRow['pic_index'] + 1) : 0;

            $model->insert([
                'pic_index'    => $nextIdx,
                'pic_name'     => $name,
                'target_units' => 4,
                'period_month' => date('Y-m'),
            ]);
        }
    }

    protected function buildSnapshot(): array
    {
        $leadModel    = new LeadModel();
        $logModel     = new LeadLogModel();
        $spendModel   = new AdSpendModel();
        $contentModel = new MarketingContentModel();
        $targetModel  = new SalesTargetModel();
        $unitModel    = new UnitModel();
        $userModel    = new UserModel();

        $isSales  = $this->isSales();
        $picIndex = $isSales ? $this->getSalesPicIndex() : null;

        $allLeads = $leadModel->orderBy('id', 'ASC')->findAll();
        $leads    = $allLeads;
        if ($isSales) {
            $leads = $picIndex === null
                ? []
                : array_values(array_filter(
                    $allLeads,
                    static fn (array $row): bool => (int) $row['pic_index'] === $picIndex
                ));
        }
        $logs = $logModel->orderBy('id', 'ASC')->findAll();

        $logsByLead = [];
        foreach ($logs as $log) {
            $logsByLead[(int) $log['lead_id']][] = $log;
        }

        $formattedLeads = array_map(
            fn (array $row): array => $this->formatLead($row, $logsByLead[(int) $row['id']] ?? []),
            $leads
        );

        $rawSpends = $isSales ? [] : $spendModel->orderBy('spend_date', 'DESC')->findAll();
        $spends    = array_map(
            fn (array $s): array => [
                $this->toDayNum($s['spend_date']),
                (int) $s['meta_cost'],
                (int) $s['tiktok_cost'],
            ],
            $rawSpends
        );
        $adSpends = array_map(
            fn (array $s): array => [
                'id'          => (int) $s['id'],
                'spend_date'  => $s['spend_date'],
                'day_num'     => $this->toDayNum($s['spend_date']),
                'meta_cost'   => (int) $s['meta_cost'],
                'tiktok_cost' => (int) $s['tiktok_cost'],
            ],
            $rawSpends
        );

        $contents = $isSales
            ? []
            : array_map(
                static fn (array $c): array => [
                    'id'     => (int) $c['id'],
                    'code'   => $c['code'],
                    't'      => $c['title'],
                    'format' => $c['format'],
                    'ok'     => (bool) $c['is_approved'],
                    'live'   => (bool) $c['is_live'],
                ],
                $contentModel->orderBy('id', 'ASC')->findAll()
            );

        $salesRows = $this->getSalesRows();
        $sales     = $this->getSalesNames();
        $target    = $this->getTargetValues();

        $units = $this->computeSyncedUnits($allLeads);
        $users = $isSales
            ? []
            : $userModel
                ->select('id, name, email, role, is_active, created_at')
                ->orderBy('id', 'ASC')
                ->findAll();

        return [
            'leads'         => $formattedLeads,
            'spend'         => $spends,
            'adSpends'      => $adSpends,
            'content'       => $contents,
            'target'        => $target,
            'sales'         => $sales,
            'salesList'     => $salesRows,
            'users'         => $users,
            'units'         => array_map(static fn (array $u): string => $u['code'], $units),
            'unitList'      => $units,
            'isSuperadmin'  => $this->isSuperadmin(),
            'isSales'       => $isSales,
            'salesPicIndex' => $picIndex,
            'userRole'      => $this->currentRole(),
        ];
    }
}
