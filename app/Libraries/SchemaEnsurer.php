<?php

namespace App\Libraries;

use Config\Database;
use Throwable;

class SchemaEnsurer
{
    public const DEFAULT_SETTINGS = [
        'ppn_rate_percent'           => '11',
        'price_includes_ppn'         => '1',
        'closing_fee_rp'             => '3000000',
        'won_bonus_percent'          => '1.5',
        'default_booking_fee_rp'     => '5000000',
        'default_unit_base_price_rp' => '1215000000',
        'default_sales_target_units' => '4',
        'followup_reminder_days'     => '2',
        'lead_aging_days'            => '7',
        'approval_sla_hours'         => '18',
        'conversion_formula_mode'    => 'won_per_database',
        'payment_terms_json'         => '["Hard Cash","Cash Bertahap 24x","Cash Bertahap 60x","KPR DP 20% 6x","KPR Promo 12.12"]',
        'data_sources_json'          => '["Ads","Data Kantor","Open Table","Event","Data Pribadi"]',
    ];

    private static bool $checked = false;

    public static function ensure(bool $force = false): void
    {
        if (self::$checked && ! $force) {
            return;
        }

        $flagFile = WRITEPATH . 'cache/schema_alur_sales_v2_2.flag';
        if (! $force && is_file($flagFile)) {
            self::$checked = true;

            return;
        }

        try {
            $db    = Database::connect();
            $forge = Database::forge();

            BaseTableEnsurer::ensure($db, $forge);
            self::upgradeUsers($db, $forge);
            self::upgradeUnits($db, $forge);
            self::upgradeLeads($db, $forge);
            self::upgradeLeadLogs($db, $forge);
            self::createSettingsTable($db, $forge);
            self::createLeadLockLogsTable($db, $forge);
            self::createAppointmentsTable($db, $forge);
            self::createBookingsTable($db, $forge);
            self::createBookingApprovalsTable($db, $forge);
            self::seedDefaultSettings($db);
            self::backfillInitialData($db);

            @file_put_contents($flagFile, date('c'));
            self::$checked = true;
        } catch (Throwable $e) {
            log_message('warning', 'SchemaEnsurer skipped: {msg}', ['msg' => $e->getMessage()]);
        }
    }

    private static function upgradeUsers($db, $forge): void
    {
        if (! $db->tableExists('users')) {
            return;
        }
        $add = [];
        if (! $db->fieldExists('manager_id', 'users')) {
            $add['manager_id'] = ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('approver_stage', 'users')) {
            $add['approver_stage'] = ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('team_label', 'users')) {
            $add['team_label'] = ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true, 'default' => null];
        }
        if ($add !== []) {
            $forge->addColumn('users', $add);
        }
    }

    private static function upgradeUnits($db, $forge): void
    {
        if (! $db->tableExists('units')) {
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

    private static function upgradeLeads($db, $forge): void
    {
        if (! $db->tableExists('leads')) {
            return;
        }
        $add = [];
        if (! $db->fieldExists('sales_user_id', 'leads')) {
            $add['sales_user_id'] = ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('is_locked', 'leads')) {
            $add['is_locked'] = ['type' => 'TINYINT', 'constraint' => 1, 'unsigned' => true, 'default' => 1];
        }
        if (! $db->fieldExists('locked_at', 'leads')) {
            $add['locked_at'] = ['type' => 'DATETIME', 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('last_activity_at', 'leads')) {
            $add['last_activity_at'] = ['type' => 'DATETIME', 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('lead_temp', 'leads')) {
            $add['lead_temp'] = ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'Cold'];
        }
        if (! $db->fieldExists('ktp_no', 'leads')) {
            $add['ktp_no'] = ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('npwp_no', 'leads')) {
            $add['npwp_no'] = ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('email', 'leads')) {
            $add['email'] = ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true, 'default' => null];
        }
        if ($add !== []) {
            $forge->addColumn('leads', $add);
        }
    }

    private static function upgradeLeadLogs($db, $forge): void
    {
        if (! $db->tableExists('lead_logs')) {
            return;
        }
        $add = [];
        if (! $db->fieldExists('log_type', 'lead_logs')) {
            $add['log_type'] = ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'followup'];
        }
        if (! $db->fieldExists('temp_before', 'lead_logs')) {
            $add['temp_before'] = ['type' => 'VARCHAR', 'constraint' => 12, 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('temp_after', 'lead_logs')) {
            $add['temp_after'] = ['type' => 'VARCHAR', 'constraint' => 12, 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('actor_user_id', 'lead_logs')) {
            $add['actor_user_id'] = ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('actor_name', 'lead_logs')) {
            $add['actor_name'] = ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true, 'default' => null];
        }
        if (! $db->fieldExists('attachment_url', 'lead_logs')) {
            $add['attachment_url'] = ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'default' => null];
        }
        if ($add !== []) {
            $forge->addColumn('lead_logs', $add);
        }
    }

    private static function createSettingsTable($db, $forge): void
    {
        if ($db->tableExists('crm_settings')) {
            return;
        }
        $forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'setting_key'     => ['type' => 'VARCHAR', 'constraint' => 80],
            'setting_value'   => ['type' => 'TEXT'],
            'updated_by_name' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addUniqueKey('setting_key');
        $forge->createTable('crm_settings', true);
    }

    private static function createLeadLockLogsTable($db, $forge): void
    {
        if ($db->tableExists('lead_lock_logs')) {
            return;
        }
        $forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'lead_id'           => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'event_type'        => ['type' => 'VARCHAR', 'constraint' => 24],
            'from_sales_name'   => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'to_sales_name'     => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'attempted_by_name' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'reason'            => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addKey('lead_id');
        $forge->createTable('lead_lock_logs', true);
    }

    private static function createAppointmentsTable($db, $forge): void
    {
        if ($db->tableExists('appointments')) {
            return;
        }
        $forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'lead_id'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'sales_user_id'  => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'pic_index'      => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'scheduled_date' => ['type' => 'DATE'],
            'scheduled_time' => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '10:00'],
            'location'       => ['type' => 'VARCHAR', 'constraint' => 150, 'default' => 'Marketing Gallery'],
            'visit_status'   => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Scheduled'],
            'actual_date'    => ['type' => 'DATE', 'null' => true],
            'actual_time'    => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true],
            'visit_notes'    => ['type' => 'TEXT', 'null' => true],
            'photo_url'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
            'updated_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addKey('lead_id');
        $forge->createTable('appointments', true);
    }

    private static function createBookingsTable($db, $forge): void
    {
        if ($db->tableExists('bookings')) {
            return;
        }
        $forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'booking_code'         => ['type' => 'VARCHAR', 'constraint' => 24],
            'lead_id'              => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'sales_user_id'        => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'pic_index'            => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'unit_code'            => ['type' => 'VARCHAR', 'constraint' => 20],
            'payment_term'         => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => 'KPR DP 20% 6x'],
            'deal_name'            => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => 'KPR DP 20% 6x'],
            'price'                => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'booking_fee'          => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'paid_amount'          => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'bank_name'            => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'loan_status'          => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'due_date'             => ['type' => 'DATE', 'null' => true],
            'ktp_no'               => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'npwp_no'              => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true],
            'email'                => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'approval_stage'       => ['type' => 'TINYINT', 'constraint' => 2, 'unsigned' => true, 'default' => 1],
            'approval_status'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Pending'],
            'deal_stage'           => ['type' => 'VARCHAR', 'constraint' => 24, 'default' => 'Pending Approval'],
            'closing_fee_snapshot' => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'won_bonus_snapshot'   => ['type' => 'BIGINT', 'unsigned' => true, 'default' => 0],
            'ppn_rate_snapshot'    => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 11.00],
            'submitted_at'         => ['type' => 'DATETIME', 'null' => true],
            'stage_updated_at'     => ['type' => 'DATETIME', 'null' => true],
            'won_at'               => ['type' => 'DATETIME', 'null' => true],
            'rejected_at'          => ['type' => 'DATETIME', 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addUniqueKey('booking_code');
        $forge->addKey('lead_id');
        $forge->addKey('unit_code');
        $forge->createTable('bookings', true);
    }

    private static function createBookingApprovalsTable($db, $forge): void
    {
        if ($db->tableExists('booking_approvals')) {
            return;
        }
        $forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'booking_id'       => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true],
            'stage_no'         => ['type' => 'TINYINT', 'constraint' => 2, 'unsigned' => true],
            'stage_label'      => ['type' => 'VARCHAR', 'constraint' => 40],
            'decision'         => ['type' => 'VARCHAR', 'constraint' => 20],
            'approver_user_id' => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'approver_name'    => ['type' => 'VARCHAR', 'constraint' => 120],
            'note'             => ['type' => 'TEXT', 'null' => true],
            'decided_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $forge->addKey('id', true);
        $forge->addKey('booking_id');
        $forge->createTable('booking_approvals', true);
    }

    private static function seedDefaultSettings($db): void
    {
        $now = date('Y-m-d H:i:s');
        foreach (self::DEFAULT_SETTINGS as $key => $val) {
            $exists = $db->table('crm_settings')->where('setting_key', $key)->countAllResults();
            if ($exists === 0) {
                $db->table('crm_settings')->insert([
                    'setting_key'     => $key,
                    'setting_value'   => $val,
                    'updated_by_name' => 'Sistem',
                    'updated_at'      => $now,
                ]);
            }
        }
    }

    private static function backfillInitialData($db): void
    {
        if (! $db->tableExists('leads') || ! $db->tableExists('bookings')) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $db->query("UPDATE leads SET last_activity_at = COALESCE(updated_at, CONCAT(created_date, ' 09:00:00')) WHERE last_activity_at IS NULL");
        $db->query("UPDATE leads SET locked_at = COALESCE(created_at, CONCAT(created_date, ' 09:00:00')) WHERE locked_at IS NULL");
        $db->query("UPDATE leads SET lead_temp = CASE WHEN stage >= 4 AND stage <= 8 THEN 'Hot' WHEN stage >= 2 AND stage <= 3 THEN 'Warm' ELSE 'Cold' END WHERE lead_temp = 'Cold' AND stage >= 2");

        if ($db->table('bookings')->countAllResults() > 0) {
            return;
        }

        $deals = $db->table('leads')->whereIn('stage', [6, 7, 8])->where('unit_code !=', '')->get()->getResultArray();
        $seq   = 1;
        foreach ($deals as $l) {
            $price      = (int) ($l['price'] ?? 0);
            $exclPpn    = $price > 0 ? (int) round($price / 1.11) : 0;
            $wonBonus   = (int) round($exclPpn * 0.015);
            $term       = match ((int) ($l['payment_mode'] ?? 0)) {
                1       => 'Hard Cash',
                2       => 'Cash Bertahap 24x',
                default => 'KPR DP 20% 6x',
            };
            $dealStage  = match ((int) $l['stage']) {
                7       => 'Sold',
                8       => 'Handover',
                default => 'Booked',
            };
            $bookDate   = ($l['booking_date'] ?: $l['created_date']) . ' 10:00:00';
            $wonDate    = ($l['sold_date'] ?: $l['booking_date'] ?: $l['created_date']) . ' 15:00:00';
            $code       = sprintf('BK-%s-%04d', date('ym'), $seq++);

            $db->table('bookings')->insert([
                'booking_code'         => $code,
                'lead_id'              => $l['id'],
                'sales_user_id'        => $l['sales_user_id'] ?? null,
                'pic_index'            => (int) $l['pic_index'],
                'unit_code'            => $l['unit_code'],
                'payment_term'         => $term,
                'deal_name'            => $term,
                'price'                => $price,
                'booking_fee'          => min((int) $l['paid'], 5000000),
                'paid_amount'          => (int) $l['paid'],
                'bank_name'            => $l['bank'],
                'loan_status'          => $l['loan_status'],
                'due_date'             => $l['due_date'],
                'approval_stage'       => 4,
                'approval_status'      => 'Won',
                'deal_stage'           => $dealStage,
                'closing_fee_snapshot' => 3000000,
                'won_bonus_snapshot'   => $wonBonus,
                'ppn_rate_snapshot'    => 11.00,
                'submitted_at'         => $bookDate,
                'stage_updated_at'     => $wonDate,
                'won_at'               => $wonDate,
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
        }
    }
}
