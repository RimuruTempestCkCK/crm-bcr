<?php

namespace App\Controllers\Api;

use App\Models\LeadLockLogModel;
use App\Models\LeadLogModel;
use App\Models\LeadModel;
use App\Models\UnitModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class LeadApi extends BaseApiController
{
    public function listLeads(): ResponseInterface
    {
        return (new CrmApi())->bootstrap();
    }

    public function checkPhone(): ResponseInterface
    {
        $raw   = (string) ($this->request->getGet('phone') ?? '');
        $phone = preg_replace('/[\s()+\-]/', '', $raw);
        $phone = preg_replace('/^0/', '62', (string) $phone);

        if (! preg_match('/^628\d{7,12}$/', (string) $phone)) {
            return $this->jsonOk(['exists' => false, 'normalized' => $phone]);
        }

        $lead = (new LeadModel())->where('phone', $phone)->first();
        if (! $lead) {
            return $this->jsonOk(['exists' => false, 'normalized' => $phone]);
        }

        $ownerName = $this->getPicName((int) $lead['pic_index']);
        $teamLabel = '';
        if (! empty($lead['sales_user_id'])) {
            $su = (new UserModel())->select('name, manager_id')->find((int) $lead['sales_user_id']);
            if ($su) {
                $ownerName = $su['name'];
                if (! empty($su['manager_id'])) {
                    $mgr = (new UserModel())->select('name, team_label')->find((int) $su['manager_id']);
                    $teamLabel = $mgr ? ($mgr['team_label'] ?: ('Tim ' . $mgr['name'])) : '';
                }
            }
        }

        $user     = $this->currentUser();
        $isLocked = (int) ($lead['is_locked'] ?? 1) === 1;
        $myPic    = $this->isSales() ? $this->getSalesPicIndex() : null;
        $isOwn    = $this->isSales() && (($myPic !== null && (int) $lead['pic_index'] === $myPic) || ((int) ($lead['sales_user_id'] ?? 0) === (int) $user['id']));

        // Catat percobaan input duplikat oleh Sales lain (maks 1x per hari per lead+user)
        if ($this->isSales() && $isLocked && ! $isOwn) {
            $lockModel = new LeadLockLogModel();
            $todayStr  = date('Y-m-d');
            $already   = $lockModel
                ->where('lead_id', (int) $lead['id'])
                ->where('event_type', 'duplicate_attempt')
                ->where('attempted_by_name', $user['name'])
                ->like('created_at', $todayStr, 'after')
                ->first();
            if (! $already) {
                $lockModel->insert([
                    'lead_id'           => (int) $lead['id'],
                    'event_type'        => 'duplicate_attempt',
                    'from_sales_name'   => $ownerName,
                    'attempted_by_name' => $user['name'],
                    'reason'            => 'Percobaan input nomor HP yang sudah terkunci',
                    'created_at'        => date('Y-m-d H:i:s'),
                ]);
            }
        }

        return $this->jsonOk([
            'exists'       => true,
            'lead_id'      => (int) $lead['id'],
            'lead_name'    => $lead['name'],
            'is_locked'    => $isLocked,
            'is_own'       => $isOwn,
            'can_claim'    => ! $isLocked && $this->isSales(),
            'owner_name'   => $ownerName,
            'team_label'   => $teamLabel,
            'locked_since' => substr((string) ($lead['locked_at'] ?? $lead['created_date']), 0, 10),
        ]);
    }

    public function createLead(): ResponseInterface
    {
        if ($denied = $this->requireApiRoles(['Superadmin', 'Admin', 'Sales'])) {
            return $denied;
        }

        $in     = $this->input();
        $name   = trim((string) ($in['name'] ?? ''));
        $action = trim((string) ($in['action'] ?? 'Follow-up awal')) ?: 'Follow-up awal';
        $phone  = preg_replace('/[\s()+\-]/', '', (string) ($in['phone'] ?? ''));
        $phone  = preg_replace('/^0/', '62', (string) $phone);

        if (! preg_match('/^628\d{7,12}$/', (string) $phone)) {
            return $this->jsonError('Isi nomor seluler dengan awalan 08 atau +628.');
        }
        if ($name === '') {
            return $this->jsonError('Nama customer wajib diisi.');
        }

        $leadModel = new LeadModel();
        $existing  = $leadModel->where('phone', $phone)->first();
        $user      = $this->currentUser();
        if ($existing) {
            $ownerName = $this->getPicName((int) $existing['pic_index']);
            if ($this->isSales()) {
                (new LeadLockLogModel())->insert([
                    'lead_id'           => (int) $existing['id'],
                    'event_type'        => 'duplicate_attempt',
                    'from_sales_name'   => $ownerName,
                    'attempted_by_name' => $user['name'],
                    'reason'            => 'Submit nomor HP duplikat',
                    'created_at'        => date('Y-m-d H:i:s'),
                ]);

                return $this->jsonError('Nomor sudah terdaftar dan terkunci ke ' . $ownerName . '. Kamu tidak bisa mengambil alih customer ini.');
            }

            return $this->jsonError('Nomor sudah ada (' . $phone . '), terkunci ke ' . $ownerName . '.');
        }

        $src         = (int) ($in['src'] ?? 0);
        $pic         = (int) ($in['pic'] ?? 0);
        $salesUserId = null;

        if ($this->isSales()) {
            $picIndex = $this->getSalesPicIndex();
            if ($picIndex === null) {
                return $this->jsonError('Akun sales Anda belum terhubung ke data Tim Sales. Hubungi Admin atau Superadmin.', 403);
            }
            $pic         = $picIndex;
            $salesUserId = (int) $user['id'];
        } else {
            $picName = $this->getPicName($pic);
            $su      = (new UserModel())->where('role', 'Sales')->where('name', $picName)->first();
            $salesUserId = $su ? (int) $su['id'] : null;
        }

        $mode     = (int) ($in['mode'] ?? 0);
        $budget   = max(0, (int) ($in['budget'] ?? 0));
        $nextDate = $this->fromDayInput($in['next'] ?? null) ?? date('Y-m-d');
        $nextTime = trim((string) ($in['time'] ?? '10:00')) ?: '10:00';
        $note     = trim((string) ($in['note'] ?? ''));
        $today    = date('Y-m-d');
        $now      = date('Y-m-d H:i:s');
        $sources  = $this->getSettingsMap()['data_sources'];
        $srcLabel = $sources[$src] ?? (self::CHANNELS[$src] ?? 'Ads');

        $db = Database::connect();
        $db->transStart();

        $leadId = $leadModel->insert([
            'name'             => $name,
            'phone'            => $phone,
            'source'           => $src,
            'pic_index'        => $pic,
            'sales_user_id'    => $salesUserId,
            'is_locked'        => 1,
            'locked_at'        => $now,
            'last_activity_at' => $now,
            'lead_temp'        => 'Cold',
            'stage'            => 0,
            'created_date'     => $today,
            'payment_mode'     => $mode,
            'price'            => 0,
            'paid'             => 0,
            'budget'           => $budget,
            'next_date'        => $nextDate,
            'next_action'      => $action,
            'next_time'        => $nextTime,
        ], true);

        (new LeadLogModel())->insert([
            'lead_id'       => $leadId,
            'log_date'      => $today,
            'log_type'      => 'input',
            'temp_after'    => 'Cold',
            'actor_user_id' => $user['id'],
            'actor_name'    => $user['name'],
            'note'          => 'Customer diinput · ' . $srcLabel . ($note !== '' ? ' · ' . $note : ''),
        ]);

        $db->transComplete();

        $lead = $leadModel->find($leadId);
        $logs = (new LeadLogModel())->where('lead_id', $leadId)->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk(['lead' => $this->formatLead($lead, $logs)], 201);
    }

    public function addFollowup(int $id): ResponseInterface
    {
        if ($denied = $this->requireApiRoles(['Superadmin', 'Admin', 'Sales'])) {
            return $denied;
        }

        $leadModel = new LeadModel();
        $lead      = $leadModel->find($id);
        if (! $lead) {
            return $this->jsonError('Customer tidak ditemukan.', 404);
        }

        $user = $this->currentUser();
        if ($this->isSales()) {
            $myPic = $this->getSalesPicIndex();
            $isOwn = ($myPic !== null && (int) $lead['pic_index'] === $myPic)
                || ((int) ($lead['sales_user_id'] ?? 0) === (int) $user['id']);
            if (! $isOwn) {
                return $this->jsonError('Anda hanya dapat mencatat follow-up customer milik Anda sendiri.', 403);
            }
        }

        $in      = $this->input();
        $newTemp = trim((string) ($in['lead_temp'] ?? ($lead['lead_temp'] ?: 'Cold')));
        if (! in_array($newTemp, ['Cold', 'Warm', 'Hot'], true)) {
            $newTemp = 'Cold';
        }
        $note = trim((string) ($in['note'] ?? ''));
        if ($note === '') {
            return $this->jsonError('Catatan follow-up wajib diisi.');
        }

        $oldTemp    = (string) ($lead['lead_temp'] ?: 'Cold');
        $attachment = $this->handleImageUpload('attachment');
        $now        = date('Y-m-d H:i:s');
        $nextStage  = (int) $lead['stage'];
        if ($nextStage === 0) {
            $nextStage = 1;
        }
        if ($newTemp === 'Hot' && $nextStage < 2) {
            $nextStage = 2;
        }

        $leadModel->update($id, [
            'lead_temp'        => $newTemp,
            'stage'            => $nextStage,
            'last_activity_at' => $now,
        ]);

        $prefix = $oldTemp !== $newTemp ? 'Follow-up · ' . $oldTemp . ' → ' . $newTemp . ' · ' : 'Follow-up (' . $newTemp . ') · ';
        (new LeadLogModel())->insert([
            'lead_id'        => $id,
            'log_date'       => date('Y-m-d'),
            'log_type'       => 'followup',
            'temp_before'    => $oldTemp,
            'temp_after'     => $newTemp,
            'actor_user_id'  => $user['id'],
            'actor_name'     => $user['name'],
            'attachment_url' => $attachment,
            'note'           => $prefix . $note,
        ]);

        $fresh = $leadModel->find($id);
        $logs  = (new LeadLogModel())->where('lead_id', $id)->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk(['lead' => $this->formatLead($fresh, $logs)]);
    }

    public function manageOwnership(int $id): ResponseInterface
    {
        $leadModel = new LeadModel();
        $lead      = $leadModel->find($id);
        if (! $lead) {
            return $this->jsonError('Customer tidak ditemukan.', 404);
        }

        $in     = $this->input();
        $action = strtolower(trim((string) ($in['action'] ?? '')));
        $reason = trim((string) ($in['reason'] ?? ''));
        $user   = $this->currentUser();
        $now    = date('Y-m-d H:i:s');
        $oldPic = $this->getPicName((int) $lead['pic_index']);

        if ($action === 'claim') {
            if (! $this->isSales()) {
                return $this->jsonError('Aksi klaim hanya untuk Sales.', 403);
            }
            if ((int) ($lead['is_locked'] ?? 1) === 1) {
                return $this->jsonError('Customer masih terkunci ke Sales lain.', 403);
            }
            $myPic = $this->getSalesPicIndex();
            if ($myPic === null) {
                return $this->jsonError('Akun sales Anda belum terhubung ke Tim Sales.', 403);
            }

            $leadModel->update($id, [
                'is_locked'        => 1,
                'pic_index'        => $myPic,
                'sales_user_id'    => (int) $user['id'],
                'locked_at'        => $now,
                'last_activity_at' => $now,
            ]);
            (new LeadLockLogModel())->insert([
                'lead_id'           => $id,
                'event_type'        => 'claim',
                'from_sales_name'   => 'Terbuka (Unlocked)',
                'to_sales_name'     => $user['name'],
                'attempted_by_name' => $user['name'],
                'reason'            => 'Diambil dari daftar lead terbuka',
                'created_at'        => $now,
            ]);
        } else {
            if ($denied = $this->requireApiRoles(['Superadmin', 'Admin'], 'Hanya Admin atau Superadmin yang dapat membuka lock atau memindahkan ownership lead.')) {
                return $denied;
            }
            if (! in_array($action, ['unlock', 'transfer'], true)) {
                return $this->jsonError('Tindakan harus unlock atau transfer.');
            }
            if ($reason === '') {
                return $this->jsonError('Alasan wajib diisi dan dicatat di audit trail.');
            }

            if ($action === 'unlock') {
                $leadModel->update($id, [
                    'is_locked'     => 0,
                    'sales_user_id' => null,
                ]);
                $toName = 'Terbuka (Tanpa pemilik)';
                $logMsg = 'Admin membuka lock lead · Pemilik lama: ' . $oldPic . ' · Alasan: ' . $reason;
            } else {
                $targetPic = (int) ($in['pic_index'] ?? -1);
                if ($targetPic < 0) {
                    return $this->jsonError('Pilih Sales tujuan.');
                }
                $toName = $this->getPicName($targetPic);
                $su     = (new UserModel())->where('role', 'Sales')->where('name', $toName)->first();
                $leadModel->update($id, [
                    'is_locked'        => 1,
                    'pic_index'        => $targetPic,
                    'sales_user_id'    => $su ? (int) $su['id'] : null,
                    'locked_at'        => $now,
                    'last_activity_at' => $now,
                ]);
                $logMsg = 'Ownership dipindahkan: ' . $oldPic . ' → ' . $toName . ' · Alasan: ' . $reason;
            }

            (new LeadLockLogModel())->insert([
                'lead_id'           => $id,
                'event_type'        => $action,
                'from_sales_name'   => $oldPic,
                'to_sales_name'     => $toName,
                'attempted_by_name' => $user['name'],
                'reason'            => $reason,
                'created_at'        => $now,
            ]);
            (new LeadLogModel())->insert([
                'lead_id'       => $id,
                'log_date'      => date('Y-m-d'),
                'log_type'      => $action,
                'actor_user_id' => $user['id'],
                'actor_name'    => $user['name'],
                'note'          => $logMsg,
            ]);
        }

        $fresh = $leadModel->find($id);
        $logs  = (new LeadLogModel())->where('lead_id', $id)->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'lead'     => $this->formatLead($fresh, $logs),
            'lockLogs' => (new LeadLockLogModel())->orderBy('id', 'DESC')->findAll(200),
        ]);
    }

    public function updateLead(int $id): ResponseInterface
    {
        if ($denied = $this->requireApiRoles(['Superadmin', 'Admin', 'Sales'])) {
            return $denied;
        }
        $leadModel = new LeadModel();
        $lead      = $leadModel->find($id);
        if (! $lead) {
            return $this->jsonError('Prospek tidak ditemukan.', 404);
        }

        $in      = $this->input();
        $current = (int) $lead['stage'];
        $s       = isset($in['s']) ? (int) $in['s'] : $current;
        $pic     = isset($in['pic']) ? (int) $in['pic'] : (int) $lead['pic_index'];
        $user    = $this->currentUser();
        if ($this->isSales()) {
            $picIndex = $this->getSalesPicIndex();
            if ($picIndex === null || (int) $lead['pic_index'] !== $picIndex) {
                return $this->jsonError('Anda hanya dapat mengubah prospek milik Anda sendiri.', 403);
            }
            $pic = $picIndex;
        }

        $note   = trim((string) ($in['note'] ?? ''));
        $action = trim((string) ($in['action'] ?? ''));
        $next   = $s < 8 ? $this->fromDayInput($in['next'] ?? null) : null;
        $time   = trim((string) ($in['time'] ?? ''));
        $today  = date('Y-m-d');
        $now    = date('Y-m-d H:i:s');

        if ($note === '' || ($s < 8 && $action === '')) {
            return $this->jsonError('Isi hasil tindak lanjut dan agenda jika masih aktif.');
        }

        $update = [
            'stage'            => $s,
            'pic_index'        => $pic,
            'next_date'        => $next,
            'next_action'      => $s < 8 ? $action : null,
            'next_time'        => $s < 8 ? $time : null,
            'last_activity_at' => $now,
        ];
        if ($s === 4 && empty($lead['visit_date'])) {
            $update['visit_date'] = $today;
        }
        if ($s === 10) {
            $update['cancel_date'] = $today;
        }

        $unitModel = new UnitModel();
        $leadModel->update($id, $update);
        if (! empty($lead['unit_code']) && $s === 10) {
            $unitModel->where('code', $lead['unit_code'])->set(['status' => 'Tersedia'])->update();
        }

        (new LeadLogModel())->insert([
            'lead_id'       => $id,
            'log_date'      => $today,
            'log_type'      => 'followup',
            'actor_user_id' => $user['id'],
            'actor_name'    => $user['name'],
            'note'          => (self::STAGES[$s] ?? 'Baru') . ' · ' . $this->getPicName($pic) . ' · ' . $note,
        ]);

        $fresh = $leadModel->find($id);
        $logs  = (new LeadLogModel())->where('lead_id', $id)->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'lead' => $this->formatLead($fresh, $logs),
            'unit' => ! empty($lead['unit_code']) ? $unitModel->where('code', $lead['unit_code'])->first() : null,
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
        $hasActiveBooking = (new \App\Models\BookingModel())
            ->where('lead_id', $id)
            ->whereIn('approval_status', ['Pending', 'Won'])
            ->first();
        if ($hasActiveBooking || in_array((int) ($lead['stage'] ?? 0), [6, 7, 8], true)) {
            return $this->jsonError('Customer yang sudah memiliki booking/transaksi aktif atau Sold tidak dapat dihapus.');
        }
        $freed = null;
        if (! empty($lead['unit_code']) && in_array((int) $lead['stage'], [6, 7, 8], true)) {
            $freed = (string) $lead['unit_code'];
            (new UnitModel())->where('code', $freed)->set(['status' => 'Tersedia'])->update();
        }
        $leadModel->delete($id);

        return $this->jsonOk([
            'deleted_id' => $id,
            'unit'       => $freed !== null ? (new UnitModel())->where('code', $freed)->first() : null,
        ]);
    }
}
