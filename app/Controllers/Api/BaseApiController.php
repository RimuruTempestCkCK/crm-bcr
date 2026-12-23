<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\SchemaEnsurer;
use App\Models\BookingModel;
use App\Models\LeadModel;
use App\Models\SalesTargetModel;
use App\Models\SettingModel;
use App\Models\UnitModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

abstract class BaseApiController extends BaseController
{
    private ?array $resolvedUser = null;

    protected const STAGES = [
        'Baru', 'Dihubungi', 'Terkualifikasi', 'Janji kunjungan',
        'Sudah berkunjung', 'Negosiasi', 'Booking', 'Terjual',
        'Serah terima', 'Tidak lanjut', 'Batal booking',
    ];

    protected const TEAM = ['Nadia Putri', 'Arif Rahman', 'Dina Safitri', 'Rizky Pratama'];

    protected const CHANNELS = ['Ads', 'Data Kantor', 'Open Table', 'Event', 'Data Pribadi'];

    protected const APPROVER_LABELS = [1 => 'GM', 2 => 'CMO', 3 => 'Management'];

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
        $contentType = strtolower($this->request->getHeaderLine('Content-Type'));
        if (str_contains($contentType, 'application/json')) {
            $body = trim((string) $this->request->getBody());
            if ($body === '') {
                return [];
            }
            $json = json_decode($body, true);
            if (is_array($json)) {
                return $json;
            }

            return [];
        }

        return $this->request->getPost() ?: [];
    }

    protected function toDayNum(?string $date): ?int
    {
        if (! $date) {
            return null;
        }
        $ts = strtotime(substr($date, 0, 10) . ' 00:00:00 UTC');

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

    protected static function normalizeRole(?string $role): string
    {
        return match (strtolower(trim((string) $role))) {
            'superadmin' => 'Superadmin',
            'admin'      => 'Admin',
            'manager'    => 'Manager',
            'approver'   => 'Approver',
            'sales'      => 'Sales',
            default      => '',
        };
    }

    protected static function normalizeName(string $name): string
    {
        return strtolower((string) preg_replace('/\s+/', ' ', trim($name)));
    }

    protected function currentUser(): array
    {
        if ($this->resolvedUser !== null) {
            return $this->resolvedUser;
        }

        SchemaEnsurer::ensure();
        $uid = (int) session()->get('user_id');
        if ($uid > 0) {
            $row = (new UserModel())
                ->select('id, name, email, role, is_active, manager_id, approver_stage, team_label')
                ->find($uid);
            $role = self::normalizeRole($row['role'] ?? null);
            if ($row && (int) $row['is_active'] === 1 && $role !== '') {
                $row['role']           = $role;
                $row['id']             = (int) $row['id'];
                $row['manager_id']     = $row['manager_id'] !== null ? (int) $row['manager_id'] : null;
                $row['approver_stage'] = $row['approver_stage'] !== null ? (int) $row['approver_stage'] : null;
                session()->set([
                    'user_name'           => $row['name'],
                    'user_role'           => $role,
                    'user_manager_id'     => $row['manager_id'],
                    'user_approver_stage' => $row['approver_stage'],
                    'user_team_label'     => $row['team_label'] ?? null,
                ]);
                $this->resolvedUser = $row;

                return $row;
            }
        }

        $this->resolvedUser = [
            'id'             => $uid,
            'name'           => (string) (session()->get('user_name') ?? ''),
            'email'          => (string) (session()->get('user_email') ?? ''),
            'role'           => self::normalizeRole((string) session()->get('user_role')),
            'manager_id'     => session()->get('user_manager_id') !== null ? (int) session()->get('user_manager_id') : null,
            'approver_stage' => session()->get('user_approver_stage') !== null ? (int) session()->get('user_approver_stage') : null,
            'team_label'     => (string) (session()->get('user_team_label') ?? ''),
        ];

        return $this->resolvedUser;
    }

    protected function currentRole(): string
    {
        return (string) ($this->currentUser()['role'] ?? '');
    }

    protected function isSuperadmin(): bool
    {
        return $this->currentRole() === 'Superadmin';
    }

    protected function isAdmin(): bool
    {
        return $this->currentRole() === 'Admin';
    }

    protected function isManager(): bool
    {
        return $this->currentRole() === 'Manager';
    }

    protected function isApprover(): bool
    {
        return $this->currentRole() === 'Approver';
    }

    protected function approverStage(): int
    {
        return (int) ($this->currentUser()['approver_stage'] ?? 0);
    }

    protected function isSales(): bool
    {
        return $this->currentRole() === 'Sales';
    }

    protected function canEditSettings(): bool
    {
        return $this->isSuperadmin() || ($this->isApprover() && $this->approverStage() === 3);
    }

    protected function requireApiRoles(array $allowedRoles, string $message = 'Akses ditolak untuk peran Anda.'): ?ResponseInterface
    {
        if (! in_array($this->currentRole(), $allowedRoles, true)) {
            return $this->jsonError($message, 403);
        }

        return null;
    }

    protected function forbidSales(string $message = 'Akses ditolak. Fitur ini hanya untuk Admin atau Superadmin.'): ?ResponseInterface
    {
        return $this->requireApiRoles(['Superadmin', 'Admin'], $message);
    }

    protected function forbidNonSuperadmin(): ?ResponseInterface
    {
        return $this->requireApiRoles(['Superadmin'], 'Akses ditolak. Hanya Superadmin yang dapat mengelola akun, role, atau kata sandi pengguna.');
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
        $names = array_values(array_filter(array_map(
            static fn (array $r): string => trim((string) ($r['pic_name'] ?? '')),
            $this->getSalesRows()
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

    protected function getPicIndexForName(string $name): ?int
    {
        $norm = self::normalizeName($name);
        if ($norm === '') {
            return null;
        }
        foreach ($this->getSalesRows() as $row) {
            if (self::normalizeName((string) ($row['pic_name'] ?? '')) === $norm) {
                return (int) $row['pic_index'];
            }
        }

        return null;
    }

    protected function getSalesPicIndex(): ?int
    {
        return $this->getPicIndexForName((string) ($this->currentUser()['name'] ?? ''));
    }

    protected function getManagedSalesUsers(): array
    {
        if (! $this->isManager()) {
            return [];
        }
        $mgrId = (int) $this->currentUser()['id'];

        return (new UserModel())
            ->select('id, name, email, role, manager_id, is_active')
            ->where('role', 'Sales')
            ->where('manager_id', $mgrId)
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    protected function getManagedPicIndices(): array
    {
        $indices = [];
        foreach ($this->getManagedSalesUsers() as $su) {
            $p = $this->getPicIndexForName((string) ($su['name'] ?? ''));
            if ($p !== null) {
                $indices[] = $p;
            }
        }

        return array_values(array_unique($indices));
    }

    protected function getSettingsMap(): array
    {
        $map = SchemaEnsurer::DEFAULT_SETTINGS;
        $rows = (new SettingModel())->findAll();
        foreach ($rows as $r) {
            $map[$r['setting_key']] = (string) $r['setting_value'];
        }

        $terms   = json_decode($map['payment_terms_json'] ?? '[]', true);
        $sources = json_decode($map['data_sources_json'] ?? '[]', true);

        return [
            'ppn_rate_percent'           => (float) $map['ppn_rate_percent'],
            'price_includes_ppn'         => (int) $map['price_includes_ppn'] === 1,
            'closing_fee_rp'             => (int) $map['closing_fee_rp'],
            'won_bonus_percent'          => (float) $map['won_bonus_percent'],
            'default_booking_fee_rp'     => (int) $map['default_booking_fee_rp'],
            'default_unit_base_price_rp' => (int) $map['default_unit_base_price_rp'],
            'default_sales_target_units' => max(1, (int) $map['default_sales_target_units']),
            'followup_reminder_days'     => max(1, (int) $map['followup_reminder_days']),
            'lead_aging_days'            => max(1, (int) $map['lead_aging_days']),
            'approval_sla_hours'         => max(1, (int) $map['approval_sla_hours']),
            'conversion_formula_mode'    => (string) $map['conversion_formula_mode'],
            'payment_terms'              => is_array($terms) && $terms !== [] ? array_values($terms) : ['Hard Cash', 'Cash Bertahap 24x', 'Cash Bertahap 60x', 'KPR DP 20% 6x', 'KPR Promo 12.12'],
            'data_sources'               => is_array($sources) && $sources !== [] ? array_values($sources) : self::CHANNELS,
        ];
    }

    protected function calculateCommission(int $price, ?array $settings = null): array
    {
        $s          = $settings ?? $this->getSettingsMap();
        $ppnRate    = max(0.0, (float) $s['ppn_rate_percent']);
        $inclPpn    = ! empty($s['price_includes_ppn']);
        $exclPpn    = $inclPpn && $ppnRate > 0 ? (int) round($price / (1 + ($ppnRate / 100))) : $price;
        $closingFee = max(0, (int) $s['closing_fee_rp']);
        $wonBonus   = (int) round($exclPpn * (max(0.0, (float) $s['won_bonus_percent']) / 100));

        return [
            'excl_ppn'    => $exclPpn,
            'ppn_rate'    => $ppnRate,
            'closing_fee' => $closingFee,
            'won_bonus'   => $wonBonus,
            'total'       => $closingFee + $wonBonus,
        ];
    }

    protected function handleImageUpload(string $fieldName = 'attachment'): ?string
    {
        $file = $this->request->getFile($fieldName);
        if (! $file || ! $file->isValid() || $file->hasMoved()) {
            return null;
        }
        $ext = strtolower((string) $file->getExtension());
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || $file->getSize() > 4 * 1024 * 1024) {
            return null;
        }
        $dir = FCPATH . 'uploads' . DIRECTORY_SEPARATOR . 'crm';
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $newName = date('Ymd_His_') . bin2hex(random_bytes(5)) . '.' . $ext;
        $file->move($dir, $newName);

        return 'uploads/crm/' . $newName;
    }

    protected function computeSyncedUnits(?array $allLeads = null, ?array $allBookings = null): array
    {
        $units = (new UnitModel())->orderBy('code', 'ASC')->findAll();
        $allLeads ??= (new LeadModel())->select('unit_code, stage')->whereIn('stage', [6, 7, 8])->findAll();
        $allBookings ??= (new BookingModel())->select('unit_code, approval_status, deal_stage')->whereIn('approval_status', ['Pending', 'Won'])->findAll();

        $statusByCode = [];
        foreach ($allLeads as $lead) {
            $code = trim((string) ($lead['unit_code'] ?? ''));
            $st   = (int) ($lead['stage'] ?? 0);
            if ($code !== '' && in_array($st, [6, 7, 8], true)) {
                $statusByCode[$code] = match ($st) { 6 => 'Booking', 7 => 'Terjual', 8 => 'Serah terima' };
            }
        }
        foreach ($allBookings as $b) {
            $code = trim((string) ($b['unit_code'] ?? ''));
            if ($code === '') {
                continue;
            }
            if (($b['approval_status'] ?? '') === 'Pending') {
                $statusByCode[$code] = 'Pending Booking';
            } elseif (($b['approval_status'] ?? '') === 'Won') {
                $statusByCode[$code] = match ($b['deal_stage'] ?? 'Booked') {
                    'Sold'     => 'Terjual',
                    'Handover' => 'Serah terima',
                    default    => 'Booking',
                };
            }
        }

        foreach ($units as &$u) {
            $code = (string) ($u['code'] ?? '');
            if (isset($statusByCode[$code])) {
                $u['status'] = $statusByCode[$code];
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
        $model    = new SalesTargetModel();
        $rows     = $this->getSalesRows();
        $normNew  = self::normalizeName($name);
        $normOld  = $oldName !== null ? self::normalizeName($oldName) : null;
        $matchNew = null;
        $matchOld = null;
        foreach ($rows as $row) {
            $rowNorm = self::normalizeName((string) ($row['pic_name'] ?? ''));
            if ($rowNorm === $normNew) {
                $matchNew = $row;
            }
            if ($normOld !== null && $rowNorm === $normOld) {
                $matchOld = $row;
            }
        }
        if ($matchOld !== null && $matchNew === null && $normOld !== $normNew) {
            $model->update($matchOld['id'], ['pic_name' => $name]);

            return;
        }
        if ($matchNew === null) {
            $maxRow  = $model->selectMax('pic_index')->first();
            $nextIdx = $maxRow && $maxRow['pic_index'] !== null ? ((int) $maxRow['pic_index'] + 1) : 0;
            $defTgt  = (int) ($this->getSettingsMap()['default_sales_target_units'] ?? 4);
            $model->insert([
                'pic_index'    => $nextIdx,
                'pic_name'     => $name,
                'target_units' => $defTgt,
                'period_month' => date('Y-m'),
            ]);
        }
    }

    protected function formatLead(array $row, array $logs): array
    {
        return [
            'id'               => (int) $row['id'],
            'name'             => $row['name'],
            'phone'            => $row['phone'],
            'src'              => (int) $row['source'],
            'pic'              => (int) $row['pic_index'],
            'sales_user_id'    => isset($row['sales_user_id']) && $row['sales_user_id'] !== null ? (int) $row['sales_user_id'] : null,
            'is_locked'        => isset($row['is_locked']) ? (int) $row['is_locked'] === 1 : true,
            'locked_at'        => $row['locked_at'] ?? null,
            'last_activity_at' => $row['last_activity_at'] ?? $row['updated_at'] ?? ($row['created_date'] . ' 09:00:00'),
            'lead_temp'        => $row['lead_temp'] ?: 'Cold',
            'ktp_no'           => $row['ktp_no'] ?? '',
            'npwp_no'          => $row['npwp_no'] ?? '',
            'email'            => $row['email'] ?? '',
            's'                => (int) $row['stage'],
            'c'                => $this->toDayNum($row['created_date']),
            'visit'            => $this->toDayNum($row['visit_date']),
            'b'                => $this->toDayNum($row['booking_date']),
            'sold'             => $this->toDayNum($row['sold_date']),
            'handover'         => $this->toDayNum($row['handover_date']),
            'cancel'           => $this->toDayNum($row['cancel_date']),
            'unit'             => $row['unit_code'] ?? '',
            'mode'             => (int) $row['payment_mode'],
            'price'            => (int) $row['price'],
            'paid'             => (int) $row['paid'],
            'bank'             => $row['bank'] ?? '',
            'loan'             => $row['loan_status'] ?? '',
            'due'              => $this->toDayNum($row['due_date']),
            'next'             => $this->toDayNum($row['next_date']),
            'action'           => $row['next_action'] ?? '',
            'time'             => $row['next_time'] ?? '',
            'budget'           => (int) $row['budget'],
            'logs'             => array_map(fn (array $l): array => [
                'id'         => (int) $l['id'],
                'd'          => $this->toDayNum($l['log_date']),
                'at'         => $l['created_at'] ?? ($l['log_date'] . ' 09:00:00'),
                'type'       => $l['log_type'] ?? 'followup',
                'tempBefore' => $l['temp_before'] ?? null,
                'tempAfter'  => $l['temp_after'] ?? null,
                'actor'      => $l['actor_name'] ?? '',
                'attachment' => $l['attachment_url'] ?? '',
                't'          => $l['note'],
            ], $logs),
        ];
    }
}
