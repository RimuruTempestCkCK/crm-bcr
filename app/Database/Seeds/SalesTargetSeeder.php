<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class SalesTargetSeeder extends Seeder
{
    public function run()
    {
        $this->db->disableForeignKeyChecks();
        $this->db->table('sales_targets')->truncate();
        $this->db->enableForeignKeyChecks();

        $now   = date('Y-m-d H:i:s');
        $month = date('Y-m');

        $rows = [
            ['pic_index' => 0, 'pic_name' => 'Nadia Putri',   'target_units' => 4, 'period_month' => $month, 'created_at' => $now, 'updated_at' => $now],
            ['pic_index' => 1, 'pic_name' => 'Arif Rahman',   'target_units' => 4, 'period_month' => $month, 'created_at' => $now, 'updated_at' => $now],
            ['pic_index' => 2, 'pic_name' => 'Dina Safitri',  'target_units' => 4, 'period_month' => $month, 'created_at' => $now, 'updated_at' => $now],
            ['pic_index' => 3, 'pic_name' => 'Rizky Pratama', 'target_units' => 4, 'period_month' => $month, 'created_at' => $now, 'updated_at' => $now],
            ['pic_index' => 4, 'pic_name' => 'Cadangan Tim',  'target_units' => 2, 'period_month' => $month, 'created_at' => $now, 'updated_at' => $now],
        ];

        $this->db->table('sales_targets')->insertBatch($rows);
    }
}
