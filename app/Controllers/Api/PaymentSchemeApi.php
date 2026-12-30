<?php

namespace App\Controllers\Api;

use App\Libraries\ActivityLogger;
use App\Libraries\SalesSupport;
use App\Libraries\Workflow;
use App\Models\PaymentSchemeModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class PaymentSchemeApi extends BaseApiController
{
    public function getPaymentSchemes(): ResponseInterface
    {
        SubmissionApi::expireOverdueSubmissions();

        $rows = (new PaymentSchemeModel())
            ->where('is_active', 1)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->findAll();

        return $this->jsonOk(['schemes' => SalesSupport::enrichSchemesWithQuota($rows)]);
    }

    public function savePaymentSchemeBookingFees(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mengubah Booking Fee Cara Bayar.')) {
            return $denied;
        }

        $in    = $this->input();
        $items = $in['schemes'] ?? [];
        if (! is_array($items) || $items === []) {
            return $this->jsonError('Data Booking Fee Cara Bayar tidak valid.');
        }

        $model   = new PaymentSchemeModel();
        $changes = [];
        $now     = date('Y-m-d H:i:s');
        $db      = Database::connect();
        $db->transBegin();

        foreach ($items as $item) {
            $sid = (int) ($item['id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            $row = $model->find($sid);
            if (! $row) {
                continue;
            }
            $newFee = max(0, (int) ($item['booking_fee'] ?? 0));
            $oldFee = (int) ($row['booking_fee'] ?? 0);
            if ($newFee !== $oldFee) {
                $model->update($sid, [
                    'booking_fee' => $newFee,
                    'updated_at'  => $now,
                ]);
                $changes[] = $row['name'] . ': Rp ' . number_format($oldFee, 0, ',', '.') . ' -> Rp ' . number_format($newFee, 0, ',', '.');
            }
        }

        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menyimpan Booking Fee Cara Bayar.', 500);
        }
        $db->transCommit();

        if ($changes !== []) {
            ActivityLogger::log('SETTING', 'Ubah Booking Fee', 'Admin memperbarui Booking Fee Cara Bayar: ' . implode(' | ', $changes), 'INFO');
        }

        $rows = $model->where('is_active', 1)->orderBy('sort_order', 'ASC')->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'message' => $changes !== [] ? 'Booking Fee Cara Bayar berhasil diperbarui.' : 'Tidak ada perubahan Booking Fee.',
            'schemes' => SalesSupport::enrichSchemesWithQuota($rows),
        ]);
    }

    public function updateSubmissionBookingFee(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mengubah Booking Fee pengajuan.')) {
            return $denied;
        }

        $in = $this->input();
        if (! array_key_exists('booking_fee', $in) || $in['booking_fee'] === '' || $in['booking_fee'] === null || ! is_numeric($in['booking_fee'])) {
            return $this->jsonError('Nominal Booking Fee harus berupa angka yang valid.');
        }
        $rawFee = (float) $in['booking_fee'];
        if ($rawFee < 0) {
            return $this->jsonError('Nominal Booking Fee tidak boleh negatif.');
        }
        $newFee = (int) round($rawFee);

        $db = Database::connect();
        $db->transBegin();

        try {
            $sub = $db->query('SELECT * FROM `submissions` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable) {
            $db->transRollback();

            return $this->jsonError('Gagal mengunci data pengajuan.', 500);
        }
        if (! $sub) {
            $db->transRollback();

            return $this->jsonError('Data pengajuan tidak ditemukan.', 404);
        }

        $price  = max(0, (int) ($sub['price'] ?? 0));
        $oldFee = (int) ($sub['booking_fee'] ?? 0);
        $pmStr  = trim((string) ($sub['payment_method'] ?? ''));

        if ($price > 0 && $newFee > $price) {
            $db->transRollback();

            return $this->jsonError(
                'Nominal Booking Fee tidak boleh melebihi harga unit (Rp ' . number_format($price, 0, ',', '.') . ').'
            );
        }

        $schemeRow = SalesSupport::findPaymentSchemeByName($pmStr);
        $dpPct     = $schemeRow !== null
            ? (float) ($schemeRow['dp_pct'] ?? 0)
            : ((preg_match('/(\d+)\s*[xX]\b/', $pmStr) || stripos($pmStr, 'KPR') !== false) ? 20.0 : 0.0);
        if ($dpPct > 0 && $price > 0) {
            $dpTotal = (int) round($price * ($dpPct / 100));
            if ($newFee > $dpTotal) {
                $db->transRollback();
                $dpLabel = rtrim(rtrim(number_format($dpPct, 2, ',', ''), '0'), ',');

                return $this->jsonError(
                    "Nominal Booking Fee untuk skema {$pmStr} tidak boleh melebihi Total DP {$dpLabel}% (Rp " . number_format($dpTotal, 0, ',', '.') . ').'
                );
            }
        }

        if ($newFee === $oldFee) {
            $db->transRollback();

            return $this->jsonOk([
                'message'     => 'Tidak ada perubahan nominal Booking Fee.',
                'booking_fee' => $oldFee,
            ]);
        }

        $contract  = null;
        $schedules = [];
        if ($db->tableExists('sale_contracts')) {
            try {
                $contract = $db->query('SELECT * FROM `sale_contracts` WHERE `submission_id` = ? FOR UPDATE', [$id])->getRowArray();
            } catch (\Throwable) {
                $db->transRollback();

                return $this->jsonError('Gagal mengunci kontrak penjualan terkait.', 500);
            }
        }

        if ($contract) {
            $contractPrice = max(0, (int) ($contract['price'] ?? $price));
            if ($contractPrice > 0 && $newFee > $contractPrice) {
                $db->transRollback();

                return $this->jsonError(
                    'Nominal Booking Fee tidak boleh melebihi nilai kontrak (Rp ' . number_format($contractPrice, 0, ',', '.') . ').'
                );
            }

            if ($db->tableExists('payment_schedules')) {
                try {
                    $schedules = $db->query(
                        'SELECT * FROM `payment_schedules` WHERE `contract_id` = ? ORDER BY `period_ym` ASC, `id` ASC FOR UPDATE',
                        [(int) $contract['id']]
                    )->getResultArray();
                } catch (\Throwable) {
                    $db->transRollback();

                    return $this->jsonError('Gagal mengunci jadwal pembayaran terkait.', 500);
                }

                $paidSum    = 0;
                $hasPaidRow = false;
                foreach ($schedules as $sc) {
                    $amtPaid = (int) ($sc['amount_paid'] ?? 0);
                    $paidSum += $amtPaid;
                    if ($amtPaid > 0 || strtolower(trim((string) ($sc['status'] ?? ''))) === 'lunas') {
                        $hasPaidRow = true;
                    }
                }
                if ($hasPaidRow || $paidSum > 0) {
                    $db->transRollback();

                    return $this->jsonError(
                        'Booking Fee tidak dapat diubah karena pembayaran pada kontrak unit ' . ($sub['unit_code'] ?? '-') . ' sudah berjalan (tercatat Rp ' . number_format($paidSum, 0, ',', '.') . ').'
                    );
                }
            }
        }

        $now   = date('Y-m-d H:i:s');
        $actor = (string) (session()->get('user_username') ?? 'admin');

        // Synchronize unpaid DP schedule note (never create new schedules or modify paid rows)
        foreach ($schedules as $sc) {
            $noteTxt = trim((string) ($sc['note'] ?? ''));
            if ((int) ($sc['amount_paid'] ?? 0) === 0
                && strtolower(trim((string) ($sc['status'] ?? ''))) !== 'lunas'
                && preg_match('/^DP\s+/i', $noteTxt)
            ) {
                $dpDue = max(0, (int) ($sc['amount_due'] ?? 0));
                if ($dpDue > 0 && $newFee > $dpDue) {
                    $db->transRollback();

                    return $this->jsonError(
                        'Nominal Booking Fee melebihi tagihan DP terjadwal (Rp ' . number_format($dpDue, 0, ',', '.') . ').'
                    );
                }
                $sisaDp   = max(0, $dpDue - $newFee);
                $effDpPct = $dpPct > 0 ? $dpPct : 20.0;
                $dpLabel  = rtrim(rtrim(number_format($effDpPct, 2, ',', ''), '0'), ',');
                $dpNote   = "DP {$dpLabel}% (Booking Fee Rp " . number_format($newFee, 0, ',', '.') . ' + Sisa DP Rp ' . number_format($sisaDp, 0, ',', '.') . ')';
                $db->table('payment_schedules')->where('id', (int) $sc['id'])->update([
                    'note'       => mb_substr($dpNote, 0, 160),
                    'updated_by' => $actor,
                    'updated_at' => $now,
                ]);
                break;
            }
        }

        $db->table('submissions')->where('id', $id)->update([
            'booking_fee' => $newFee,
            'updated_at'  => $now,
        ]);

        if ($contract && $db->fieldExists('booking_fee', 'sale_contracts')) {
            $db->table('sale_contracts')->where('id', (int) $contract['id'])->update([
                'booking_fee' => $newFee,
                'updated_at'  => $now,
            ]);
        }

        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menyimpan Booking Fee pengajuan.', 500);
        }
        $db->transCommit();

        ActivityLogger::log(
            'SUBMISSION',
            'Ubah Booking Fee',
            "Admin mengubah Booking Fee {$sub['submission_code']} ({$sub['unit_code']}): Rp " . number_format($oldFee, 0, ',', '.') . ' -> Rp ' . number_format($newFee, 0, ',', '.') . '.',
            'INFO'
        );

        return $this->jsonOk([
            'message'     => 'Booking Fee ' . $sub['submission_code'] . ' berhasil diperbarui menjadi Rp ' . number_format($newFee, 0, ',', '.') . '.',
            'booking_fee' => $newFee,
        ]);
    }
}
