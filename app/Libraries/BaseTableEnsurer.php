<?php

namespace App\Libraries;

class BaseTableEnsurer
{
    public static function ensure($db, $forge): void
    {
        self::ensureUsers($db, $forge);
        self::ensureUnits($db, $forge);
        self::ensureLeads($db, $forge);
        self::ensureLeadLogs($db, $forge);
        self::ensureAdSpends($db, $forge);
        self::ensureMarketingContents($db, $forge);
        self::ensureSalesTargets($db, $forge);
        self::seedIfEmpty($db);
    }

    private static function ensureUsers($db, $forge): void
    {
        if ($db->tableExists('users')) {
            return;
        }
        $forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'name'           => ['type' => 'VARCHAR', 'constraint' => 120],
            'email'          => ['type' => 'VARCHAR', 'constraint' => 191],
            'role'           => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'Admin'],
            'password_hash'  => ['type' => 'VARCHAR', 'constraint' => 255],
            'is_active'      => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1],
            'manager_id'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true, 'default' => null],
            'approver_stage' => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'null' => true, 'default' => null],
            'team_label'     => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true, 'default' => null],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addUniqueKey('email');
        $forge->createTable('users', true);
    }

    private static function ensureUnits($db, $forge): void
    {
        if ($db->tableExists('units')) {
            return;
        }
        $forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'code'       => ['type' => 'VARCHAR', 'constraint' => 20],
            'block'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'A'],
            'unit_type'  => ['type' => 'VARCHAR', 'constraint' => 50, 'default' => '72/66'],
            'base_price' => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 900000000],
            'status'     => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Tersedia'],
            'notes'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addUniqueKey('code');
        $forge->createTable('units', true);
    }

    private static function ensureLeads($db, $forge): void
    {
        if ($db->tableExists('leads')) {
            return;
        }
        $forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'name'          => ['type' => 'VARCHAR', 'constraint' => 120],
            'phone'         => ['type' => 'VARCHAR', 'constraint' => 30],
            'source'        => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'pic_index'     => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'stage'         => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'created_date'  => ['type' => 'DATE'],
            'visit_date'    => ['type' => 'DATE', 'null' => true],
            'booking_date'  => ['type' => 'DATE', 'null' => true],
            'sold_date'     => ['type' => 'DATE', 'null' => true],
            'handover_date' => ['type' => 'DATE', 'null' => true],
            'cancel_date'   => ['type' => 'DATE', 'null' => true],
            'unit_code'     => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'payment_mode'  => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'price'         => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'paid'          => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'bank'          => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'loan_status'   => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'due_date'      => ['type' => 'DATE', 'null' => true],
            'next_date'     => ['type' => 'DATE', 'null' => true],
            'next_action'   => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'next_time'     => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true],
            'budget'        => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addUniqueKey('phone');
        $forge->addKey('stage');
        $forge->addKey('pic_index');
        $forge->addKey('unit_code');
        $forge->createTable('leads', true);
    }

    private static function ensureLeadLogs($db, $forge): void
    {
        if ($db->tableExists('lead_logs')) {
            return;
        }
        $forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'lead_id'    => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'log_date'   => ['type' => 'DATE'],
            'note'       => ['type' => 'TEXT'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addKey('lead_id');
        $forge->createTable('lead_logs', true);
    }

    private static function ensureAdSpends($db, $forge): void
    {
        if ($db->tableExists('ad_spends')) {
            return;
        }
        $forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'spend_date'  => ['type' => 'DATE'],
            'meta_cost'   => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'tiktok_cost' => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addUniqueKey('spend_date');
        $forge->createTable('ad_spends', true);
    }

    private static function ensureMarketingContents($db, $forge): void
    {
        if ($db->tableExists('marketing_contents')) {
            return;
        }
        $forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'code'        => ['type' => 'VARCHAR', 'constraint' => 20],
            'title'       => ['type' => 'VARCHAR', 'constraint' => 150],
            'format'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Feed'],
            'is_approved' => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'is_live'     => ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 0],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addUniqueKey('code');
        $forge->createTable('marketing_contents', true);
    }

    private static function ensureSalesTargets($db, $forge): void
    {
        if ($db->tableExists('sales_targets')) {
            return;
        }
        $forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'pic_index'    => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true],
            'pic_name'     => ['type' => 'VARCHAR', 'constraint' => 120],
            'target_units' => ['type' => 'INT', 'unsigned' => true, 'default' => 4],
            'period_month' => ['type' => 'VARCHAR', 'constraint' => 7, 'default' => '2026-12'],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addUniqueKey('pic_index');
        $forge->createTable('sales_targets', true);
    }

    private static function seedIfEmpty($db): void
    {
        $now = date('Y-m-d H:i:s');
        if ($db->table('users')->countAllResults() === 0) {
            $hash = password_hash('admin123', PASSWORD_DEFAULT);
            $base = [
                ['Abdul Wahid', 'admin@bcr.id', 'Superadmin', null, null],
                ['Koordinator CRM', 'koordinator@bcr.id', 'Admin', null, null],
                ['Budi Santoso', 'gm@bcr.id', 'Approver', 1, 'GM'],
                ['Sari Kusuma', 'cmo@bcr.id', 'Approver', 2, 'CMO'],
                ['Hendra Pratama', 'direksi@bcr.id', 'Approver', 3, 'Management'],
            ];
            foreach ($base as [$n, $e, $r, $st, $tl]) {
                $db->table('users')->insert([
                    'name' => $n, 'email' => $e, 'role' => $r, 'password_hash' => $hash,
                    'is_active' => 1, 'manager_id' => null, 'approver_stage' => $st,
                    'team_label' => $tl, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $db->table('users')->insert([
                'name' => 'Andi Wijaya', 'email' => 'manager1@bcr.id', 'role' => 'Manager',
                'password_hash' => $hash, 'is_active' => 1, 'team_label' => 'Tim Manager 1',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $m1 = (int) $db->insertID();
            $db->table('users')->insert([
                'name' => 'Dewi Anggraini', 'email' => 'manager2@bcr.id', 'role' => 'Manager',
                'password_hash' => $hash, 'is_active' => 1, 'team_label' => 'Tim Manager 2',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $m2 = (int) $db->insertID();
            foreach ([
                ['Nadia Putri', 'nadia@bcr.id', $m1],
                ['Arif Rahman', 'arif@bcr.id', $m1],
                ['Dina Safitri', 'dina@bcr.id', $m2],
                ['Rizky Pratama', 'rizky@bcr.id', $m2],
            ] as [$n, $e, $mid]) {
                $db->table('users')->insert([
                    'name' => $n, 'email' => $e, 'role' => 'Sales', 'password_hash' => $hash,
                    'is_active' => 1, 'manager_id' => $mid, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        if ($db->table('sales_targets')->countAllResults() === 0) {
            $ym = date('Y-m');
            foreach (['Nadia Putri', 'Arif Rahman', 'Dina Safitri', 'Rizky Pratama'] as $idx => $name) {
                $db->table('sales_targets')->insert([
                    'pic_index' => $idx, 'pic_name' => $name, 'target_units' => 4,
                    'period_month' => $ym, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }
}
