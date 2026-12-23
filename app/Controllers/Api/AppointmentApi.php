<?php

namespace App\Controllers\Api;

use App\Models\AppointmentModel;
use App\Models\LeadLogModel;
use App\Models\LeadModel;
use CodeIgniter\HTTP\ResponseInterface;

class AppointmentApi extends BaseApiController
{
    public function listAppointments(): ResponseInterface
    {
        $model = new AppointmentModel();
        $rows  = $model->orderBy('scheduled_date', 'ASC')->orderBy('scheduled_time', 'ASC')->findAll();

        if ($this->isSales()) {
            $uid      = (int) $this->currentUser()['id'];
            $picIndex = $this->getSalesPicIndex();
            $rows     = array_values(array_filter(
                $rows,
                static fn (array $a): bool => ($picIndex !== null && (int) $a['pic_index'] === $picIndex)
                    || ((int) ($a['sales_user_id'] ?? 0) === $uid)
            ));
        } elseif ($this->isManager()) {
            $pics = $this->getManagedPicIndices();
            $uids = array_map(static fn (array $u): int => (int) $u['id'], $this->getManagedSalesUsers());
            $rows = array_values(array_filter(
                $rows,
                static fn (array $a): bool => in_array((int) $a['pic_index'], $pics, true)
                    || in_array((int) ($a['sales_user_id'] ?? 0), $uids, true)
            ));
        }

        return $this->jsonOk(['appointments' => $rows]);
    }

    public function createAppointment(): ResponseInterface
    {
        if ($denied = $this->requireApiRoles(['Superadmin', 'Admin', 'Sales'])) {
            return $denied;
        }

        $in       = $this->input();
        $leadId   = (int) ($in['lead_id'] ?? 0);
        $date     = $this->fromDayInput($in['scheduled_date'] ?? null);
        $time     = trim((string) ($in['scheduled_time'] ?? '10:00')) ?: '10:00';
        $location = trim((string) ($in['location'] ?? 'Marketing Gallery')) ?: 'Marketing Gallery';

        if ($leadId <= 0 || ! $date) {
            return $this->jsonError('Pilih customer dan tanggal appointment.');
        }
        if ($date < date('Y-m-d')) {
            return $this->jsonError('Tanggal jadwal tidak boleh di masa lalu.');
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
                return $this->jsonError('Anda hanya dapat membuat appointment untuk customer milik Anda sendiri.', 403);
            }
        }

        $now   = date('Y-m-d H:i:s');
        $model = new AppointmentModel();
        $id    = $model->insert([
            'lead_id'        => $leadId,
            'sales_user_id'  => $lead['sales_user_id'] ?? ($this->isSales() ? $user['id'] : null),
            'pic_index'      => (int) $lead['pic_index'],
            'scheduled_date' => $date,
            'scheduled_time' => $time,
            'location'       => $location,
            'visit_status'   => 'Scheduled',
        ], true);

        $leadModel->update($leadId, [
            'stage'            => max((int) $lead['stage'], 3),
            'next_date'        => $date,
            'next_time'        => $time,
            'next_action'      => 'Appointment · ' . $location,
            'last_activity_at' => $now,
        ]);

        (new LeadLogModel())->insert([
            'lead_id'       => $leadId,
            'log_date'      => date('Y-m-d'),
            'log_type'      => 'appointment',
            'actor_user_id' => $user['id'],
            'actor_name'    => $user['name'],
            'note'          => 'Appointment dijadwalkan · ' . $date . ' ' . $time . ' WIB · ' . $location,
        ]);

        $freshLead = $leadModel->find($leadId);
        $logs      = (new LeadLogModel())->where('lead_id', $leadId)->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'appointment' => $model->find($id),
            'lead'        => $this->formatLead($freshLead, $logs),
        ], 201);
    }

    public function confirmVisit(int $id): ResponseInterface
    {
        if ($denied = $this->requireApiRoles(['Superadmin', 'Admin', 'Sales'])) {
            return $denied;
        }

        $model = new AppointmentModel();
        $appt  = $model->find($id);
        if (! $appt) {
            return $this->jsonError('Appointment tidak ditemukan.', 404);
        }
        if (($appt['visit_status'] ?? 'Scheduled') !== 'Scheduled') {
            return $this->jsonError('Jadwal ini sudah selesai dikonfirmasi dan tidak dapat diubah lagi.');
        }

        $leadModel = new LeadModel();
        $lead      = $leadModel->find((int) $appt['lead_id']);
        if (! $lead) {
            return $this->jsonError('Customer tidak ditemukan.', 404);
        }

        $user = $this->currentUser();
        if ($this->isSales()) {
            $myPic = $this->getSalesPicIndex();
            $isOwn = ($myPic !== null && (int) $lead['pic_index'] === $myPic)
                || ((int) ($lead['sales_user_id'] ?? 0) === (int) $user['id']);
            if (! $isOwn) {
                return $this->jsonError('Anda hanya dapat mengonfirmasi visit customer milik Anda sendiri.', 403);
            }
        }

        $in          = $this->input();
        $visitStatus = trim((string) ($in['visit_status'] ?? 'Visited'));
        if (! in_array($visitStatus, ['Visited', 'Not visited'], true)) {
            return $this->jsonError('Status visit harus Visited atau Not visited.');
        }

        $actualDate = $this->fromDayInput($in['actual_date'] ?? null) ?? date('Y-m-d');
        $actualTime = trim((string) ($in['actual_time'] ?? date('H:i'))) ?: date('H:i');
        $notes      = trim((string) ($in['visit_notes'] ?? ''));
        $photoUrl   = $this->handleImageUpload('photo') ?? $this->handleImageUpload('attachment');

        $update = [
            'visit_status' => $visitStatus,
            'actual_date'  => $actualDate,
            'actual_time'  => $actualTime,
            'visit_notes'  => $notes,
        ];
        if ($photoUrl !== null) {
            $update['photo_url'] = $photoUrl;
        }
        $model->update($id, $update);

        $now        = date('Y-m-d H:i:s');
        $leadUpdate = ['last_activity_at' => $now];
        if ($visitStatus === 'Visited') {
            if (empty($lead['visit_date'])) {
                $leadUpdate['visit_date'] = $actualDate;
            }
            if ((int) $lead['stage'] < 4) {
                $leadUpdate['stage'] = 4;
            }
        }
        $leadModel->update((int) $lead['id'], $leadUpdate);

        (new LeadLogModel())->insert([
            'lead_id'        => (int) $lead['id'],
            'log_date'       => $actualDate,
            'log_type'       => 'visit',
            'actor_user_id'  => $user['id'],
            'actor_name'     => $user['name'],
            'attachment_url' => $photoUrl,
            'note'           => 'Visit · ' . $visitStatus . ($notes !== '' ? ' · ' . $notes : ''),
        ]);

        $freshLead = $leadModel->find((int) $lead['id']);
        $logs      = (new LeadLogModel())->where('lead_id', (int) $lead['id'])->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'appointment' => $model->find($id),
            'lead'        => $this->formatLead($freshLead, $logs),
        ]);
    }
}
