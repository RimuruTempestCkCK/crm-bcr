<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class CommissionRuleSeeder extends Seeder
{
    /**
     * Exact SOP Commission rules from Master Pricelist BCR.xlsx (Sheet "KOMISI SOP").
     */
    public static function defaultRows(string $now): array
    {
        return [
            ['name' => 'Closing Fee Sales', 'recipient_role' => 'Sales', 'calc_type' => 'fixed',   'value' => 3000000.00, 'is_active' => 1, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Komisi Sales',      'recipient_role' => 'Sales', 'calc_type' => 'percent', 'value' => 1.50,       'is_active' => 1, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Closing Fee SM',    'recipient_role' => 'SM',    'calc_type' => 'fixed',   'value' => 750000.00,  'is_active' => 1, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'OR Sales Manager',  'recipient_role' => 'SM',    'calc_type' => 'percent', 'value' => 0.50,       'is_active' => 1, 'sort_order' => 4, 'created_at' => $now, 'updated_at' => $now],
        ];
    }

    public function run()
    {
        $this->db->disableForeignKeyChecks();
        $this->db->table('commission_rules')->truncate();
        $this->db->enableForeignKeyChecks();

        $this->db->table('commission_rules')->insertBatch(self::defaultRows(date('Y-m-d H:i:s')));
    }
}
