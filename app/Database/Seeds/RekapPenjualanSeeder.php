<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class RekapPenjualanSeeder extends Seeder
{
    public static function loadRows(string $now): array
    {
        $path = __DIR__ . '/rekap_data.json';
        if (! is_file($path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data) || empty($data['records'])) {
            return [];
        }

        $rows = [];
        foreach ($data['records'] as $r) {
            $rows[] = [
                'unit_code'      => (string) ($r['unit_code'] ?? ''),
                'buyer_name'     => (string) ($r['buyer_name'] ?? ''),
                'price'          => (int) ($r['price'] ?? 0),
                'sales_name'     => (string) ($r['sales_name'] ?? ''),
                'payment_method' => (string) ($r['payment_method'] ?? ''),
                'periode'        => (string) ($r['periode'] ?? ''),
                'due_date_note'  => (string) ($r['due_date_note'] ?? ''),
                'cash_in_json'   => json_encode($r['cash_in'] ?? [], JSON_UNESCAPED_UNICODE),
                'created_at'     => $now,
                'updated_at'     => $now,
            ];
        }

        return $rows;
    }

    public function run()
    {
        $rows = self::loadRows(date('Y-m-d H:i:s'));
        if ($rows === []) {
            return;
        }

        $this->db->table('sales_rekap')->truncate();
        $this->db->table('sales_rekap')->insertBatch($rows);
    }
}
