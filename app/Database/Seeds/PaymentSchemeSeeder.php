<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class PaymentSchemeSeeder extends Seeder
{
    /**
     * Exact 10 Cara Bayar schemes from Master Pricelist BCR.xlsx (Sheet "CARA BAYAR").
     */
    public static function defaultRows(string $now): array
    {
        return [
            ['name' => 'Cash Keras',         'scheme_type' => 'cash',        'dp_pct' => 0,  'tenor_months' => 0,   'booking_fee' => 10000000, 'quota_units' => null, 'notes' => 'Pelunasan',                                 'sort_order' => 1,  'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'KPR',                'scheme_type' => 'kpr',         'dp_pct' => 20, 'tenor_months' => 0,   'booking_fee' => 10000000, 'quota_units' => null, 'notes' => 'DP 20% · Akad Cicilan',                     'sort_order' => 2,  'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Cash Bertahap 12X',  'scheme_type' => 'installment', 'dp_pct' => 20, 'tenor_months' => 12,  'booking_fee' => 10000000, 'quota_units' => null, 'notes' => 'DP 20% · Sisa dibagi 12X',                  'sort_order' => 3,  'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Cash Bertahap 24X',  'scheme_type' => 'installment', 'dp_pct' => 20, 'tenor_months' => 24,  'booking_fee' => 10000000, 'quota_units' => null, 'notes' => 'DP 20% · Sisa dibagi 24X',                  'sort_order' => 4,  'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Cash Bertahap 36X',  'scheme_type' => 'installment', 'dp_pct' => 20, 'tenor_months' => 36,  'booking_fee' => 10000000, 'quota_units' => null, 'notes' => 'DP 20% · Sisa dibagi 36X',                  'sort_order' => 5,  'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Cash Bertahap 48X',  'scheme_type' => 'installment', 'dp_pct' => 20, 'tenor_months' => 48,  'booking_fee' => 10000000, 'quota_units' => 12,   'notes' => 'DP 20% · Sisa dibagi 48X (Kuota 12 unit)',  'sort_order' => 6,  'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Cash Bertahap 60X',  'scheme_type' => 'installment', 'dp_pct' => 20, 'tenor_months' => 59,  'booking_fee' => 10000000, 'quota_units' => 12,   'notes' => 'DP 20% · Sisa dibagi 59X (Kuota 12 unit)',  'sort_order' => 7,  'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Cash Bertahap 72X',  'scheme_type' => 'installment', 'dp_pct' => 20, 'tenor_months' => 71,  'booking_fee' => 10000000, 'quota_units' => 10,   'notes' => 'DP 20% · Sisa dibagi 71X (Kuota 10 unit)',  'sort_order' => 8,  'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Cash Bertahap 88X',  'scheme_type' => 'installment', 'dp_pct' => 20, 'tenor_months' => 87,  'booking_fee' => 10000000, 'quota_units' => 8,    'notes' => 'DP 20% · Sisa dibagi 87X (Kuota 8 unit)',   'sort_order' => 9,  'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Cash Bertahap 120X', 'scheme_type' => 'installment', 'dp_pct' => 20, 'tenor_months' => 119, 'booking_fee' => 10000000, 'quota_units' => 4,    'notes' => 'DP 20% · Sisa dibagi 119X (Kuota 4 unit)',  'sort_order' => 10, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
        ];
    }

    public function run()
    {
        $this->db->disableForeignKeyChecks();
        $this->db->table('payment_schemes')->truncate();
        $this->db->enableForeignKeyChecks();

        $this->db->table('payment_schemes')->insertBatch(self::defaultRows(date('Y-m-d H:i:s')));
    }
}
