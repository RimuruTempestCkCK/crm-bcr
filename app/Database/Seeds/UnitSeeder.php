<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class UnitSeeder extends Seeder
{
    /**
     * Exact 232-unit masterplan matching CETAK MASTERPLAN 60x40.pdf.
     */
    public static function masterplanRows(string $now): array
    {
        $defs = [
            // [block, cluster, unit_type, lb, lt, base_price, lot_numbers[]]
            ['A1',   'Asoka',     '45/90',     45, 90, 780000000,  ['1', '2', '3', '4', '5', '6', '7', '8']],
            ['A2',   'Asoka',     '45/90',     45, 90, 780000000,  ['1', '2', '3', '4', '5', '6', '7', '8']],
            ['A3',   'Asoka',     '45/90',     45, 90, 790000000,  ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '12A', '14', '15', '16']],
            ['B1',   'Bougenville','36/72',    36, 72, 650000000,  array_merge(['1','2','3','4','5','6','7','8','9','10','11','12','12A','14','15','16'], ['17','18','19','20','21','22','23','24','25','26','27','28','29','30','31','32'])],
            ['B2',   'Bougenville','36/72',    36, 72, 680000000,  array_merge(['1','2','3','4','5','6','7','8','9','10','11','12','12A','14','15'], ['16','17','18','19','20','21','22','23','24','25','26','27','28','29','30'])],
            ['B3',   'Bougenville','45/90',    45, 90, 760000000,  array_merge(['1','2','3','4','5','6','7','8','9','10','11','12','12A','14','15','16'], ['17','18','19','20','21','22','23','24','25','26','27','28','29','30','31','32'])],
            ['C1',   'Cempaka',   '36/72',     36, 72, 620000000,  ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12']],
            ['C2',   'Cempaka',   '36/72',     36, 72, 640000000,  ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '12A', '14', '15', '16', '17', '18', '19', '20']],
            ['C3',   'Cempaka',   '45/90',     45, 90, 720000000,  ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '12A', '14', '15', '16', '17', '18', '19', '20', '21', '22']],
            ['E',    'Dahlia',    '36/72',     36, 72, 610000000,  ['1', '2', '3', '4', '5', '6', '7', '8', '9']],
            ['D2',   'Dahlia',    '45/90',     45, 90, 730000000,  ['1', '2', '3', '4', '5', '6', '7', '8', '8A', '8B', '9', '10', '11', '12', '12A', '14', '15', '16']],
            ['D3',   'Dahlia',    '45/90',     45, 90, 750000000,  ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '12A', '14', '14A', '15', '16']],
            ['D4',   'Dahlia',    '45/90',     45, 90, 700000000,  ['1', '2', '3', '4', '5', '6', '7', '8']],
        ];

        $pricelistPath = __DIR__ . '/pricelist_data.json';
        $pricelist     = is_file($pricelistPath)
            ? (json_decode((string) file_get_contents($pricelistPath), true) ?: [])
            : [];

        $rows = [];
        foreach ($defs as [$block, $cluster, $type, $lb, $lt, $price, $lots]) {
            foreach ($lots as $no) {
                $code  = $block . '-' . $no;
                $entry = $pricelist[$code] ?? null;
                if ($entry === null && str_ends_with($code, '-12A')) {
                    $entry = $pricelist[substr($code, 0, -4) . '-13'] ?? null;
                }
                if ($entry === null && $code === 'D3-14A') {
                    $entry = $pricelist['D3-17'] ?? null;
                }

                $isOpen    = $entry !== null ? (int) ($entry['is_open'] ?? 0) : 1;
                $prices    = ($entry !== null && is_array($entry['prices'] ?? null)) ? $entry['prices'] : [];
                $basePrice = (int) ($prices['Cash Keras'] ?? $prices['KPR'] ?? 0);

                $rows[] = [
                    'code'          => $code,
                    'project_name'  => 'Bumi Citra Regency',
                    'cluster_name'  => $cluster,
                    'block'         => $block,
                    'unit_type'     => ($entry['unit_type'] ?? '') !== '' ? (string) $entry['unit_type'] : $type,
                    'category'      => ($entry['category'] ?? '') !== '' ? (string) $entry['category'] : null,
                    'land_area'     => (int) ($entry['land_area'] ?? 0) > 0 ? (int) $entry['land_area'] : $lt,
                    'building_area' => (int) ($entry['building_area'] ?? 0) > 0 ? (int) $entry['building_area'] : $lb,
                    'base_price'    => $basePrice > 0 ? $basePrice : $price,
                    'prices_json'   => json_encode($prices, JSON_UNESCAPED_UNICODE),
                    'is_open'       => $isOpen,
                    'status'        => $isOpen === 1 ? 'Tersedia' : 'Belum Dibuka',
                    'notes'         => 'Blok ' . $block . ' No. ' . $no,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ];
            }
        }

        return $rows;
    }

    public function run()
    {
        $this->db->disableForeignKeyChecks();
        $this->db->table('units')->truncate();
        $this->db->enableForeignKeyChecks();

        $rows = self::masterplanRows(date('Y-m-d H:i:s'));
        $this->db->table('units')->insertBatch($rows);
    }
}
