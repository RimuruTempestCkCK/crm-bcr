<?php

namespace App\Controllers\Api;

use App\Models\LeadLogModel;
use App\Models\LeadModel;
use App\Models\UnitModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class LeadApi extends BaseApiController
{
    public function listLeads(): ResponseInterface
    {
        return $this->jsonOk(['leads' => $this->buildSnapshot()['leads']]);
    }

    public function createLead(): ResponseInterface
    {
        $in     = $this->input();
        $name   = trim((string) ($in['name'] ?? ''));
        $action = trim((string) ($in['action'] ?? ''));
        $phone  = preg_replace('/[\s()+\-]/', '', (string) ($in['phone'] ?? ''));
        $phone  = preg_replace('/^0/', '62', (string) $phone);

        if (! preg_match('/^628\d{7,12}$/', (string) $phone)) {
            return $this->jsonError('Isi nomor seluler dengan awalan 08 atau +628.');
        }
        if ($name === '' || $action === '') {
            return $this->jsonError('Isi nama dan agenda.');
        }

        $leadModel = new LeadModel();
        $existing  = $leadModel->where('phone', $phone)->first();
        if ($existing) {
            if ($this->isSales()) {
                $myPic = $this->getSalesPicIndex();
                if ($myPic !== null && (int) $existing['pic_index'] === $myPic) {
                    return $this->jsonError('Nomor ' . $phone . ' sudah ada di daftar prospek Anda.');
                }

                return $this->jsonError('Nomor ' . $phone . ' sudah terdaftar dan sedang ditangani oleh sales lain.');
            }

            return $this->jsonError('Nomor sudah ada. Telusuri kontak ' . $phone . ' di menu Prospek.');
        }

        $src      = (int) ($in['src'] ?? 0);
        $pic      = (int) ($in['pic'] ?? 0);
        if ($this->isSales()) {
            $picIndex = $this->getSalesPicIndex();
            if ($picIndex === null) {
                return $this->jsonError('Akun sales Anda belum terhubung ke data Tim Sales. Hubungi Admin atau Superadmin.', 403);
            }
            $pic = $picIndex;
        }
        $mode     = (int) ($in['mode'] ?? 0);
        $budget   = max(0, (int) ($in['budget'] ?? 0));
        $nextDate = $this->fromDayInput($in['next'] ?? null) ?? date('Y-m-d');
        $nextTime = trim((string) ($in['time'] ?? '10:00')) ?: '10:00';
        $note     = trim((string) ($in['note'] ?? ''));
        $today    = date('Y-m-d');

        $db = Database::connect();
        $db->transStart();

        $leadId = $leadModel->insert([
            'name'         => $name,
            'phone'        => $phone,
            'source'       => $src,
            'pic_index'    => $pic,
            'stage'        => 0,
            'created_date' => $today,
            'payment_mode' => $mode,
            'price'        => 0,
            'paid'         => 0,
            'budget'       => $budget,
            'next_date'    => $nextDate,
            'next_action'  => $action,
            'next_time'    => $nextTime,
        ], true);

        $logModel = new LeadLogModel();
        $logModel->insert([
            'lead_id'  => $leadId,
            'log_date' => $today,
            'note'     => 'Prospek baru Â· ' . ($note !== '' ? $note : (self::CHANNELS[$src] ?? 'Meta Ads')),
        ]);

        $db->transComplete();

        if (! $db->transStatus()) {
            return $this->jsonError('Gagal menyimpan prospek ke database.', 500);
        }

        $lead = $leadModel->find($leadId);
        $logs = $logModel->where('lead_id', $leadId)->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'lead' => $this->formatLead($lead, $logs),
        ], 201);
    }

    public function updateLead(int $id): ResponseInterface
    {
        $leadModel = new LeadModel();
        $lead      = $leadModel->find($id);
        if (! $lead) {
            return $this->jsonError('Prospek tidak ditemukan.', 404);
        }

        $in      = $this->input();
        $current = (int) $lead['stage'];
        $s       = isset($in['s']) ? (int) $in['s'] : $current;
        $pic     = isset($in['pic']) ? (int) $in['pic'] : (int) $lead['pic_index'];
        if ($this->isSales()) {
            $picIndex = $this->getSalesPicIndex();
            if ($picIndex === null || (int) $lead['pic_index'] !== $picIndex) {
                return $this->jsonError('Anda hanya dapat mengubah prospek milik Anda sendiri.', 403);
            }
            $pic = $picIndex;
        }
        $note    = trim((string) ($in['note'] ?? ''));
        $action  = trim((string) ($in['action'] ?? ''));
        $next    = $s < 8 ? $this->fromDayInput($in['next'] ?? null) : null;
        $time    = trim((string) ($in['time'] ?? ''));
        $today   = date('Y-m-d');

        if ($note === '' || ($s < 8 && $action === '')) {
            return $this->jsonError('Isi hasil tindak lanjut dan agenda jika masih aktif.');
        }

        $update = [
            'stage'       => $s,
            'pic_index'   => $pic,
            'next_date'   => $next,
            'next_action' => $s < 8 ? $action : null,
            'next_time'   => $s < 8 ? $time : null,
        ];

        if ($s === 4 && empty($lead['visit_date'])) {
            $update['visit_date'] = $today;
        }

        $unitModel = new UnitModel();

        // Transisi dari Negosiasi (5) ke Booking (6)
        if ($s === 6 && $current === 5) {
            $unitCode = trim((string) ($in['unit'] ?? ''));
            $mode     = (int) ($in['mode'] ?? 0);
            $price    = (int) ($in['price'] ?? 0);
            $fee      = (int) ($in['fee'] ?? 0);
            $bank     = trim((string) ($in['bank'] ?? ''));
            $due      = $this->fromDayInput($in['due'] ?? null);

            if ($unitCode === '') {
                return $this->jsonError('Pilih unit tersedia.');
            }
            $unitRow = $unitModel->where('code', $unitCode)->first();
            if (! $unitRow) {
                return $this->jsonError('Unit tidak ditemukan.');
            }
            $occupied = $leadModel
                ->where('unit_code', $unitCode)
                ->whereIn('stage', [6, 7, 8])
                ->where('id !=', $id)
                ->first();
            if ($occupied || ($unitRow['status'] ?? 'Tersedia') !== 'Tersedia') {
                return $this->jsonError('Unit sudah dipilih atau tidak tersedia. Pilih unit lain.');
            }
            if ($fee > $price) {
                return $this->jsonError('Booking fee melebihi harga neto.');
            }
            if ($mode === 0 && $bank === '') {
                return $this->jsonError('Isi bank tujuan.');
            }

            $update['unit_code']    = $unitCode;
            $update['booking_date'] = $today;
            $update['payment_mode'] = $mode;
            $update['price']        = $price;
            $update['paid']         = $fee;
            $update['bank']         = $bank !== '' ? $bank : null;
            $update['loan_status']  = $mode === 0 ? 'Pemberkasan' : null;
            $update['due_date']     = $price > $fee ? $due : null;
        }

        // Pembaruan transaksi aktif (6 / 7) selain batal (10)
        if (in_array($current, [6, 7], true) && $s !== 10) {
            $pay      = max(0, (int) ($in['pay'] ?? 0));
            $newPaid  = (int) $lead['paid'] + $pay;
            $price    = (int) ($update['price'] ?? $lead['price']);
            $mode     = (int) ($update['payment_mode'] ?? $lead['payment_mode']);
            $loan     = isset($in['loan']) && $in['loan'] !== '' ? trim((string) $in['loan']) : ($lead['loan_status'] ?? '');
            $due      = $newPaid < $price ? $this->fromDayInput($in['due'] ?? null) : null;

            if ($newPaid > $price) {
                return $this->jsonError('Penerimaan melebihi sisa transaksi.');
            }
            if ($newPaid < $price && $due === null) {
                return $this->jsonError('Isi jatuh tempo pembayaran berikutnya.');
            }
            if ($s === 7 && $mode === 0 && $loan !== 'Akad') {
                return $this->jsonError('Pilih status Akad setelah proses KPR selesai.');
            }
            if ($s === 7 && $mode === 1 && $newPaid !== $price) {
                return $this->jsonError('Tunai keras perlu lunas sebelum ditandai terjual.');
            }
            if ($s === 8 && $newPaid !== $price) {
                return $this->jsonError('Lunasi seluruh pembayaran sebelum serah terima.');
            }

            $update['paid']        = $newPaid;
            $update['due_date']    = $due;
            $update['loan_status'] = $loan !== '' ? $loan : null;

            if ($s === 7 && $current === 6) {
                $update['sold_date'] = $today;
            }
            if ($s === 8) {
                $update['handover_date'] = $today;
            }
        }

        if ($s === 10) {
            $update['cancel_date'] = $today;
        }

        $db = Database::connect();
        $db->transStart();

        $leadModel->update($id, $update);

        // Sinkronkan status unit di tabel units
        $targetUnit = $update['unit_code'] ?? $lead['unit_code'];
        if (! empty($targetUnit)) {
            $unitStatus = match ($s) {
                6       => 'Booking',
                7       => 'Terjual',
                8       => 'Serah terima',
                10      => 'Tersedia',
                default => null,
            };
            if ($unitStatus !== null) {
                $unitModel->where('code', $targetUnit)->set(['status' => $unitStatus])->update();
            }
        }

        $paidBefore = (int) $lead['paid'];
        $paidAfter  = (int) ($update['paid'] ?? $paidBefore);
        $loanText   = (string) ($update['loan_status'] ?? $lead['loan_status'] ?? '');
        $logParts   = [
            self::STAGES[$s] ?? 'Baru',
            $this->getPicName($pic),
        ];
        if (! empty($targetUnit)) {
            $logParts[] = $targetUnit;
        }
        if ($loanText !== '') {
            $logParts[] = $loanText;
        }
        if ($paidAfter > $paidBefore) {
            $logParts[] = 'Diterima Rp' . number_format($paidAfter - $paidBefore, 0, ',', '.');
        }
        $logParts[] = $note;

        $logModel = new LeadLogModel();
        $logModel->insert([
            'lead_id'  => $id,
            'log_date' => $today,
            'note'     => implode(' Â· ', $logParts),
        ]);

        $db->transComplete();

        if (! $db->transStatus()) {
            return $this->jsonError('Gagal memperbarui prospek.', 500);
        }

        $fresh = $leadModel->find($id);
        $logs  = $logModel->where('lead_id', $id)->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'lead' => $this->formatLead($fresh, $logs),
            'unit' => ! empty($targetUnit) ? $unitModel->where('code', $targetUnit)->first() : null,
        ]);
    }

    public function deleteLead(int $id): ResponseInterface
    {
        if ($denied = $this->forbidSales('Sales tidak memiliki izin untuk menghapus prospek.')) {
            return $denied;
        }

        $leadModel = new LeadModel();
        $lead      = $leadModel->find($id);
        if (! $lead) {
            return $this->jsonError('Prospek tidak ditemukan.', 404);
        }

        $db = Database::connect();
        $db->transStart();

        $freedUnitCode = null;
        if (! empty($lead['unit_code']) && in_array((int) $lead['stage'], [6, 7, 8], true)) {
            $freedUnitCode = (string) $lead['unit_code'];
            (new UnitModel())->where('code', $freedUnitCode)->set(['status' => 'Tersedia'])->update();
        }
        $leadModel->delete($id);

        $db->transComplete();

        return $this->jsonOk([
            'deleted_id' => $id,
            'unit'       => $freedUnitCode !== null ? (new UnitModel())->where('code', $freedUnitCode)->first() : null,
        ]);
    }
}
