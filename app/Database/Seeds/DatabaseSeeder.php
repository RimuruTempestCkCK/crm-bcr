<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        // Clear transactional tables only; users are preserved non-destructively via idempotent UserSeeder
        $this->db->disableForeignKeyChecks();
        foreach (['payment_schedules', 'sale_contracts', 'sales_rekap', 'submission_approvals', 'submissions'] as $table) {
            if ($this->db->tableExists($table)) {
                $this->db->table($table)->truncate();
            }
        }
        $this->db->enableForeignKeyChecks();

        $this->call('UserSeeder');
        $this->call('PaymentSchemeSeeder');
        $this->call('CommissionRuleSeeder');
        $this->call('UnitSeeder');
        $this->call('RekapPenjualanSeeder');
    }
}
