<?php

namespace App\Database\Seeds;

use App\Libraries\PasswordVault;
use App\Libraries\Workflow;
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
                'unit_code'       => (string) ($r['unit_code'] ?? ''),
                'buyer_name'      => (string) ($r['buyer_name'] ?? ''),
                'price'           => (int) ($r['price'] ?? 0),
                'sales_name'      => (string) ($r['sales_name'] ?? ''),
                'payment_method'  => (string) ($r['payment_method'] ?? ''),
                'periode'         => (string) ($r['periode'] ?? ''),
                'due_date_note'   => (string) ($r['due_date_note'] ?? ''),
                'cash_in'         => is_array($r['cash_in'] ?? null) ? $r['cash_in'] : [],
                'schedule_status' => is_array($r['schedule_status'] ?? null) ? $r['schedule_status'] : [],
                'cash_in_json'    => json_encode($r['cash_in'] ?? [], JSON_UNESCAPED_UNICODE),
                'created_at'      => $now,
                'updated_at'      => $now,
            ];
        }

        return $rows;
    }

    private static function normalizeUnitCode(string $raw): string
    {
        $clean = strtoupper(trim($raw));
        $clean = preg_replace('/\s*\/\s*/', '-', $clean) ?? $clean;
        $clean = preg_replace('/\s+/', '', $clean) ?? $clean;

        return $clean;
    }

    private static function parsePeriodYm(string $periode): string
    {
        $s = strtolower(trim($periode));
        if (! preg_match('/([a-z]+)\s+(\d{4})/', $s, $m)) {
            return '2026-01';
        }
        $months = [
            'jan' => '01', 'januari' => '01', 'january' => '01',
            'feb' => '02', 'februari' => '02', 'february' => '02',
            'mar' => '03', 'maret' => '03', 'march' => '03',
            'apr' => '04', 'april' => '04',
            'may' => '05', 'mei' => '05',
            'jun' => '06', 'juni' => '06', 'june' => '06',
            'jul' => '07', 'juli' => '07', 'july' => '07',
            'aug' => '08', 'agu' => '08', 'agustus' => '08', 'august' => '08',
            'sep' => '09', 'sept' => '09', 'september' => '09',
            'oct' => '10', 'okt' => '10', 'oktober' => '10', 'october' => '10',
            'nov' => '11', 'november' => '11',
            'dec' => '12', 'des' => '12', 'desember' => '12', 'december' => '12',
        ];
        $mm = $months[$m[1]] ?? '01';

        return $m[2] . '-' . $mm;
    }

    public function run()
    {
        $now  = date('Y-m-d H:i:s');
        $rows = self::loadRows($now);
        if ($rows === []) {
            return;
        }

        $db = $this->db;

        // Index existing users by lowercase name and username
        $usersByName = [];
        foreach ($db->table('users')->get()->getResultArray() as $u) {
            $usersByName[strtolower(trim((string) ($u['name'] ?? '')))]     = $u;
            $usersByName[strtolower(trim((string) ($u['username'] ?? '')))] = $u;
        }

        // Index existing units by uppercase code
        $unitsByCode = [];
        if ($db->tableExists('units')) {
            foreach ($db->table('units')->get()->getResultArray() as $u) {
                $unitsByCode[strtoupper(trim((string) ($u['code'] ?? '')))] = $u;
            }
        }

        // Index active payment schemes by lowercase name
        $schemesByName = [];
        if ($db->tableExists('payment_schemes')) {
            foreach ($db->table('payment_schemes')->get()->getResultArray() as $ps) {
                $schemesByName[strtolower(trim((string) ($ps['name'] ?? '')))] = (int) $ps['id'];
            }
        }

        $hasSalesRekap   = $db->tableExists('sales_rekap');
        $hasSubmissions  = $db->tableExists('submissions');
        $hasApprovals    = $db->tableExists('submission_approvals');
        $hasContracts    = $db->tableExists('sale_contracts');
        $hasSchedules    = $db->tableExists('payment_schedules');
        $hasBookingCol   = $hasContracts && $db->fieldExists('booking_fee', 'sale_contracts');
        $soldUnitIds     = [];

        foreach ($rows as $idx => $r) {
            $seq       = $idx + 1;
            $subCode   = 'RKP-2026-' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $unitCode  = self::normalizeUnitCode($r['unit_code']);
            $salesName = trim($r['sales_name']);
            $buyerName = trim($r['buyer_name']);
            $price     = (int) $r['price'];
            $pm        = trim($r['payment_method']);
            $periode   = trim($r['periode']);
            $dueNote   = trim($r['due_date_note']);
            $ym        = self::parsePeriodYm($periode);
            $ts        = $ym . '-01 09:00:00';

            // 1. Ensure Sales account exists (idempotent)
            $salesKey  = strtolower($salesName);
            $salesUser = $usersByName[$salesKey] ?? null;
            if (! $salesUser && $salesName !== '') {
                $uname = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '', $salesName)) ?: ('sales' . $seq);
                $db->table('users')->insert([
                    'name'               => $salesName,
                    'username'           => $uname,
                    'email'              => null,
                    'role'               => Workflow::ROLE_SALES,
                    'password_hash'      => password_hash('admin123', PASSWORD_DEFAULT),
                    'password_encrypted' => PasswordVault::encrypt('admin123'),
                    'is_active'          => 1,
                    'created_at'         => $now,
                    'updated_at'         => $now,
                ]);
                $salesUser                  = $db->table('users')->where('username', $uname)->get()->getRowArray();
                $usersByName[$salesKey]     = $salesUser;
                $usersByName[strtolower($uname)] = $salesUser;
            }
            $salesUserId = $salesUser ? (int) $salesUser['id'] : 0;

            $unit   = $unitsByCode[$unitCode] ?? null;
            $unitId = $unit ? (int) $unit['id'] : 0;
            if ($unitId > 0) {
                $soldUnitIds[$unitId] = true;
            }

            // 2. Ensure legacy sales_rekap row (idempotent by unit_code + buyer_name + price)
            $legacyId = null;
            if ($hasSalesRekap) {
                $existingLegacy = $db->table('sales_rekap')
                    ->where('unit_code', $r['unit_code'])
                    ->where('buyer_name', $buyerName)
                    ->where('price', $price)
                    ->get()
                    ->getRowArray();
                if ($existingLegacy) {
                    $legacyId = (int) $existingLegacy['id'];
                } else {
                    $db->table('sales_rekap')->insert([
                        'unit_code'      => $r['unit_code'],
                        'buyer_name'     => $buyerName,
                        'price'          => $price,
                        'sales_name'     => $salesName,
                        'payment_method' => $pm,
                        'periode'        => $periode,
                        'due_date_note'  => $dueNote !== '' ? $dueNote : null,
                        'cash_in_json'   => $r['cash_in_json'],
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ]);
                    $legacyId = (int) $db->insertID();
                }
            }

            // 3. Ensure Approved submission linked to Sales user (idempotent by submission_code)
            $subId = null;
            if ($hasSubmissions) {
                $existingSub = $db->table('submissions')
                    ->where('submission_code', $subCode)
                    ->get()
                    ->getRowArray();
                if ($existingSub) {
                    $subId = (int) $existingSub['id'];
                } else {
                    $db->table('submissions')->insert([
                        'submission_code' => $subCode,
                        'unit_id'         => $unitId,
                        'unit_code'       => $unitCode,
                        'sales_user_id'   => $salesUserId,
                        'sales_name'      => $salesName,
                        'buyer_name'      => $buyerName,
                        'buyer_phone'     => '-',
                        'payment_method'  => $pm,
                        'periode_label'   => $periode,
                        'due_date_note'   => $dueNote !== '' ? $dueNote : null,
                        'price'           => $price,
                        'booking_fee'     => 0,
                        'sales_note'      => 'Sinkron dari Rekap Data Penjualan.xlsx (baris ' . ($seq + 4) . ').',
                        'current_stage'   => Workflow::FINAL_STAGE,
                        'status'          => 'Approved',
                        'submitted_at'    => $ts,
                        'decided_at'      => $ts,
                        'created_at'      => $now,
                        'updated_at'      => $now,
                    ]);
                    $subId = (int) $db->insertID();

                    if ($hasApprovals && $subId > 0) {
                        $db->table('submission_approvals')->insert([
                            'submission_id' => $subId,
                            'stage_no'      => 0,
                            'stage_label'   => 'Sales',
                            'decision'      => 'Submitted',
                            'actor_user_id' => $salesUserId > 0 ? $salesUserId : null,
                            'actor_name'    => $salesName,
                            'actor_role'    => Workflow::ROLE_SALES,
                            'note'          => 'Data penjualan historis dari Rekap Data Penjualan.xlsx.',
                            'decided_at'    => $ts,
                        ]);
                        $db->table('submission_approvals')->insert([
                            'submission_id' => $subId,
                            'stage_no'      => Workflow::FINAL_STAGE,
                            'stage_label'   => Workflow::stageLabel(Workflow::FINAL_STAGE),
                            'decision'      => 'Approved',
                            'actor_user_id' => null,
                            'actor_name'    => 'Sistem (Import Excel)',
                            'actor_role'    => Workflow::ROLE_DIREKSI,
                            'note'          => 'Disinkronkan dari Rekap Data Penjualan.xlsx.',
                            'decided_at'    => $ts,
                        ]);
                    }
                }
            }

            // 4. Ensure normalized sale_contracts row linked to both submission & legacy sales_rekap
            $contractId = null;
            if ($hasContracts) {
                $existingContract = $subId
                    ? $db->table('sale_contracts')->where('submission_id', $subId)->get()->getRowArray()
                    : null;
                if (! $existingContract && $legacyId) {
                    $existingContract = $db->table('sale_contracts')->where('legacy_rekap_id', $legacyId)->get()->getRowArray();
                }

                if ($existingContract) {
                    $contractId = (int) $existingContract['id'];
                } else {
                    $insertContract = [
                        'legacy_rekap_id'   => $legacyId,
                        'submission_id'     => $subId,
                        'unit_code'         => $unitCode,
                        'buyer_name'        => $buyerName,
                        'price'             => $price,
                        'sales_name'        => $salesName,
                        'payment_scheme_id' => $schemesByName[strtolower($pm)] ?? null,
                        'payment_label'     => $pm,
                        'periode'           => $periode,
                        'due_date_note'     => $dueNote !== '' ? $dueNote : null,
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ];
                    if ($hasBookingCol) {
                        $insertContract['booking_fee'] = 0;
                    }
                    $db->table('sale_contracts')->insert($insertContract);
                    $contractId = (int) $db->insertID();
                }
            }

            // 5. Sync payment_schedules respecting exact Excel cell colors (green=Lunas, yellow/none=Belum Bayar)
            if ($hasSchedules && $contractId > 0) {
                $cashMap   = $r['cash_in'];
                $statusMap = $r['schedule_status'];
                foreach ($cashMap as $periodYm => $rawAmt) {
                    $amt = (int) round((float) $rawAmt);
                    if ($amt <= 0) {
                        continue;
                    }
                    $existsSched = $db->table('payment_schedules')
                        ->where('contract_id', $contractId)
                        ->where('period_ym', (string) $periodYm)
                        ->get()
                        ->getRowArray();
                    if ($existsSched) {
                        continue;
                    }
                    $cellState = (string) ($statusMap[$periodYm] ?? 'scheduled');
                    $isPaid    = $cellState === 'paid';
                    $note      = $cellState === 'yellow' ? 'Pending verifikasi (kuning di Excel)' : null;

                    $db->table('payment_schedules')->insert([
                        'contract_id' => $contractId,
                        'period_ym'   => (string) $periodYm,
                        'amount_due'  => $amt,
                        'amount_paid' => $isPaid ? $amt : 0,
                        'status'      => $isPaid ? 'Lunas' : 'Belum Bayar',
                        'note'        => $note,
                        'updated_by'  => 'import-excel',
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ]);
                }
            }
        }

        // 6. Mark sold units in units table so Masterplan & Stok Unit reflect actual Excel sales
        if ($soldUnitIds !== [] && $db->tableExists('units')) {
            $db->table('units')
                ->whereIn('id', array_keys($soldUnitIds))
                ->where('status !=', 'Terjual')
                ->update([
                    'status'     => 'Terjual',
                    'updated_at' => $now,
                ]);
        }
    }
}
