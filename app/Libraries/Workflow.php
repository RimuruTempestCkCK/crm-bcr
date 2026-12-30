<?php

namespace App\Libraries;

/**
 * Single source of truth for roles and the 5-stage approval chain:
 * Sales (0) -> SM (1) -> GM (2) -> DM (3) -> COO (4) -> Direksi (5).
 * Admin does NOT perform approval.
 */
class Workflow
{
    public const ROLE_SALES   = 'Sales';
    public const ROLE_ADMIN   = 'Admin';
    public const ROLE_SM      = 'SM';
    public const ROLE_GM      = 'GM';
    public const ROLE_DM      = 'DM';
    public const ROLE_COO     = 'COO';
    public const ROLE_DIREKSI = 'Direksi';
    public const ROLE_FINANCE = 'Finance';

    public const ALL_ROLES = [
        self::ROLE_SALES,
        self::ROLE_ADMIN,
        self::ROLE_SM,
        self::ROLE_GM,
        self::ROLE_DM,
        self::ROLE_COO,
        self::ROLE_DIREKSI,
        self::ROLE_FINANCE,
    ];

    public const ROLE_LABELS = [
        self::ROLE_SALES   => 'Sales',
        self::ROLE_ADMIN   => 'Admin',
        self::ROLE_SM      => 'Sales Manager (SM)',
        self::ROLE_GM      => 'General Manager (GM)',
        self::ROLE_DM      => 'Direktur Marketing (DM)',
        self::ROLE_COO     => 'Chief Operating Officer (COO)',
        self::ROLE_DIREKSI => 'Direksi',
        self::ROLE_FINANCE => 'Finance',
    ];

    public const ROLE_SHORT_LABELS = [
        self::ROLE_SALES   => 'Sales',
        self::ROLE_ADMIN   => 'Admin',
        self::ROLE_SM      => 'SM',
        self::ROLE_GM      => 'GM',
        self::ROLE_DM      => 'DM',
        self::ROLE_COO     => 'COO',
        self::ROLE_DIREKSI => 'Direksi',
        self::ROLE_FINANCE => 'Finance',
    ];

    /**
     * Approval stages in strict sequential order.
     */
    public const STAGES = [
        1 => ['role' => self::ROLE_SM,      'short' => 'SM',      'label' => 'Sales Manager (SM)'],
        2 => ['role' => self::ROLE_GM,      'short' => 'GM',      'label' => 'General Manager (GM)'],
        3 => ['role' => self::ROLE_DM,      'short' => 'DM',      'label' => 'Direktur Marketing (DM)'],
        4 => ['role' => self::ROLE_COO,     'short' => 'COO',     'label' => 'Chief Operating Officer (COO)'],
        5 => ['role' => self::ROLE_DIREKSI, 'short' => 'Direksi', 'label' => 'Direksi'],
    ];

    public const FINAL_STAGE = 5;

    /**
     * Auto-expiry timeout for each pending approval stage (3 days = 72 hours).
     */
    public const APPROVAL_TIMEOUT_HOURS = 72;

    public static function normalizeRole(?string $role): string
    {
        return match (strtolower(trim((string) $role))) {
            'sales'                                     => self::ROLE_SALES,
            'admin', 'superadmin'                       => self::ROLE_ADMIN,
            'sm', 'sales manager', 'manager'            => self::ROLE_SM,
            'gm', 'general manager', 'approver'         => self::ROLE_GM,
            'dm', 'direktur marketing'                  => self::ROLE_DM,
            'coo', 'chief operating officer'            => self::ROLE_COO,
            'direksi', 'director', 'dirut', 'direktur'  => self::ROLE_DIREKSI,
            'finance', 'keuangan'                       => self::ROLE_FINANCE,
            default                                     => '',
        };
    }

    public static function roleLabel(?string $role): string
    {
        $canonical = self::normalizeRole($role);

        return self::ROLE_LABELS[$canonical] ?? (string) $role;
    }

    public static function roleShortLabel(?string $role): string
    {
        $canonical = self::normalizeRole($role);

        return self::ROLE_SHORT_LABELS[$canonical] ?? (string) $role;
    }

    public static function stageForRole(?string $role): ?int
    {
        $canonical = self::normalizeRole($role);
        foreach (self::STAGES as $num => $meta) {
            if ($meta['role'] === $canonical) {
                return $num;
            }
        }

        return null;
    }

    public static function stageLabel(int $stageNo): string
    {
        if ($stageNo === 0) {
            return 'Sales';
        }

        return self::STAGES[$stageNo]['label'] ?? 'Selesai';
    }

    public static function stageShort(int $stageNo): string
    {
        if ($stageNo === 0) {
            return 'Sales';
        }

        return self::STAGES[$stageNo]['short'] ?? 'Selesai';
    }
}
