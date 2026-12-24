<?php

namespace App\Libraries;

use Config\Database;
use Throwable;

class SchemaEnsurer
{
    private static bool $checked = false;

    public static function ensure(bool $force = false): void
    {
        if (self::$checked && ! $force) {
            return;
        }

        $flagFile = WRITEPATH . 'cache/schema_approval_v3.flag';
        if (! $force && is_file($flagFile)) {
            self::$checked = true;

            return;
        }

        try {
            $db    = Database::connect();
            $forge = Database::forge();

            self::ensureUsers($db, $forge);
            self::ensureUnits($db, $forge);
            self::ensureSubmissions($db, $forge);
            self::ensureSubmissionApprovals($db, $forge);
            self::ensureSalesRekap($db, $forge);
            self::ensurePaymentTables($db, $forge);
            self::ensureActivityLogs($db, $forge);
            self::seedDefaults($db);

            $cacheDir = dirname($flagFile);
            if (! is_dir($cacheDir)) {
                @mkdir($cacheDir, 0775, true);
            }
            @file_put_contents($flagFile, date('c'));
            self::$checked = true;
        } catch (Throwable $e) {
            log_message('warning', 'SchemaEnsurer skipped: {msg}', ['msg' => $e->getMessage()]);
        }
    }

    private static function ensureUsers($db, $forge): void
    {
        if (! $db->tableExists('users')) {
            $forge->addField([
                'id'                 => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
                'name'               => ['type' => 'VARCHAR', 'constraint' => 120],
                'username'           => ['type' => 'VARCHAR', 'constraint' => 60],
                'email'              => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true, 'default' => null],
                'role'               => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Sales'],
                'password_hash'      => ['type' => 'VARCHAR', 'constraint' => 255],
                'password_encrypted' => ['type' => 'TEXT', 'null' => true, 'default' => null],
                'is_active'          => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
                'created_at'         => ['type' => 'DATETIME', 'null' => true],
                'updated_at'         => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('username');
            $forge->createTable('users', true);

            return;
        }

        // Upgrade existing users table non-destructively
        $add = [];
        if (! $db->fieldExists('username', 'users')) {
            $add['username'] = ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true, 'default' => null, 'after' => 'name'];
        }
        if (! $db->fieldExists('password_encrypted', 'users')) {
            $add['password_encrypted'] = ['type' => 'TEXT', 'null' => true, 'default' => null, 'after' => 'password_hash'];
        }
        if ($add !== []) {
            $forge->addColumn('users', $add);
        }

        // Allow email to be nullable for username-only users
        if ($db->fieldExists('email', 'users')) {
            try {
                $db->query('ALTER TABLE `users` MODIFY `email` VARCHAR(191) NULL DEFAULT NULL');
            } catch (Throwable) {
            }
        }

        // Backfill usernames & normalize legacy roles
        $rows = $db->table('users')->get()->getResultArray();
        $used = [];
        foreach ($rows as $row) {
            if (! empty($row['username'])) {
                $used[strtolower((string) $row['username'])] = true;
            }
        }

        foreach ($rows as $row) {
            $updates = [];

            if (empty($row['username'])) {
                $base = '';
                if (! empty($row['email']) && str_contains((string) $row['email'], '@')) {
                    $base = strtolower(explode('@', (string) $row['email'])[0]);
                }
                if ($base === '') {
                    $base = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '', (string) $row['name']));
                }
                $base = preg_replace('/[^a-z0-9._-]/', '', $base) ?: ('user' . $row['id']);
                $cand = $base;
                $i    = 2;
                while (isset($used[$cand])) {
                    $cand = $base . $i++;
                }
                $used[$cand]         = true;
                $updates['username'] = $cand;
            }

            $oldRole = strtolower(trim((string) ($row['role'] ?? '')));
            $newRole = match ($oldRole) {
                'superadmin', 'admin' => Workflow::ROLE_ADMIN,
                'manager', 'sm'       => Workflow::ROLE_SM,
                'approver'            => match ((int) ($row['approver_stage'] ?? 0)) {
                    1       => Workflow::ROLE_GM,
                    2       => Workflow::ROLE_SM,
                    3       => Workflow::ROLE_DM,
                    default => Workflow::ROLE_GM,
                },
                'gm'                  => Workflow::ROLE_GM,
                'dm'                  => Workflow::ROLE_DM,
                'sales'               => Workflow::ROLE_SALES,
                default               => Workflow::ROLE_SALES,
            };
            if ($row['role'] !== $newRole) {
                $updates['role'] = $newRole;
            }

            if ($updates !== []) {
                $db->table('users')->where('id', $row['id'])->update($updates);
            }
        }

        // Ensure unique index on username exists
        try {
            $db->query('ALTER TABLE `users` ADD UNIQUE INDEX `users_username_unique` (`username`)');
        } catch (Throwable) {
        }
    }

    private static function ensureUnits($db, $forge): void
    {
        if (! $db->tableExists('units')) {
            $forge->addField([
                'id'            => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
                'code'          => ['type' => 'VARCHAR', 'constraint' => 24],
                'project_name'  => ['type' => 'VARCHAR', 'constraint' => 100, 'default' => 'Bumi Citra Regency'],
                'cluster_name'  => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'Asoka'],
                'block'         => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'A'],
                'unit_type'     => ['type' => 'VARCHAR', 'constraint' => 50, 'default' => '45/90'],
                'land_area'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 90],
                'building_area' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 45],
                'base_price'    => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 850000000],
                'status'        => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Tersedia'],
                'notes'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at'    => ['type' => 'DATETIME', 'null' => true],
                'updated_at'    => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('code');
            $forge->createTable('units', true);

            return;
        }

        $add = [];
        if (! $db->fieldExists('project_name', 'units')) {
            $add['project_name'] = ['type' => 'VARCHAR', 'constraint' => 100, 'default' => 'Bumi Citra Regency'];
        }
        if (! $db->fieldExists('cluster_name', 'units')) {
            $add['cluster_name'] = ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'Asoka'];
        }
        if (! $db->fieldExists('land_area', 'units')) {
            $add['land_area'] = ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 90];
        }
        if (! $db->fieldExists('building_area', 'units')) {
            $add['building_area'] = ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 45];
        }
        if ($add !== []) {
            $forge->addColumn('units', $add);
        }
    }

    private static function ensureSubmissions($db, $forge): void
    {
        if ($db->tableExists('submissions')) {
            $add = [];
            if (! $db->fieldExists('periode_label', 'submissions')) {
                $add['periode_label'] = ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true, 'after' => 'payment_method'];
            }
            if (! $db->fieldExists('due_date_note', 'submissions')) {
                $add['due_date_note'] = ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true, 'after' => 'periode_label'];
            }
            if ($add !== []) {
                $forge->addColumn('submissions', $add);
            }

            return;
        }

        $forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'submission_code' => ['type' => 'VARCHAR', 'constraint' => 28],
            'unit_id'         => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'unit_code'       => ['type' => 'VARCHAR', 'constraint' => 24],
            'sales_user_id'   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'sales_name'      => ['type' => 'VARCHAR', 'constraint' => 120],
            'buyer_name'      => ['type' => 'VARCHAR', 'constraint' => 120],
            'buyer_phone'     => ['type' => 'VARCHAR', 'constraint' => 30],
            'payment_method'  => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => 'KPR'],
            'periode_label'   => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'due_date_note'   => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'price'           => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'booking_fee'     => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'sales_note'      => ['type' => 'TEXT', 'null' => true],
            'current_stage'   => ['type' => 'TINYINT', 'constraint' => 2, 'unsigned' => true, 'default' => 1],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Pending'],
            'submitted_at'    => ['type' => 'DATETIME', 'null' => true],
            'decided_at'      => ['type' => 'DATETIME', 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addUniqueKey('submission_code');
        $forge->addKey('unit_id');
        $forge->addKey('sales_user_id');
        $forge->addKey('status');
        $forge->addKey('current_stage');
        $forge->createTable('submissions', true);
    }

    private static function ensureSubmissionApprovals($db, $forge): void
    {
        if ($db->tableExists('submission_approvals')) {
            return;
        }

        $forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'submission_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'stage_no'      => ['type' => 'TINYINT', 'constraint' => 2, 'unsigned' => true],
            'stage_label'   => ['type' => 'VARCHAR', 'constraint' => 60],
            'decision'      => ['type' => 'VARCHAR', 'constraint' => 20],
            'actor_user_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'actor_name'    => ['type' => 'VARCHAR', 'constraint' => 120],
            'actor_role'    => ['type' => 'VARCHAR', 'constraint' => 30],
            'note'          => ['type' => 'TEXT', 'null' => true],
            'decided_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addKey('submission_id');
        $forge->createTable('submission_approvals', true);
    }

    private static function ensureSalesRekap($db, $forge): void
    {
        if ($db->tableExists('sales_rekap')) {
            return;
        }

        $forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'unit_code'      => ['type' => 'VARCHAR', 'constraint' => 30],
            'buyer_name'     => ['type' => 'VARCHAR', 'constraint' => 120],
            'price'          => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'sales_name'     => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => ''],
            'payment_method' => ['type' => 'VARCHAR', 'constraint' => 160, 'default' => ''],
            'periode'        => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => ''],
            'due_date_note'  => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'cash_in_json'   => ['type' => 'LONGTEXT', 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->createTable('sales_rekap', true);
    }

    private static function ensurePaymentTables($db, $forge): void
    {
        if (! $db->tableExists('payment_schemes')) {
            $forge->addField([
                'id'           => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
                'name'         => ['type' => 'VARCHAR', 'constraint' => 160],
                'scheme_type'  => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'installment'],
                'tenor_months' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
                'is_active'    => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addKey('id', true);
            $forge->createTable('payment_schemes', true);
        }

        if (! $db->tableExists('sale_contracts')) {
            $forge->addField([
                'id'                => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
                'legacy_rekap_id'   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
                'submission_id'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
                'unit_code'         => ['type' => 'VARCHAR', 'constraint' => 30],
                'buyer_name'        => ['type' => 'VARCHAR', 'constraint' => 120],
                'price'             => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
                'sales_name'        => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => ''],
                'payment_scheme_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
                'payment_label'     => ['type' => 'VARCHAR', 'constraint' => 160, 'default' => ''],
                'periode'           => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => ''],
                'due_date_note'     => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'created_at'        => ['type' => 'DATETIME', 'null' => true],
                'updated_at'        => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addKey('id', true);
            $forge->addKey('legacy_rekap_id');
            $forge->addKey('submission_id');
            $forge->createTable('sale_contracts', true);
        }

        if (! $db->tableExists('payment_schedules')) {
            $forge->addField([
                'id'          => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
                'contract_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
                'period_ym'   => ['type' => 'CHAR', 'constraint' => 7],
                'amount_due'  => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
                'amount_paid' => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
                'status'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Belum Bayar'],
                'note'        => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
                'updated_by'  => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
                'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addKey('id', true);
            $forge->addKey(['contract_id', 'period_ym']);
            $forge->createTable('payment_schedules', true);
        }
    }

    private static function ensureActivityLogs($db, $forge): void
    {
        if ($db->tableExists('activity_logs')) {
            return;
        }

        $forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'log_date'       => ['type' => 'DATE'],
            'level'          => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'INFO'],
            'category'       => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'SYSTEM'],
            'action'         => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => ''],
            'actor_username' => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'system'],
            'actor_role'     => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'System'],
            'description'    => ['type' => 'TEXT'],
            'ip_address'     => ['type' => 'VARCHAR', 'constraint' => 45, 'default' => ''],
            'created_at'     => ['type' => 'DATETIME'],
        ]);
        $forge->addKey('id', true);
        $forge->addKey('log_date');
        $forge->addKey('level');
        $forge->addKey('category');
        $forge->createTable('activity_logs', true);
    }

    private static function seedDefaults($db): void
    {
        $now = date('Y-m-d H:i:s');

        $defaultUsers = [
            ['name' => 'Administrator BCR', 'username' => 'admin', 'role' => Workflow::ROLE_ADMIN, 'password' => 'admin123'],
            ['name' => 'Sales Manager',     'username' => 'sm',    'role' => Workflow::ROLE_SM,    'password' => 'sm1234'],
            ['name' => 'General Manager',   'username' => 'gm',    'role' => Workflow::ROLE_GM,    'password' => 'gm1234'],
            ['name' => 'Direktur Marketing','username' => 'dm',    'role' => Workflow::ROLE_DM,    'password' => 'dm1234'],
            ['name' => 'Nadia Putri',       'username' => 'nadia', 'role' => Workflow::ROLE_SALES, 'password' => 'sales123'],
            ['name' => 'Arif Rahman',       'username' => 'arif',  'role' => Workflow::ROLE_SALES, 'password' => 'sales123'],
        ];

        // Only insert each default role/username if the table is completely empty
        if ($db->table('users')->countAllResults() === 0) {
            foreach ($defaultUsers as $u) {
                $db->table('users')->insert([
                    'name'               => $u['name'],
                    'username'           => $u['username'],
                    'email'              => null,
                    'role'               => $u['role'],
                    'password_hash'      => password_hash($u['password'], PASSWORD_DEFAULT),
                    'password_encrypted' => PasswordVault::encrypt($u['password']),
                    'is_active'          => 1,
                    'created_at'         => $now,
                    'updated_at'         => $now,
                ]);
            }
        }

        if ($db->table('units')->countAllResults() === 0) {
            $rows = \App\Database\Seeds\UnitSeeder::masterplanRows($now);
            $db->table('units')->insertBatch($rows);
        }

        if ($db->tableExists('sales_rekap') && $db->table('sales_rekap')->countAllResults() === 0) {
            $rekapRows = \App\Database\Seeds\RekapPenjualanSeeder::loadRows($now);
            if ($rekapRows !== []) {
                $db->table('sales_rekap')->insertBatch($rekapRows);
            }
        }
    }
}
