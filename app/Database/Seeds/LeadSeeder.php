<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class LeadSeeder extends Seeder
{
    public function run()
    {
        $this->db->disableForeignKeyChecks();
        $this->db->table('leads')->truncate();
        $this->db->enableForeignKeyChecks();

        $now   = date('Y-m-d H:i:s');
        $today = strtotime(date('Y-m-d'));
        $d     = static fn (int $offset): string => date('Y-m-d', $today + ($offset * 86400));

        // 25 prospek lintas seluruh tahap (0..10) agar Dashboard, Prospek, Agenda, Stok Unit, Transaksi & Laporan terisi lengkap
        $leads = [
            ['name' => 'Raka Kusuma',     'phone' => '6281210000001', 'source' => 0, 'pic_index' => 0, 'stage' => 0,  'c' => 0,   'visit' => null, 'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 0, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => 0,    'action' => 'Kontak pertama',        'time' => '10:00', 'budget' => 900000000],
            ['name' => 'Intan Wijaya',    'phone' => '6281210000002', 'source' => 1, 'pic_index' => 1, 'stage' => 1,  'c' => -1,  'visit' => null, 'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 0, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => 0,    'action' => 'Konfirmasi kebutuhan',  'time' => '11:30', 'budget' => 850000000],
            ['name' => 'Sinta Pratama',   'phone' => '6281210000003', 'source' => 0, 'pic_index' => 2, 'stage' => 2,  'c' => -2,  'visit' => null, 'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 0, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => -1,   'action' => 'Kirim simulasi KPR',    'time' => '13:00', 'budget' => 950000000],
            ['name' => 'Yudha Saputra',   'phone' => '6281210000004', 'source' => 2, 'pic_index' => 3, 'stage' => 3,  'c' => -3,  'visit' => null, 'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 1, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => 1,    'action' => 'Kunjungan ke lokasi',   'time' => '10:30', 'budget' => 1000000000],
            ['name' => 'Farah Setiawan',  'phone' => '6281210000005', 'source' => 0, 'pic_index' => 0, 'stage' => 4,  'c' => -4,  'visit' => -1,   'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 0, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => 0,    'action' => 'Tanya hasil kunjungan', 'time' => '14:00', 'budget' => 900000000],
            ['name' => 'Nia Lestari',     'phone' => '6281210000006', 'source' => 1, 'pic_index' => 1, 'stage' => 5,  'c' => -5,  'visit' => -2,   'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 0, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => 1,    'action' => 'Konfirmasi penawaran',  'time' => '15:00', 'budget' => 920000000],
            ['name' => 'Andi Kusumah',    'phone' => '6281210000007', 'source' => 3, 'pic_index' => 2, 'stage' => 5,  'c' => -6,  'visit' => -3,   'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 2, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => 2,    'action' => 'Finalisasi harga unit', 'time' => '11:00', 'budget' => 950000000],
            ['name' => 'Dimas Ananda',    'phone' => '6281210000008', 'source' => 0, 'pic_index' => 0, 'stage' => 6,  'c' => -7,  'visit' => -5,   'b' => -3,   'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => 'A-01', 'mode' => 0, 'price' => 890000000, 'paid' => 5000000,   'bank' => 'BTN',     'loan' => 'Pemberkasan', 'due' => 4,    'next' => 1,    'action' => 'Periksa berkas KPR',    'time' => '09:30', 'budget' => 900000000],
            ['name' => 'Hana Putra',      'phone' => '6281210000009', 'source' => 1, 'pic_index' => 1, 'stage' => 6,  'c' => -8,  'visit' => -6,   'b' => -4,   'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => 'A-05', 'mode' => 0, 'price' => 895000000, 'paid' => 10000000,  'bank' => 'Mandiri', 'loan' => 'SP3K',        'due' => -1,   'next' => 0,    'action' => 'Jadwalkan akad KPR',    'time' => '13:30', 'budget' => 900000000],
            ['name' => 'Yani Wibowo',     'phone' => '6281210000010', 'source' => 4, 'pic_index' => 3, 'stage' => 6,  'c' => -9,  'visit' => -7,   'b' => -5,   'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => 'B-02', 'mode' => 2, 'price' => 900000000, 'paid' => 45000000,  'bank' => null,      'loan' => null,          'due' => 5,    'next' => 2,    'action' => 'Verifikasi termin 1',   'time' => '16:00', 'budget' => 920000000],
            ['name' => 'Wulan Kurniawan', 'phone' => '6281210000011', 'source' => 0, 'pic_index' => 0, 'stage' => 7,  'c' => -12, 'visit' => -10,  'b' => -8,   'sold' => -3,   'handover' => null, 'cancel' => null, 'unit' => 'A-03', 'mode' => 0, 'price' => 890000000, 'paid' => 90000000,  'bank' => 'BSI',     'loan' => 'Akad',        'due' => 7,    'next' => 3,    'action' => 'Jadwalkan serah terima','time' => '10:00', 'budget' => 900000000],
            ['name' => 'Tika Aditya',     'phone' => '6281210000012', 'source' => 2, 'pic_index' => 1, 'stage' => 7,  'c' => -14, 'visit' => -11,  'b' => -9,   'sold' => -4,   'handover' => null, 'cancel' => null, 'unit' => 'B-08', 'mode' => 1, 'price' => 885000000, 'paid' => 885000000, 'bank' => null,      'loan' => null,          'due' => null, 'next' => 2,    'action' => 'Persiapan BAST unit',   'time' => '14:30', 'budget' => 900000000],
            ['name' => 'Putri Permana',   'phone' => '6281210000013', 'source' => 0, 'pic_index' => 2, 'stage' => 7,  'c' => -15, 'visit' => -12,  'b' => -10,  'sold' => -5,   'handover' => null, 'cancel' => null, 'unit' => 'C-04', 'mode' => 0, 'price' => 905000000, 'paid' => 95000000,  'bank' => 'BTN',     'loan' => 'Akad',        'due' => 6,    'next' => 4,    'action' => 'Pemeriksaan akhir unit','time' => '11:00', 'budget' => 950000000],
            ['name' => 'Reza Raharja',    'phone' => '6281210000014', 'source' => 1, 'pic_index' => 3, 'stage' => 8,  'c' => -25, 'visit' => -22,  'b' => -20,  'sold' => -15,  'handover' => -2,   'cancel' => null, 'unit' => 'C-11', 'mode' => 1, 'price' => 900000000, 'paid' => 900000000, 'bank' => null,      'loan' => null,          'due' => null, 'next' => null, 'action' => null,                    'time' => null,    'budget' => 950000000],
            ['name' => 'Fajar Septian',   'phone' => '6281210000015', 'source' => 3, 'pic_index' => 0, 'stage' => 8,  'c' => -28, 'visit' => -24,  'b' => -21,  'sold' => -16,  'handover' => -4,   'cancel' => null, 'unit' => 'D-01', 'mode' => 0, 'price' => 910000000, 'paid' => 910000000, 'bank' => 'Mandiri', 'loan' => 'Akad',        'due' => null, 'next' => null, 'action' => null,                    'time' => null,    'budget' => 950000000],
            ['name' => 'Agus Mahendra',   'phone' => '6281210000016', 'source' => 0, 'pic_index' => 2, 'stage' => 9,  'c' => -18, 'visit' => -16,  'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 0, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => null, 'action' => null,                    'time' => null,    'budget' => 750000000],
            ['name' => 'Ika Safitri',     'phone' => '6281210000017', 'source' => 1, 'pic_index' => 3, 'stage' => 10, 'c' => -20, 'visit' => -18,  'b' => -16,  'sold' => null, 'handover' => null, 'cancel' => -9,   'unit' => null,   'mode' => 0, 'price' => 890000000, 'paid' => 5000000,   'bank' => 'BTN',     'loan' => 'Ditolak',     'due' => null, 'next' => null, 'action' => null,                    'time' => null,    'budget' => 850000000],
            ['name' => 'Dwi Pradana',     'phone' => '6281210000018', 'source' => 0, 'pic_index' => 0, 'stage' => 0,  'c' => 0,   'visit' => null, 'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 0, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => 0,    'action' => 'Kontak pertama',        'time' => '15:30', 'budget' => 900000000],
            ['name' => 'Bagus Anggara',   'phone' => '6281210000019', 'source' => 2, 'pic_index' => 1, 'stage' => 1,  'c' => -1,  'visit' => null, 'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 0, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => -2,   'action' => 'Follow up WhatsApp',    'time' => '09:00', 'budget' => 880000000],
            ['name' => 'Rani Utami',      'phone' => '6281210000020', 'source' => 4, 'pic_index' => 2, 'stage' => 4,  'c' => -3,  'visit' => -1,   'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 2, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => 1,    'action' => 'Kirim rincian promo',   'time' => '12:00', 'budget' => 950000000],
            ['name' => 'Bima Larasati',   'phone' => '6281210000021', 'source' => 0, 'pic_index' => 3, 'stage' => 3,  'c' => -2,  'visit' => null, 'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 0, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => 0,    'action' => 'Konfirmasi jam visit',  'time' => '10:00', 'budget' => 900000000],
            ['name' => 'Maya Nugraha',    'phone' => '6281210000022', 'source' => 1, 'pic_index' => 0, 'stage' => 6,  'c' => -10, 'visit' => -7,   'b' => -5,   'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => 'D-06', 'mode' => 0, 'price' => 915000000, 'paid' => 5000000,   'bank' => 'BSI',     'loan' => 'Diajukan',    'due' => 3,    'next' => 1,    'action' => 'Pantau analisis bank',  'time' => '14:00', 'budget' => 920000000],
            ['name' => 'Bayu Maulana',    'phone' => '6281210000023', 'source' => 0, 'pic_index' => 1, 'stage' => 2,  'c' => -4,  'visit' => null, 'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 0, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => 3,    'action' => 'Tawarkan jadwal visit', 'time' => '16:30', 'budget' => 870000000],
            ['name' => 'Lia Suryadi',     'phone' => '6281210000024', 'source' => 3, 'pic_index' => 2, 'stage' => 5,  'c' => -6,  'visit' => -4,   'b' => null, 'sold' => null, 'handover' => null, 'cancel' => null, 'unit' => null,   'mode' => 1, 'price' => 0,         'paid' => 0,         'bank' => null,      'loan' => null,          'due' => null, 'next' => 0,    'action' => 'Diskusi diskon tunai',  'time' => '11:30', 'budget' => 980000000],
            ['name' => 'Aldi Iskandar',   'phone' => '6281210000025', 'source' => 1, 'pic_index' => 3, 'stage' => 7,  'c' => -17, 'visit' => -14,  'b' => -11,  'sold' => -6,   'handover' => null, 'cancel' => null, 'unit' => 'B-12', 'mode' => 0, 'price' => 895000000, 'paid' => 90000000,  'bank' => 'Mandiri', 'loan' => 'Akad',        'due' => 8,    'next' => 5,    'action' => 'Konfirmasi tanggal BAST','time' => '10:30', 'budget' => 900000000],
        ];

        $rows = [];
        foreach ($leads as $l) {
            $rows[] = [
                'name'          => $l['name'],
                'phone'         => $l['phone'],
                'source'        => $l['source'],
                'pic_index'     => $l['pic_index'],
                'stage'         => $l['stage'],
                'created_date'  => $d($l['c']),
                'visit_date'    => $l['visit'] !== null ? $d($l['visit']) : null,
                'booking_date'  => $l['b'] !== null ? $d($l['b']) : null,
                'sold_date'     => $l['sold'] !== null ? $d($l['sold']) : null,
                'handover_date' => $l['handover'] !== null ? $d($l['handover']) : null,
                'cancel_date'   => $l['cancel'] !== null ? $d($l['cancel']) : null,
                'unit_code'     => $l['unit'],
                'payment_mode'  => $l['mode'],
                'price'         => $l['price'],
                'paid'          => $l['paid'],
                'bank'          => $l['bank'],
                'loan_status'   => $l['loan'],
                'due_date'      => $l['due'] !== null ? $d($l['due']) : null,
                'next_date'     => $l['next'] !== null ? $d($l['next']) : null,
                'next_action'   => $l['action'],
                'next_time'     => $l['time'],
                'budget'        => $l['budget'],
                'created_at'    => $now,
                'updated_at'    => $now,
            ];
        }

        $this->db->table('leads')->insertBatch($rows);

        // Sinkronkan status unit yang sedang dibooking/terjual/serah terima
        foreach ($leads as $l) {
            if ($l['unit']) {
                $status = match ($l['stage']) {
                    6       => 'Booking',
                    7       => 'Terjual',
                    8       => 'Serah terima',
                    default => 'Tersedia',
                };
                $this->db->table('units')
                    ->where('code', $l['unit'])
                    ->update(['status' => $status, 'updated_at' => $now]);
            }
        }
    }
}
