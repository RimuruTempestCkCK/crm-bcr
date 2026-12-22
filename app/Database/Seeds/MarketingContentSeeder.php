<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class MarketingContentSeeder extends Seeder
{
    public function run()
    {
        $this->db->disableForeignKeyChecks();
        $this->db->table('marketing_contents')->truncate();
        $this->db->enableForeignKeyChecks();

        $now    = date('Y-m-d H:i:s');
        $titles = [
            'Tur rumah contoh',
            'Akses ke BSD',
            'Pilihan pembayaran',
            'Taman bermain',
            'Tips persiapan KPR',
            'Fasad BCR',
            'Jadwal open house',
            'Kamar keluarga',
            'Keamanan kawasan',
            'Sehari di BCR',
            'Tur lantai dua',
            'Tanya jawab KPR',
            'Progres pembangunan',
            'Cerita kunjungan',
        ];

        $rows = [];
        foreach ($titles as $i => $title) {
            $isFeed = $i < 9;
            $rows[] = [
                'code'        => ($isFeed ? 'F-' : 'R-') . str_pad((string) ($isFeed ? $i + 1 : $i - 8), 2, '0', STR_PAD_LEFT),
                'title'       => $title,
                'format'      => $isFeed ? 'Feed' : 'Reels',
                'is_approved' => in_array($i, [6, 8, 13], true) ? 0 : 1,
                'is_live'     => in_array($i, [0, 1, 2, 3, 4, 9, 10, 11], true) ? 1 : 0,
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        $this->db->table('marketing_contents')->insertBatch($rows);
    }
}
