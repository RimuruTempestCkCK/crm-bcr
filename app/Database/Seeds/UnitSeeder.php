<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run()
    {
        $this->db->disableForeignKeyChecks();
        $this->db->table('units')->truncate();
        $this->db->enableForeignKeyChecks();

        $now  = date('Y-m-d H:i:s');
        $rows = [];

        foreach (['A', 'B', 'C', 'D'] as $blockIdx => $block) {
            for ($num = 1; $num <= 20; $num++) {
                $code = sprintf('%s-%02d', $block, $num);
                $rows[] = [
                    'code'       => $code,
                    'block'      => $block,
                    'unit_type'  => '72/66',
                    'base_price' => 885000000 + (($blockIdx * 5 + ($num % 6)) * 5000000),
                    'status'     => 'Tersedia',
                    'notes'      => 'Blok ' . $block . ' nomor ' . $num,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        $this->db->table('units')->insertBatch($rows);
    }
}
