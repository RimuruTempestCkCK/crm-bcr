<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class LeadLogSeeder extends Seeder
{
    public function run()
    {
        $this->db->disableForeignKeyChecks();
        $this->db->table('lead_logs')->truncate();
        $this->db->enableForeignKeyChecks();

        $stages = [
            'Baru', 'Dihubungi', 'Terkualifikasi', 'Janji kunjungan',
            'Sudah berkunjung', 'Negosiasi', 'Booking', 'Terjual',
            'Serah terima', 'Tidak lanjut', 'Batal booking',
        ];
        $channels = ['Meta Ads', 'TikTok Ads', 'Website', 'Event', 'Referensi'];
        $modes    = ['KPR', 'Tunai keras', 'Tunai bertahap'];
        $now      = date('Y-m-d H:i:s');

        $leads = $this->db->table('leads')->get()->getResultArray();
        $logs  = [];

        foreach ($leads as $lead) {
            $stageName = $stages[(int) $lead['stage']] ?? 'Baru';
            $channel   = $channels[(int) $lead['source']] ?? 'Meta Ads';
            $mode      = $modes[(int) $lead['payment_mode']] ?? 'KPR';

            $logs[] = [
                'lead_id'    => $lead['id'],
                'log_date'   => $lead['created_date'],
                'note'       => 'Prospek baru · ' . $channel,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ((int) $lead['stage'] > 0) {
                $detailDate = $lead['handover_date']
                    ?? $lead['sold_date']
                    ?? $lead['booking_date']
                    ?? $lead['visit_date']
                    ?? $lead['cancel_date']
                    ?? $lead['created_date'];

                $summary = $lead['unit_code']
                    ? $stageName . ' · Unit ' . $lead['unit_code'] . ' · ' . $mode
                    : $stageName . ' · Tindak lanjut oleh tim sales.';

                $logs[] = [
                    'lead_id'    => $lead['id'],
                    'log_date'   => $detailDate,
                    'note'       => $summary,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($logs !== []) {
            $this->db->table('lead_logs')->insertBatch($logs);
        }
    }
}
