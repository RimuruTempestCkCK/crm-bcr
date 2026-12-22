<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class AdSpendSeeder extends Seeder
{
    public function run()
    {
        $this->db->disableForeignKeyChecks();
        $this->db->table('ad_spends')->truncate();
        $this->db->enableForeignKeyChecks();

        $now   = date('Y-m-d H:i:s');
        $today = strtotime(date('Y-m-d'));
        $rows  = [];

        for ($i = 13; $i >= 0; $i--) {
            $rows[] = [
                'spend_date'  => date('Y-m-d', $today - ($i * 86400)),
                'meta_cost'   => 300000 + (($i * 25000) % 150000),
                'tiktok_cost' => 150000 + (($i * 15000) % 100000),
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        $this->db->table('ad_spends')->insertBatch($rows);
    }
}
