<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class UnitSeeder extends Seeder
{
    /**
     * Exact 236-unit masterplan matching docs/Master Pricelist BCR.xlsx (14 blocks: D1..A3 + RUKO).
     */
    public static function masterplanRows(string $now): array
    {
        $pricelistPath = __DIR__ . '/pricelist_data.json';
        if (! is_file($pricelistPath)) {
            return [];
        }
        $pricelist = json_decode((string) file_get_contents($pricelistPath), true);
        if (! is_array($pricelist)) {
            return [];
        }

        $rows = [];
        foreach ($pricelist as $codeKey => $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $code   = strtoupper(trim((string) ($entry['code'] ?? $codeKey)));
            $block  = strtoupper(trim((string) ($entry['block'] ?? explode('-', $code)[0])));
            $lotNo  = trim((string) ($entry['lot_no'] ?? (str_contains($code, '-') ? explode('-', $code, 2)[1] : $code)));
            $isOpen = (int) ($entry['is_open'] ?? 0) === 1 ? 1 : 0;
            $prices = is_array($entry['prices'] ?? null) ? $entry['prices'] : [];
            $lt     = max(1, (int) ($entry['land_area'] ?? 72));
            $lb     = max(1, (int) ($entry['building_area'] ?? 66));
            $type   = trim((string) ($entry['unit_type'] ?? '')) ?: ($lb . '/' . $lt);
            $base   = (int) ($entry['base_price'] ?? ($prices['Cash Keras'] ?? $prices['KPR'] ?? 0));

            $rows[] = [
                'code'          => $code,
                'project_name'  => 'Bumi Citra Regency',
                'cluster_name'  => '',
                'block'         => $block,
                'unit_type'     => $type,
                'category'      => ! empty($entry['category']) ? (string) $entry['category'] : null,
                'land_area'     => $lt,
                'building_area' => $lb,
                'base_price'    => $base,
                'prices_json'   => json_encode($prices, JSON_UNESCAPED_UNICODE),
                'is_open'       => $isOpen,
                'status'        => $isOpen === 1 ? 'Tersedia' : 'Belum Dibuka',
                'notes'         => $block === 'RUKO' ? ('Ruko No. ' . $lotNo) : ('Blok ' . $block . ' No. ' . $lotNo),
                'created_at'    => $now,
                'updated_at'    => $now,
            ];
        }

        return $rows;
    }

    public function run()
    {
        $this->db->disableForeignKeyChecks();
        $this->db->table('units')->truncate();
        $this->db->enableForeignKeyChecks();

        $rows = self::masterplanRows(date('Y-m-d H:i:s'));
        if ($rows !== []) {
            $this->db->table('units')->insertBatch($rows);
        }
    }
}
