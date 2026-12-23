<?php

namespace App\Controllers\Api;

use App\Models\BookingApprovalModel;
use App\Models\BookingModel;
use App\Models\LeadLogModel;
use App\Models\LeadModel;
use App\Models\UnitModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class BookingApi extends BaseApiController
{
    public function listBookings(): ResponseInterface
    {
        $rows = (new BookingModel())->orderBy('id', 'DESC')->findAll();
        if ($this->isSales()) {
            $uid      = (int) $this->currentUser()['id'];
            $picIndex = $this->getSalesPicIndex();
            $rows     = array_values(array_filter(
                $rows,
                static fn (array $b): bool => ($picIndex !== null && (int) $b['pic_index'] === $picIndex)
                    || ((int) ($b['sales_user_id'] ?? 0) === $uid)
            ));
        } elseif ($this->isManager()) {
            $pics = $this->getManagedPicIndices();
            $uids = array_map(static fn (array $u): int => (int) $u['id'], $this->getManagedSalesUsers());
            $rows = array_values(array_filter(
                $rows,
                static fn (array $b): bool => in_array((int) $b['pic_index'], $pics, true)
                    || in_array((int) ($b['sales_user_id'] ?? 0), $uids, true)
            ));
        }

        $ids = array_map(static fn (array $b): int => (int) $b['id'], $rows);
        $apprs = $ids === [] ? [] : (new BookingApprovalModel())->whereIn('booking_id', $ids)->orderBy('id', 'ASC')->findAll();
        $byBook = [];
        foreach ($apprs as $a) {
            $byBook[(int) $a['booking_id']][] = $a;
        }
        foreach ($rows as &$b) {
            $b['approvals'] = $byBook[(int) $b['id']] ?? [];
        }
        unset($b);

        return $this->jsonOk(['bookings' => $rows]);
    }

    public function createBooking(): ResponseInterface
    {
        if ($denied = $this->requireApiRoles(['Superadmin', 'Admin', 'Sales'])) {
            return $denied;
        }

        $in       = $this->input();
        $leadId   = (int) ($in['lead_id'] ?? 0);
        $unitCode = strtoupper(trim((string) ($in['unit_code'] ?? '')));
        $term     = trim((string) ($in['payment_term'] ?? ''));
        $price    = max(0, (int) ($in['price'] ?? 0));
        $fee      = max(0, (int) ($in['booking_fee'] ?? 0));
        $bank     = trim((string) ($in['bank_name'] ?? ''));
        $ktp      = trim((string) ($in['ktp_no'] ?? ''));
        $npwp     = trim((string) ($in['npwp_no'] ?? ''));
        $email    = strtolower(trim((string) ($in['email'] ?? '')));

        if ($leadId <= 0 || $unitCode === '' || $term === '' || $price <= 0) {
            return $this->jsonError('Customer, unit, payment term, dan harga unit wajib diisi.');
        }

        $settings = $this->getSettingsMap();
        if (! in_array($term, $settings['payment_terms'], true) && ! in_array($this->currentRole(), ['Superadmin', 'Admin'], true)) {
            return $this->jsonError('Payment term harus dipilih dari daftar resmi.');
        }

        $leadModel = new LeadModel();
        $lead      = $leadModel->find($leadId);
        if (! $lead) {
            return $this->jsonError('Customer tidak ditemukan.', 404);
        }

        $user = $this->currentUser();
        if ($this->isSales()) {
            $myPic = $this->getSalesPicIndex();
            $isOwn = ($myPic !== null && (int) $lead['pic_index'] === $myPic)
                || ((int) ($lead['sales_user_id'] ?? 0) === (int) $user['id']);
            if (! $isOwn) {
                return $this->jsonError('Anda hanya dapat mengajukan booking untuk customer milik Anda sendiri.', 403);
            }
        }

        $unitModel = new UnitModel();
        $unitRow   = $unitModel->where('code', $unitCode)->first();
        if (! $unitRow) {
            return $this->jsonError('Unit tidak ditemukan.', 404);
        }

        $bookModel = new BookingModel();
        $activeBook = $bookModel
            ->where('unit_code', $unitCode)
            ->whereIn('approval_status', ['Pending', 'Won'])
            ->first();
        $activeLead = $leadModel
            ->where('unit_code', $unitCode)
            ->whereIn('stage', [6, 7, 8])
            ->first();
        if ($activeBook || $activeLead || ($unitRow['status'] ?? 'Tersedia') !== 'Tersedia') {
            return $this->jsonError('Unit ' . $unitCode . ' sudah tidak Available. Pilih unit lain.');
        }

        // Nama deal terkunci mengikuti payment term, hanya Admin/Superadmin yang boleh ubah
        $customDealName = trim((string) ($in['deal_name'] ?? ''));
        $dealName       = ($customDealName !== '' && in_array($this->currentRole(), ['Superadmin', 'Admin'], true))
            ? $customDealName
            : $term;

        // Pakai ulang KTP/NPWP/Email dari customer jika tidak diisi ulang
        $finalKtp   = $ktp !== '' ? $ktp : (string) ($lead['ktp_no'] ?? '');
        $finalNpwp  = $npwp !== '' ? $npwp : (string) ($lead['npwp_no'] ?? '');
        $finalEmail = $email !== '' ? $email : (string) ($lead['email'] ?? '');

        $now    = date('Y-m-d H:i:s');
        $prefix = 'BK-' . date('ym') . '-';
        $count  = $bookModel->like('booking_code', $prefix, 'after')->countAllResults();
        $code   = $prefix . str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
        while ($bookModel->where('booking_code', $code)->first()) {
            $count++;
            $code = $prefix . str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
        }

        $db = Database::connect();
        $db->transStart();

        $bookingId = $bookModel->insert([
            'booking_code'         => $code,
            'lead_id'              => $leadId,
            'sales_user_id'        => $lead['sales_user_id'] ?? ($this->isSales() ? $user['id'] : null),
            'pic_index'            => (int) $lead['pic_index'],
            'unit_code'            => $unitCode,
            'payment_term'         => $term,
            'deal_name'            => $dealName,
            'price'                => $price,
            'booking_fee'          => $fee > 0 ? $fee : (int) $settings['default_booking_fee_rp'],
            'paid_amount'          => $fee,
            'bank_name'            => $bank !== '' ? $bank : null,
            'loan_status'          => str_contains(strtolower($term), 'kpr') ? 'Pemberkasan' : null,
            'due_date'             => date('Y-m-d', strtotime('+7 days')),
            'ktp_no'               => $finalKtp !== '' ? $finalKtp : null,
            'npwp_no'              => $finalNpwp !== '' ? $finalNpwp : null,
            'email'                => $finalEmail !== '' ? $finalEmail : null,
            'approval_stage'       => 1,
            'approval_status'      => 'Pending',
            'deal_stage'           => 'Pending Approval',
            'closing_fee_snapshot' => 0,
            'won_bonus_snapshot'   => 0,
            'ppn_rate_snapshot'    => (float) $settings['ppn_rate_percent'],
            'submitted_at'         => $now,
            'stage_updated_at'     => $now,
        ], true);

        (new BookingApprovalModel())->insert([
            'booking_id'       => $bookingId,
            'stage_no'         => 0,
            'stage_label'      => 'Submit',
            'decision'         => 'Submitted',
            'approver_user_id' => $user['id'],
            'approver_name'    => $user['name'],
            'note'             => 'Pengajuan booking unit ' . $unitCode . ' (' . $term . ')',
            'decided_at'       => $now,
        ]);

        $unitModel->where('code', $unitCode)->set(['status' => 'Pending Booking'])->update();

        $leadUpdate = ['last_activity_at' => $now, 'lead_temp' => 'Hot'];
        if ((int) $lead['stage'] < 5) {
            $leadUpdate['stage'] = 5;
        }
        if ($finalKtp !== '') {
            $leadUpdate['ktp_no'] = $finalKtp;
        }
        if ($finalNpwp !== '') {
            $leadUpdate['npwp_no'] = $finalNpwp;
        }
        if ($finalEmail !== '') {
            $leadUpdate['email'] = $finalEmail;
        }
        $leadModel->update($leadId, $leadUpdate);

        (new LeadLogModel())->insert([
            'lead_id'       => $leadId,
            'log_date'      => date('Y-m-d'),
            'log_type'      => 'booking',
            'actor_user_id' => $user['id'],
            'actor_name'    => $user['name'],
            'note'          => 'Submit Booking ' . $code . ' · Unit ' . $unitCode . ' · ' . $term . ' · Rp' . number_format($price, 0, ',', '.'),
        ]);

        $db->transComplete();

        $fresh = $bookModel->find($bookingId);
        $fresh['approvals'] = (new BookingApprovalModel())->where('booking_id', $bookingId)->orderBy('id', 'ASC')->findAll();
        $freshLead = $leadModel->find($leadId);
        $logs      = (new LeadLogModel())->where('lead_id', $leadId)->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'booking' => $fresh,
            'unit'    => $unitModel->where('code', $unitCode)->first(),
            'lead'    => $this->formatLead($freshLead, $logs),
        ], 201);
    }

    public function decideApproval(int $id): ResponseInterface
    {
        if ($denied = $this->requireApiRoles(['Superadmin', 'Approver'], 'Hanya Approver (GM/CMO/Management) atau Superadmin yang dapat memproses approval.')) {
            return $denied;
        }

        $bookModel = new BookingModel();
        $booking   = $bookModel->find($id);
        if (! $booking) {
            return $this->jsonError('Data booking tidak ditemukan.', 404);
        }
        if (($booking['approval_status'] ?? '') !== 'Pending') {
            return $this->jsonError('Pengajuan booking ini sudah selesai diproses.');
        }

        $stage = (int) $booking['approval_stage'];
        if (! $this->isSuperadmin() && $this->approverStage() !== $stage) {
            $need = self::APPROVER_LABELS[$stage] ?? ('Tahap ' . $stage);

            return $this->jsonError('Booking ini sedang menunggu persetujuan ' . $need . ' (Tahap ' . $stage . ').', 403);
        }

        $in       = $this->input();
        $decision = strtolower(trim((string) ($in['decision'] ?? '')));
        $note     = trim((string) ($in['note'] ?? ''));

        if (! in_array($decision, ['approve', 'reject'], true)) {
            return $this->jsonError('Keputusan harus approve atau reject.');
        }
        if ($decision === 'reject' && $note === '') {
            return $this->jsonError('Catatan wajib diisi saat menolak (reject) pengajuan booking.');
        }

        $user       = $this->currentUser();
        $stageLabel = self::APPROVER_LABELS[$stage] ?? ('Tahap ' . $stage);
        $now        = date('Y-m-d H:i:s');
        $today      = date('Y-m-d');
        $unitModel  = new UnitModel();
        $leadModel  = new LeadModel();

        $db = Database::connect();
        $db->transStart();

        (new BookingApprovalModel())->insert([
            'booking_id'       => $id,
            'stage_no'         => $stage,
            'stage_label'      => $stageLabel,
            'decision'         => $decision === 'approve' ? 'Approved' : 'Rejected',
            'approver_user_id' => $user['id'],
            'approver_name'    => $user['name'],
            'note'             => $note !== '' ? $note : 'Disetujui oleh ' . $stageLabel,
            'decided_at'       => $now,
        ]);

        if ($decision === 'reject') {
            $bookModel->update($id, [
                'approval_status'  => 'Rejected',
                'deal_stage'       => 'Rejected',
                'rejected_at'      => $now,
                'stage_updated_at' => $now,
            ]);
            $unitModel->where('code', $booking['unit_code'])->set(['status' => 'Tersedia'])->update();
            $logText = 'Booking ' . $booking['booking_code'] . ' DITOLAK di Tahap ' . $stage . ' (' . $stageLabel . ') · ' . $note . ' · Unit ' . $booking['unit_code'] . ' kembali Available.';
        } elseif ($stage < 3) {
            $nextStage = $stage + 1;
            $bookModel->update($id, [
                'approval_stage'   => $nextStage,
                'stage_updated_at' => $now,
            ]);
            $nextLabel = self::APPROVER_LABELS[$nextStage] ?? ('Tahap ' . $nextStage);
            $logText   = 'Booking ' . $booking['booking_code'] . ' disetujui ' . $stageLabel . ' · lanjut ke ' . $nextLabel . ($note !== '' ? ' · ' . $note : '');
        } else {
            // Tahap 3 (Management) Final -> WON!
            $comm = $this->calculateCommission((int) $booking['price']);
            $bookModel->update($id, [
                'approval_stage'       => 4,
                'approval_status'      => 'Won',
                'deal_stage'           => 'Booked',
                'closing_fee_snapshot' => $comm['closing_fee'],
                'won_bonus_snapshot'   => $comm['won_bonus'],
                'ppn_rate_snapshot'    => $comm['ppn_rate'],
                'won_at'               => $now,
                'stage_updated_at'     => $now,
            ]);
            $unitModel->where('code', $booking['unit_code'])->set(['status' => 'Booking'])->update();

            $lead = $leadModel->find((int) $booking['lead_id']);
            if ($lead) {
                $leadModel->update((int) $lead['id'], [
                    'stage'            => max((int) $lead['stage'], 6),
                    'booking_date'     => $lead['booking_date'] ?: $today,
                    'sold_date'        => $lead['sold_date'] ?: $today,
                    'unit_code'        => $booking['unit_code'],
                    'price'            => (int) $booking['price'],
                    'paid'             => max((int) $lead['paid'], (int) $booking['paid_amount']),
                    'last_activity_at' => $now,
                ]);
            }
            $logText = 'Booking ' . $booking['booking_code'] . ' WON (Disetujui Management) · Unit ' . $booking['unit_code'] . ' · Komisi Rp' . number_format($comm['total'], 0, ',', '.');
        }

        (new LeadLogModel())->insert([
            'lead_id'       => (int) $booking['lead_id'],
            'log_date'      => $today,
            'log_type'      => 'approval',
            'actor_user_id' => $user['id'],
            'actor_name'    => $user['name'],
            'note'          => $logText,
        ]);

        $db->transComplete();

        $fresh = $bookModel->find($id);
        $fresh['approvals'] = (new BookingApprovalModel())->where('booking_id', $id)->orderBy('id', 'ASC')->findAll();
        $freshLead = $leadModel->find((int) $booking['lead_id']);
        $logs      = (new LeadLogModel())->where('lead_id', (int) $booking['lead_id'])->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'booking' => $fresh,
            'unit'    => $unitModel->where('code', $booking['unit_code'])->first(),
            'lead'    => $freshLead ? $this->formatLead($freshLead, $logs) : null,
        ]);
    }

    public function updateBookingDeal(int $id): ResponseInterface
    {
        if ($denied = $this->requireApiRoles(['Superadmin', 'Admin'], 'Hanya Admin atau Superadmin yang dapat mengubah nama deal atau progres pembayaran/KPR.')) {
            return $denied;
        }

        $bookModel = new BookingModel();
        $booking   = $bookModel->find($id);
        if (! $booking) {
            return $this->jsonError('Booking tidak ditemukan.', 404);
        }
        $apprStatus = strtolower((string) ($booking['approval_status'] ?? ''));
        $curStage   = (string) ($booking['deal_stage'] ?? '');
        if ($apprStatus === 'rejected') {
            return $this->jsonError('Booking yang sudah ditolak tidak dapat diedit lagi.');
        }
        if ($apprStatus === 'cancelled') {
            return $this->jsonError('Booking yang sudah dibatalkan tidak dapat diedit lagi.');
        }
        if ($apprStatus === 'pending') {
            return $this->jsonError('Booking masih Pending Approval. Gunakan alur Approve/Reject.');
        }
        if ($apprStatus === 'won' && in_array($curStage, ['Sold', 'Handover'], true)) {
            return $this->jsonError('Booking yang sudah Sold atau BAST tidak dapat diedit lagi.');
        }

        $in      = $this->input();
        $update  = [];
        $unitMod = new UnitModel();

        if (isset($in['deal_name']) && trim((string) $in['deal_name']) !== '') {
            $update['deal_name'] = trim((string) $in['deal_name']);
        }
        if (isset($in['payment_term']) && trim((string) $in['payment_term']) !== '') {
            $update['payment_term'] = trim((string) $in['payment_term']);
        }
        if (isset($in['add_paid'])) {
            $newPaid = (int) $booking['paid_amount'] + max(0, (int) $in['add_paid']);
            if ($newPaid > (int) $booking['price']) {
                return $this->jsonError('Total pembayaran melebihi harga unit.');
            }
            $update['paid_amount'] = $newPaid;
        }
        if (array_key_exists('bank_name', $in)) {
            $update['bank_name'] = trim((string) $in['bank_name']) ?: null;
        }
        if (array_key_exists('loan_status', $in)) {
            $update['loan_status'] = trim((string) $in['loan_status']) ?: null;
        }
        if (array_key_exists('due_date', $in)) {
            $update['due_date'] = $this->fromDayInput($in['due_date']);
        }
        if (isset($in['deal_stage']) && in_array($in['deal_stage'], ['Booked', 'Sold', 'Handover', 'Cancelled'], true)) {
            $ds = (string) $in['deal_stage'];
            $update['deal_stage'] = $ds;
            if ($ds === 'Cancelled') {
                $update['approval_status'] = 'Cancelled';
                $unitMod->where('code', $booking['unit_code'])->set(['status' => 'Tersedia'])->update();
            } else {
                $uStatus = match ($ds) { 'Sold' => 'Terjual', 'Handover' => 'Serah terima', default => 'Booking' };
                $unitMod->where('code', $booking['unit_code'])->set(['status' => $uStatus])->update();
            }
        }

        if ($update !== []) {
            $bookModel->update($id, $update);
            // Sinkronkan pembayaran / tahap transaksi ke tabel leads
            $leadModel = new LeadModel();
            $leadRow   = $leadModel->find((int) $booking['lead_id']);
            if ($leadRow) {
                $leadUp = [];
                if (isset($update['paid_amount'])) {
                    $leadUp['paid'] = max((int) $leadRow['paid'], (int) $update['paid_amount']);
                }
                if (isset($update['deal_stage'])) {
                    if ($update['deal_stage'] === 'Sold') {
                        $leadUp['stage']     = max((int) $leadRow['stage'], 7);
                        $leadUp['sold_date'] = $leadRow['sold_date'] ?: date('Y-m-d');
                    } elseif ($update['deal_stage'] === 'Handover') {
                        $leadUp['stage']         = 8;
                        $leadUp['handover_date'] = $leadRow['handover_date'] ?: date('Y-m-d');
                    } elseif ($update['deal_stage'] === 'Cancelled') {
                        $leadUp['stage']       = 10;
                        $leadUp['cancel_date'] = date('Y-m-d');
                    }
                }
                if ($leadUp !== []) {
                    $leadModel->update((int) $leadRow['id'], $leadUp);
                }
            }
        }

        $fresh = $bookModel->find($id);
        $fresh['approvals'] = (new BookingApprovalModel())->where('booking_id', $id)->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'booking' => $fresh,
            'unit'    => $unitMod->where('code', $booking['unit_code'])->first(),
        ]);
    }
}
