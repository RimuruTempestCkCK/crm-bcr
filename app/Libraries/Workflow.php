<?php

namespace App\Libraries;

/**
 * Single source of truth for roles and the 4-stage approval chain:
 * Sales (0) -> Admin (1) -> SM (2) -> GM (3) -> DM (4).
 */
class Workflow
{
    public const ROLE_SALES = 'Sales';
    public const ROLE_ADMIN = 'Admin';
    public const ROLE_SM    = 'SM';
    public const ROLE_GM    = 'GM';
    public const ROLE_DM    = 'DM';

    public const ALL_ROLES = [
        self::ROLE_SALES,
        self::ROLE_ADMIN,
        self::ROLE_SM,
        self::ROLE_GM,
        self::ROLE_DM,
    ];

    public const ROLE_LABELS = [
        self::ROLE_SALES => 'Sales',
        self::ROLE_ADMIN => 'Admin',
        self::ROLE_SM    => 'Sales Manager (SM)',
        self::ROLE_GM    => 'General Manager (GM)',
        self::ROLE_DM    => 'Direktur Marketing (DM)',
    ];

    public const ROLE_SHORT_LABELS = [
        self::ROLE_SALES => 'Sales',
        self::ROLE_ADMIN => 'Admin',
        self::ROLE_SM    => 'SM',
        self::ROLE_GM    => 'GM',
        self::ROLE_DM    => 'DM',
    ];

    /**
     * Approval stages in strict sequential order.
     */
    public const STAGES = [
        1 => ['role' => self::ROLE_ADMIN, 'short' => 'Admin', 'label' => 'Admin'],
        2 => ['role' => self::ROLE_SM,    'short' => 'SM',    'label' => 'Sales Manager (SM)'],
        3 => ['role' => self::ROLE_GM,    'short' => 'GM',    'label' => 'General Manager (GM)'],
        4 => ['role' => self::ROLE_DM,    'short' => 'DM',    'label' => 'Direktur Marketing (DM)'],
    ];

    public const FINAL_STAGE = 4;

    public static function normalizeRole(?string $role): string
    {
        return match (strtolower(trim((string) $role))) {
            'sales'                                 => self::ROLE_SALES,
            'admin', 'superadmin'                   => self::ROLE_ADMIN,
            'sm', 'sales manager', 'manager'        => self::ROLE_SM,
            'gm', 'general manager', 'approver'     => self::ROLE_GM,
            'dm', 'direktur marketing', 'direksi'   => self::ROLE_DM,
            default                                 => '',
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
