<?php

namespace App\Database\Migrations;

use App\Libraries\SchemaEnsurer;
use CodeIgniter\Database\Migration;

class UpgradeAlurSalesV2 extends Migration
{
    public function up()
    {
        SchemaEnsurer::ensure(true);
    }

    public function down()
    {
        $this->db->disableForeignKeyChecks();
        foreach (['booking_approvals', 'bookings', 'appointments', 'lead_lock_logs', 'crm_settings'] as $table) {
            $this->forge->dropTable($table, true);
        }
        $this->db->enableForeignKeyChecks();
    }
}
