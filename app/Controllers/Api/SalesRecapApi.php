<?php

namespace App\Controllers\Api;

use App\Libraries\ActivityLogger;
use App\Libraries\SalesSupport;
use App\Libraries\Workflow;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class SalesRecapApi extends BaseApiController
{
    /**
     * Returns structured JSON from normalized sale_contracts + payment_schedules
     * (with Ringkasan totals + max 12-month Cash In matrix for selected year).
     */
    public function rekap(): ResponseInterface
    {
        if ($denied = $this->requireRoles([
            Workflow::ROLE_ADMIN,
            Workflow::ROLE_SM,
            Workflow::ROLE_GM,
            Workflow::ROLE_DM,
            Workflow::ROLE_COO,
            Workflow::ROLE_DIREKSI,
            Workflow::ROLE_FINANCE,
        ], 'Role Sales tidak dapat melihat Rekap Data Penjualan.')) {
            return $denied;
        }

        $yearParam   = trim((string) ($this->request->getGet('year') ?? '2026'));
        $statusParam = trim((string) ($this->request->getGet('status') ?? 'all'));
        $searchParam = trim((string) ($this->request->getGet('q') ?? ''));

        $allRows               = SalesSupport::buildRekapRows();
        [$startYear, $endYear] = SalesSupport::resolveYearRange($yearParam, $allRows);
        $months                = SalesSupport::buildMonthColumns($startYear, $endYear);
        $rows                  = SalesSupport::filterRekapRows($allRows, $yearParam, $statusParam, $searchParam);
        $years                 = range(2026, 2036);
        $ratePct               = SalesSupport::commissionRatePct();

        return $this->jsonOk([
            'year'     => $yearParam,
            'status'   => $statusParam,
            'q'        => $searchParam,
            'rate_pct' => $ratePct,
            'rules'    => SalesSupport::activeCommissionRules(),
            'years'    => $years,
            'months'   => $months,
            'rows'     => $rows,
        ]);
    }

    /**
     * Returns vertical payment schedule for one contract (easy to view even for 10-13 year tenors).
     */
    public function rekapSchedule(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([
            Workflow::ROLE_ADMIN,
            Workflow::ROLE_SM,
            Workflow::ROLE_GM,
            Workflow::ROLE_DM,
            Workflow::ROLE_COO,
            Workflow::ROLE_DIREKSI,
            Workflow::ROLE_FINANCE,
        ], 'Role Sales tidak dapat melihat jadwal pembayaran.')) {
            return $denied;
        }

        $db       = Database::connect();
        $contract = $db->table('sale_contracts')->where('id', $id)->get()->getRowArray();
        if (! $contract) {
            return $this->jsonError('Kontrak tidak ditemukan.', 404);
        }

        $schedules = $db->table('payment_schedules')
            ->where('contract_id', $id)
            ->orderBy('period_ym', 'ASC')
            ->get()
            ->getResultArray();

        return $this->jsonOk([
            'contract'  => $contract,
            'schedules' => $schedules,
        ]);
    }

    /**
     * Records or updates a monthly installment payment in payment_schedules
     * (and mirrors to sales_rekap.cash_in_json for backup consistency).
     */
    public function saveRekapPayment(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mencatat pembayaran cicilan.')) {
            return $denied;
        }

        $in = $this->input();
        $ym = trim((string) ($in['ym'] ?? ''));
        if (! array_key_exists('amount', $in) || $in['amount'] === '' || $in['amount'] === null || ! is_numeric($in['amount'])) {
            return $this->jsonError('Nominal pembayaran harus berupa angka yang valid.');
        }
        $rawAmount = (float) $in['amount'];
        if ($rawAmount < 0) {
            return $this->jsonError('Nominal pembayaran tidak boleh negatif.');
        }
        $amount = (int) round($rawAmount);
        $note   = trim((string) ($in['note'] ?? ''));

        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            return $this->jsonError('Format bulan tidak valid (gunakan YYYY-MM).');
        }

        $db = Database::connect();
        $db->transBegin();

        try {
            $contract = $db->query('SELECT * FROM `sale_contracts` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Contract row lock failed in saveRekapPayment: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonError('Gagal mengunci data kontrak penjualan. Silakan coba lagi.', 500);
        }
        if (! $contract) {
            $db->transRollback();

            return $this->jsonError('Data kontrak penjualan tidak ditemukan.', 404);
        }

        $now   = date('Y-m-d H:i:s');
        $actor = (string) (session()->get('user_username') ?? 'admin');

        try {
            $existing = $db->query(
                'SELECT * FROM `payment_schedules` WHERE `contract_id` = ? AND `period_ym` = ? FOR UPDATE',
                [$id, $ym]
            )->getRowArray();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Schedule row lock failed in saveRekapPayment: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonError('Gagal mengunci jadwal pembayaran. Silakan coba lagi.', 500);
        }

        $oldAmount = $existing ? (int) $existing['amount_paid'] : 0;

        // Prevent total paid from exceeding contract price
        $contractPrice = (int) ($contract['price'] ?? 0);
        if ($amount > 0 && $contractPrice > 0) {
            $sumRow = $db->query(
                'SELECT COALESCE(SUM(amount_paid), 0) AS total_other FROM `payment_schedules` WHERE `contract_id` = ? AND `period_ym` <> ?',
                [$id, $ym]
            )->getRowArray();
            $otherPaid = (int) ($sumRow['total_other'] ?? 0);
            if ($otherPaid + $amount > $contractPrice) {
                $db->transRollback();
                $maxAllowed = max(0, $contractPrice - $otherPaid);

                return $this->jsonError(
                    'Total pembayaran melebihi nilai kontrak (Rp ' . number_format($contractPrice, 0, ',', '.') . '). Maksimal untuk bulan ' . $ym . ' adalah Rp ' . number_format($maxAllowed, 0, ',', '.') . '.'
                );
            }
        }

        if ($amount > 0) {
            if ($existing) {
                $existingDue = (int) ($existing['amount_due'] ?? 0);
                $newDue      = $existingDue > 0 ? $existingDue : $amount;
                $newStatus   = $amount >= $newDue ? 'Lunas' : 'Sebagian';
                $db->table('payment_schedules')->where('id', (int) $existing['id'])->update([
                    'amount_due'  => max($newDue, $amount),
                    'amount_paid' => $amount,
                    'status'      => $newStatus,
                    'note'        => $note !== '' ? $note : $existing['note'],
                    'updated_by'  => $actor,
                    'updated_at'  => $now,
                ]);
            } else {
                $db->table('payment_schedules')->insert([
                    'contract_id' => $id,
                    'period_ym'   => $ym,
                    'amount_due'  => $amount,
                    'amount_paid' => $amount,
                    'status'      => 'Lunas',
                    'note'        => $note !== '' ? $note : null,
                    'updated_by'  => $actor,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }
        } elseif ($existing) {
            if ((int) ($existing['amount_due'] ?? 0) > 0) {
                $db->table('payment_schedules')->where('id', (int) $existing['id'])->update([
                    'amount_paid' => 0,
                    'status'      => 'Belum Bayar',
                    'note'        => $note !== '' ? $note : $existing['note'],
                    'updated_by'  => $actor,
                    'updated_at'  => $now,
                ]);
            } else {
                $db->table('payment_schedules')->where('id', (int) $existing['id'])->delete();
            }
        }

        // Mirror to legacy sales_rekap backup if linked
        if (! empty($contract['legacy_rekap_id']) && $db->tableExists('sales_rekap')) {
            $lid = (int) $contract['legacy_rekap_id'];
            $old = $db->table('sales_rekap')->where('id', $lid)->get()->getRowArray();
            if ($old) {
                $map = json_decode((string) ($old['cash_in_json'] ?? '{}'), true);
                if (! is_array($map)) {
                    $map = [];
                }
                if ($amount > 0) {
                    $map[$ym] = $amount;
                } else {
                    unset($map[$ym]);
                }
                $db->table('sales_rekap')->where('id', $lid)->update([
                    'cash_in_json' => json_encode($map, JSON_UNESCAPED_UNICODE),
                    'updated_at'   => $now,
                ]);
            }
        }

        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menyimpan pembayaran. Silakan coba lagi.', 500);
        }
        $db->transCommit();

        ActivityLogger::log(
            'DATABASE',
            'Catat Cicilan',
            "Pembayaran {$contract['unit_code']} ({$contract['buyer_name']}) bulan {$ym}: Rp " . number_format($oldAmount, 0, ',', '.') . ' -> Rp ' . number_format($amount, 0, ',', '.') . ($note !== '' ? " | {$note}" : '') . '.',
            'INFO'
        );

        return $this->jsonOk([
            'message' => "Pembayaran {$contract['unit_code']} bulan {$ym} berhasil disimpan.",
        ]);
    }
}
