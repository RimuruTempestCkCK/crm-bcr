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

        $flagFile = WRITEPATH . 'cache/schema_approval_v11.flag';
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
            self::ensureAppSettings($db, $forge);
            self::ensureCommissionRules($db, $forge);
            self::seedDefaults($db);
            self::ensurePricelistAndRoles($db);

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

            $alreadyCanonical = Workflow::normalizeRole($row['role'] ?? null);
            if ($alreadyCanonical === '') {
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
                    'coo'                 => Workflow::ROLE_COO,
                    'direksi'             => Workflow::ROLE_DIREKSI,
                    'finance'             => Workflow::ROLE_FINANCE,
                    'sales'               => Workflow::ROLE_SALES,
                    default               => Workflow::ROLE_SALES,
                };
                if ($row['role'] !== $newRole) {
                    $updates['role'] = $newRole;
                }
            }

            if ($updates !== []) {
                $db->table('users')->where('id', $row['id'])->update($updates);
            }
        }

        // Ensure unique index on username exists
        self::ensureUniqueIndex($db, 'users', 'users_username_unique', '`username`');
    }

    private static function ensureUniqueIndex($db, string $table, string $indexName, string $columnsSql): void
    {
        try {
            $exists = $db->query("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$indexName])->getRowArray();
            if (! $exists) {
                $db->query("ALTER TABLE `{$table}` ADD UNIQUE INDEX `{$indexName}` ({$columnsSql})");
            }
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
                'category'      => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true, 'default' => null],
                'prices_json'   => ['type' => 'LONGTEXT', 'null' => true, 'default' => null],
                'is_open'       => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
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
        if (! $db->fieldExists('category', 'units')) {
            $add['category'] = ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('prices_json', 'units')) {
            $add['prices_json'] = ['type' => 'LONGTEXT', 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('is_open', 'units')) {
            $add['is_open'] = ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1];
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
            if (! $db->fieldExists('booking_fee', 'submissions')) {
                $add['booking_fee'] = ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0, 'after' => 'price'];
            }
            if (! $db->fieldExists('commission_paid', 'submissions')) {
                $add['commission_paid'] = ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0];
            }
            if (! $db->fieldExists('commission_paid_at', 'submissions')) {
                $add['commission_paid_at'] = ['type' => 'DATETIME', 'null' => true];
            }
            if (! $db->fieldExists('commission_paid_by', 'submissions')) {
                $add['commission_paid_by'] = ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true];
            }
            if (! $db->fieldExists('commission_paid_note', 'submissions')) {
                $add['commission_paid_note'] = ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true];
            }
            if (! $db->fieldExists('commission_rate_pct', 'submissions')) {
                $add['commission_rate_pct'] = ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true, 'default' => null];
            }
            if (! $db->fieldExists('commission_amount', 'submissions')) {
                $add['commission_amount'] = ['type' => 'BIGINT', 'unsigned' => true, 'null' => true, 'default' => null];
            }
            if (! $db->fieldExists('commission_detail_json', 'submissions')) {
                $add['commission_detail_json'] = ['type' => 'LONGTEXT', 'null' => true, 'default' => null];
            }
            if (! $db->fieldExists('stage_entered_at', 'submissions')) {
                $add['stage_entered_at'] = ['type' => 'DATETIME', 'null' => true, 'default' => null];
            }
            if (! $db->fieldExists('expired_at', 'submissions')) {
                $add['expired_at'] = ['type' => 'DATETIME', 'null' => true, 'default' => null];
            }
            if ($add !== []) {
                $forge->addColumn('submissions', $add);
            }

            // Backfill stage_entered_at for existing Pending rows once
            if ($db->fieldExists('stage_entered_at', 'submissions')) {
                $db->query("UPDATE `submissions` SET `stage_entered_at` = COALESCE(`submitted_at`, `created_at`, NOW()) WHERE `status` = 'Pending' AND `stage_entered_at` IS NULL");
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
            'stage_entered_at' => ['type' => 'DATETIME', 'null' => true],
            'expired_at'      => ['type' => 'DATETIME', 'null' => true],
            'decided_at'      => ['type' => 'DATETIME', 'null' => true],
            'commission_paid' => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'commission_paid_at' => ['type' => 'DATETIME', 'null' => true],
            'commission_paid_by' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'commission_paid_note' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'commission_rate_pct'  => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true, 'default' => null],
            'commission_amount'    => ['type' => 'BIGINT', 'unsigned' => true, 'null' => true, 'default' => null],
            'commission_detail_json' => ['type' => 'LONGTEXT', 'null' => true, 'default' => null],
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
                'dp_pct'       => ['type' => 'DECIMAL', 'constraint' => '5,2', 'unsigned' => true, 'default' => 0],
                'tenor_months' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
                'booking_fee'  => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 10000000],
                'quota_units'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true, 'default' => null],
                'notes'        => ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true, 'default' => null],
                'sort_order'   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
                'is_active'    => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
                'updated_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addKey('id', true);
            $forge->addUniqueKey('name', 'uq_payment_schemes_name');
            $forge->createTable('payment_schemes', true);
        } else {
            $addPs = [];
            if (! $db->fieldExists('dp_pct', 'payment_schemes')) {
                $addPs['dp_pct'] = ['type' => 'DECIMAL', 'constraint' => '5,2', 'unsigned' => true, 'default' => 0];
            }
            if (! $db->fieldExists('booking_fee', 'payment_schemes')) {
                $addPs['booking_fee'] = ['type' => 'BIGINT', 'unsigned' => true, 'default' => 10000000];
            }
            if (! $db->fieldExists('quota_units', 'payment_schemes')) {
                $addPs['quota_units'] = ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true, 'default' => null];
            }
            if (! $db->fieldExists('notes', 'payment_schemes')) {
                $addPs['notes'] = ['type' => 'VARCHAR', 'constraint' => 191, 'null' => true, 'default' => null];
            }
            if (! $db->fieldExists('sort_order', 'payment_schemes')) {
                $addPs['sort_order'] = ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0];
            }
            if (! $db->fieldExists('updated_at', 'payment_schemes')) {
                $addPs['updated_at'] = ['type' => 'DATETIME', 'null' => true];
            }
            if ($addPs !== []) {
                $forge->addColumn('payment_schemes', $addPs);
            }
            self::ensureUniqueIndex($db, 'payment_schemes', 'uq_payment_schemes_name', '`name`');
        }

        if ($db->table('payment_schemes')->countAllResults() === 0) {
            $db->table('payment_schemes')->insertBatch(\App\Database\Seeds\PaymentSchemeSeeder::defaultRows(date('Y-m-d H:i:s')));
        }

        if (! $db->tableExists('sale_contracts')) {
            $forge->addField([
                'id'                => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
                'legacy_rekap_id'   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
                'submission_id'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
                'unit_code'         => ['type' => 'VARCHAR', 'constraint' => 30],
                'buyer_name'        => ['type' => 'VARCHAR', 'constraint' => 120],
                'price'             => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
                'booking_fee'       => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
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
            $forge->addUniqueKey('submission_id', 'uq_sale_contracts_submission_id');
            $forge->createTable('sale_contracts', true);
        } else {
            if (! $db->fieldExists('booking_fee', 'sale_contracts')) {
                $forge->addColumn('sale_contracts', [
                    'booking_fee' => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0, 'after' => 'price'],
                ]);
            }
            self::ensureUniqueIndex($db, 'sale_contracts', 'uq_sale_contracts_submission_id', '`submission_id`');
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
            $forge->addUniqueKey(['contract_id', 'period_ym'], 'uq_payment_schedules_contract_period');
            $forge->createTable('payment_schedules', true);
        } else {
            self::ensureUniqueIndex($db, 'payment_schedules', 'uq_payment_schedules_contract_period', '`contract_id`, `period_ym`');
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

    private static function ensureAppSettings($db, $forge): void
    {
        if (! $db->tableExists('app_settings')) {
            $forge->addField([
                'setting_key'   => ['type' => 'VARCHAR', 'constraint' => 60],
                'setting_value' => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => ''],
                'updated_by'    => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
                'updated_at'    => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addKey('setting_key', true);
            $forge->createTable('app_settings', true);
        }

        $exists = $db->table('app_settings')->where('setting_key', 'commission_rate_pct')->get()->getRowArray();
        if (! $exists) {
            $db->table('app_settings')->insert([
                'setting_key'   => 'commission_rate_pct',
                'setting_value' => '1.5',
                'updated_by'    => 'system',
                'updated_at'    => date('Y-m-d H:i:s'),
            ]);
        }
    }

    private static function ensureCommissionRules($db, $forge): void
    {
        if (! $db->tableExists('commission_rules')) {
            $forge->addField([
                'id'             => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
                'name'           => ['type' => 'VARCHAR', 'constraint' => 120],
                'recipient_role' => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Sales'],
                'calc_type'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'percent'],
                'value'          => ['type' => 'DECIMAL', 'constraint' => '15,2', 'unsigned' => true, 'default' => 0],
                'is_active'      => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
                'sort_order'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
                'created_at'     => ['type' => 'DATETIME', 'null' => true],
                'updated_at'     => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addKey('id', true);
            $forge->createTable('commission_rules', true);
        }

        if ($db->table('commission_rules')->countAllResults() === 0) {
            $db->table('commission_rules')->insertBatch(\App\Database\Seeds\CommissionRuleSeeder::defaultRows(date('Y-m-d H:i:s')));
        }
    }

    private static function seedDefaults($db): void
    {
        $now = date('Y-m-d H:i:s');

        // Only insert default accounts when the users table is completely empty (fresh install)
        if ($db->table('users')->countAllResults() === 0) {
            foreach (\App\Database\Seeds\UserSeeder::defaultUsers() as $u) {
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
            if ($rows !== []) {
                $db->table('units')->insertBatch($rows);
            }
        }
    }

    /**
     * Ensures required executive/finance accounts exist (insert-only, never alters existing users)
     * and initializes missing pricelist fields on unconfigured units without overwriting Admin edits.
     */
    private static function ensurePricelistAndRoles($db): void
    {
        $now = date('Y-m-d H:i:s');

        $requiredUsers = [
            ['name' => 'Widi',        'username' => 'widi',    'role' => Workflow::ROLE_COO,     'password' => 'admin123'],
            ['name' => 'Awan',        'username' => 'awan',    'role' => Workflow::ROLE_DIREKSI, 'password' => 'admin123'],
            ['name' => 'Rangga',      'username' => 'rangga',  'role' => Workflow::ROLE_DIREKSI, 'password' => 'admin123'],
            ['name' => 'Tim Finance', 'username' => 'finance', 'role' => Workflow::ROLE_FINANCE, 'password' => 'admin123'],
        ];
        foreach ($requiredUsers as $u) {
            $exists = $db->table('users')->select('id')->where('username', $u['username'])->get()->getRowArray();
            if (! $exists) {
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

        $jsonPath = APPPATH . 'Database/Seeds/pricelist_data.json';
        if (! is_file($jsonPath) || ! $db->tableExists('units')) {
            return;
        }
        $pricelist = json_decode((string) file_get_contents($jsonPath), true);
        if (! is_array($pricelist)) {
            return;
        }

        $units = $db->table('units')->get()->getResultArray();
        foreach ($units as $unit) {
            $code  = strtoupper(trim((string) ($unit['code'] ?? '')));
            $entry = $pricelist[$code] ?? null;
            if ($entry === null) {
                continue;
            }
            $isOpen  = (int) ($entry['is_open'] ?? 0);
            $prices  = is_array($entry['prices'] ?? null) ? $entry['prices'] : [];
            $curStat = strtolower(trim((string) ($unit['status'] ?? '')));

            $existingPrices = ! empty($unit['prices_json']) ? json_decode((string) $unit['prices_json'], true) : null;
            $hasPrices      = is_array($existingPrices) && $existingPrices !== [];

            // Only initialize fields that are still missing; never overwrite Admin-configured values
            $updates = [];

            if (! $hasPrices && $prices !== []) {
                $updates['prices_json'] = json_encode($prices, JSON_UNESCAPED_UNICODE);
                $updates['is_open']     = $isOpen;

                // Preserve Terjual / Menunggu Approval; initialize Tersedia <-> Belum Dibuka only for uninitialized units
                if ($isOpen === 0 && $curStat === 'tersedia') {
                    $updates['status'] = 'Belum Dibuka';
                } elseif ($isOpen === 1 && ($curStat === 'belum dibuka' || $curStat === 'tidak tersedia')) {
                    $updates['status'] = 'Tersedia';
                }
            }

            if ((int) ($unit['base_price'] ?? 0) <= 0) {
                $basePrice = (int) ($prices['Cash Keras'] ?? $prices['KPR'] ?? 0);
                if ($basePrice > 0) {
                    $updates['base_price'] = $basePrice;
                }
            }

            if (trim((string) ($unit['category'] ?? '')) === '' && ($entry['category'] ?? '') !== '') {
                $updates['category'] = (string) $entry['category'];
            }

            if (trim((string) ($unit['unit_type'] ?? '')) === '' && ! empty($entry['unit_type'])) {
                $updates['unit_type'] = (string) $entry['unit_type'];
            }

            if ((int) ($unit['land_area'] ?? 0) <= 0 && (int) ($entry['land_area'] ?? 0) > 0) {
                $updates['land_area'] = (int) $entry['land_area'];
            }

            if ((int) ($unit['building_area'] ?? 0) <= 0 && (int) ($entry['building_area'] ?? 0) > 0) {
                $updates['building_area'] = (int) $entry['building_area'];
            }

            if ($updates !== []) {
                $updates['updated_at'] = $now;
                $db->table('units')->where('id', (int) $unit['id'])->update($updates);
            }
        }
    }
}
