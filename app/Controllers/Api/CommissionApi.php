<?php

namespace App\Controllers\Api;

use App\Libraries\ActivityLogger;
use App\Libraries\SalesSupport;
use App\Libraries\Workflow;
use App\Models\CommissionRuleModel;
use App\Models\SubmissionApprovalModel;
use App\Models\SubmissionModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class CommissionApi extends BaseApiController
{
    /**
     * Returns Sales' personal commission summary (1.5% of payment scheme price):
     * - total_cair     : Approved by Direksi (siap dicairkan)
     * - total_estimasi : Pending / Revisi (estimasi)
     */
    public function komisi(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_SALES], 'Halaman komisi hanya untuk role Sales.')) {
            return $denied;
        }

        SubmissionApi::expireOverdueSubmissions();

        $userId = $this->currentUser()['id'];
        $rows   = (new SubmissionModel())
            ->where('sales_user_id', $userId)
            ->orderBy('id', 'DESC')
            ->findAll();

        $activeRules   = SalesSupport::activeCommissionRules();
        $ratePct       = SalesSupport::commissionRatePct();
        $ids           = array_map(static fn (array $s): int => (int) $s['id'], $rows);
        $apprs         = $ids === [] ? [] : (new SubmissionApprovalModel())
            ->whereIn('submission_id', $ids)
            ->orderBy('id', 'ASC')
            ->findAll();
        $bySub         = [];
        foreach ($apprs as $a) {
            $bySub[(int) $a['submission_id']][] = $a;
        }
        $totalDicair   = 0;
        $totalCair     = 0;
        $totalEstimasi = 0;
        $totalUnitOk   = 0;
        $totalNilaiOk  = 0;

        foreach ($rows as &$s) {
            $price      = (int) ($s['price'] ?? 0);
            $bd         = SalesSupport::resolveCommissionBreakdown($s, $activeRules, $ratePct);
            $salesItems = array_values(array_filter($bd['items'], static fn (array $it): bool => ($it['recipient_role'] ?? 'Sales') === 'Sales'));
            $komisi     = $bd['sales_amount'];
            $status     = (string) ($s['status'] ?? 'Pending');
            $isPaid     = (int) ($s['commission_paid'] ?? 0) === 1;
            $s['approvals']           = $bySub[(int) $s['id']] ?? [];
            $s['komisi']              = $komisi;
            $s['komisi_items']        = $salesItems;
            $s['commission_rate_pct'] = $bd['sales_rate_pct'];
            $s['commission_paid']     = $isPaid ? 1 : 0;
            $s['stage_short']         = Workflow::stageShort((int) ($s['current_stage'] ?? 1));
            $s['stage_label']         = Workflow::stageLabel((int) ($s['current_stage'] ?? 1));
            SubmissionApi::attachTimeoutMeta($s);

            if ($status === 'Approved') {
                $totalUnitOk++;
                $totalNilaiOk += $price;
                if ($isPaid) {
                    $totalDicair += $komisi;
                } else {
                    $totalCair += $komisi;
                }
            } elseif (in_array($status, ['Pending', 'Revisi'], true) && empty($s['is_expired_revisi'])) {
                $totalEstimasi += $komisi;
            }
        }
        unset($s);

        $salesRules = array_values(array_filter($activeRules, static fn (array $r): bool => ($r['recipient_role'] ?? 'Sales') === 'Sales'));

        return $this->jsonOk([
            'rate_pct' => $ratePct,
            'rules'    => $salesRules,
            'summary'  => [
                'total_dicairkan' => $totalDicair,
                'total_cair'      => $totalCair,
                'total_estimasi'  => $totalEstimasi,
                'total_unit_ok'   => $totalUnitOk,
                'total_nilai_ok'  => $totalNilaiOk,
            ],
            'rows' => $rows,
        ]);
    }

    /**
     * Returns all Approved submissions for Finance & Admin with full SOP breakdown (Sales + SM + Custom).
     */
    public function komisiFinance(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_FINANCE, Workflow::ROLE_ADMIN], 'Hanya Finance dan Admin yang dapat melihat daftar pencairan komisi.')) {
            return $denied;
        }

        $activeRules = SalesSupport::activeCommissionRules();
        $ratePct     = SalesSupport::commissionRatePct();
        $rows        = (new SubmissionModel())
            ->where('status', 'Approved')
            ->orderBy('id', 'DESC')
            ->findAll();

        $totalUnpaid = 0;
        $totalPaid   = 0;
        $countUnpaid = 0;
        $countPaid   = 0;

        foreach ($rows as &$s) {
            $bd                       = SalesSupport::resolveCommissionBreakdown($s, $activeRules, $ratePct);
            $komisi                   = $bd['total_amount'];
            $isPaid                   = (int) ($s['commission_paid'] ?? 0) === 1;
            $s['sales_komisi']        = $bd['sales_amount'];
            $s['sm_komisi']           = $bd['sm_amount'];
            $s['other_komisi']        = $bd['other_amount'];
            $s['komisi']              = $komisi;
            $s['komisi_items']        = $bd['items'];
            $s['commission_rate_pct'] = $bd['sales_rate_pct'];
            $s['commission_paid']     = $isPaid ? 1 : 0;

            if ($isPaid) {
                $totalPaid += $komisi;
                $countPaid++;
            } else {
                $totalUnpaid += $komisi;
                $countUnpaid++;
            }
        }
        unset($s);

        return $this->jsonOk([
            'rate_pct' => $ratePct,
            'rules'    => SalesSupport::allCommissionRules(),
            'summary'  => [
                'total_unpaid' => $totalUnpaid,
                'total_paid'   => $totalPaid,
                'count_unpaid' => $countUnpaid,
                'count_paid'   => $countPaid,
            ],
            'rows' => $rows,
        ]);
    }

    /**
     * Marks an Approved submission's commission as disbursed by Finance.
     */
    public function disburseKomisi(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_FINANCE], 'Hanya role Finance yang dapat mencairkan komisi sales.')) {
            return $denied;
        }

        $in   = $this->input();
        $note = trim((string) ($in['note'] ?? ''));
        $now  = date('Y-m-d H:i:s');
        $user = $this->currentUser();
        $db   = Database::connect();
        $db->transBegin();

        try {
            $sub = $db->query('SELECT * FROM `submissions` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Submission row lock failed in disburseKomisi: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonError('Gagal mengunci data komisi. Silakan coba lagi.', 500);
        }
        if (! $sub) {
            $db->transRollback();

            return $this->jsonError('Data pengajuan tidak ditemukan.', 404);
        }
        if (($sub['status'] ?? '') !== 'Approved') {
            $db->transRollback();

            return $this->jsonError('Komisi hanya dapat dicairkan untuk pengajuan yang sudah Disetujui Direksi.');
        }
        if ((int) ($sub['commission_paid'] ?? 0) === 1) {
            $db->transRollback();

            return $this->jsonError('Komisi untuk pengajuan ini sudah dicairkan sebelumnya.');
        }

        $activeRules = SalesSupport::activeCommissionRules();
        $activeRate  = SalesSupport::commissionRatePct();
        $bd          = SalesSupport::resolveCommissionBreakdown($sub, $activeRules, $activeRate);
        $actor       = $user['username'] !== '' ? $user['username'] : 'finance';
        $paidNote    = $note !== '' ? $note : null;
        $detailJson  = json_encode($bd['items'], JSON_UNESCAPED_UNICODE);

        if (SalesSupport::hasCommissionSnapshotColumns($db) && $db->fieldExists('commission_detail_json', 'submissions')) {
            $db->query(
                "UPDATE `submissions` SET `commission_paid` = 1, `commission_paid_at` = ?, `commission_paid_by` = ?, `commission_paid_note` = ?, `commission_rate_pct` = COALESCE(`commission_rate_pct`, ?), `commission_amount` = COALESCE(`commission_amount`, ?), `commission_detail_json` = COALESCE(`commission_detail_json`, ?), `updated_at` = ? WHERE `id` = ? AND `status` = 'Approved' AND `commission_paid` = 0",
                [$now, $actor, $paidNote, $bd['sales_rate_pct'], $bd['total_amount'], $detailJson, $now, $id]
            );
        } elseif (SalesSupport::hasCommissionSnapshotColumns($db)) {
            $db->query(
                "UPDATE `submissions` SET `commission_paid` = 1, `commission_paid_at` = ?, `commission_paid_by` = ?, `commission_paid_note` = ?, `commission_rate_pct` = COALESCE(`commission_rate_pct`, ?), `commission_amount` = COALESCE(`commission_amount`, ?), `updated_at` = ? WHERE `id` = ? AND `status` = 'Approved' AND `commission_paid` = 0",
                [$now, $actor, $paidNote, $bd['sales_rate_pct'], $bd['total_amount'], $now, $id]
            );
        } else {
            $db->query(
                "UPDATE `submissions` SET `commission_paid` = 1, `commission_paid_at` = ?, `commission_paid_by` = ?, `commission_paid_note` = ?, `updated_at` = ? WHERE `id` = ? AND `status` = 'Approved' AND `commission_paid` = 0",
                [$now, $actor, $paidNote, $now, $id]
            );
        }
        if ($db->affectedRows() !== 1 || $db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Komisi untuk pengajuan ini sudah dicairkan sebelumnya.');
        }
        $db->transCommit();

        $komisi = $bd['total_amount'];
        ActivityLogger::log(
            'KOMISI',
            'Cairkan Komisi',
            "Finance mencairkan komisi {$sub['submission_code']} ({$sub['sales_name']}, unit {$sub['unit_code']}) total Rp " . number_format($komisi, 0, ',', '.') . ' (Sales: Rp ' . number_format($bd['sales_amount'], 0, ',', '.') . ', SM: Rp ' . number_format($bd['sm_amount'], 0, ',', '.') . ')' . ($note !== '' ? " | {$note}" : '') . '.',
            'INFO'
        );

        return $this->jsonOk([
            'message' => 'Komisi ' . $sub['submission_code'] . ' (' . $sub['sales_name'] . ') berhasil dicairkan.',
        ]);
    }

    public function getCommissionRate(): ResponseInterface
    {
        $rules = SalesSupport::allCommissionRules();
        if ($this->isSales()) {
            $rules = array_values(array_filter(
                $rules,
                static fn (array $r): bool => ($r['recipient_role'] ?? 'Sales') === 'Sales'
            ));
        }

        return $this->jsonOk([
            'rate_pct' => SalesSupport::commissionRatePct(),
            'rules'    => $rules,
        ]);
    }

    public function createCommissionRule(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menambahkan komponen komisi.')) {
            return $denied;
        }

        $in        = $this->input();
        $name      = trim((string) ($in['name'] ?? ''));
        $recipient = trim((string) ($in['recipient_role'] ?? 'Sales'));
        $calcType  = strtolower(trim((string) ($in['calc_type'] ?? 'percent')));
        $rawVal    = str_replace(',', '.', trim((string) ($in['value'] ?? '')));

        if ($name === '') {
            return $this->jsonError('Nama komponen komisi wajib diisi.');
        }
        if (! in_array($recipient, ['Sales', 'SM'], true)) {
            $recipient = 'Sales';
        }
        if (! in_array($calcType, ['percent', 'fixed'], true)) {
            return $this->jsonError('Tipe perhitungan harus percent (%) atau fixed (Rp).');
        }
        if ($rawVal === '' || ! is_numeric($rawVal)) {
            return $this->jsonError('Nilai komisi harus berupa angka.');
        }
        $val = round((float) $rawVal, 2);
        if ($val < 0 || ($calcType === 'percent' && $val > 100)) {
            return $this->jsonError($calcType === 'percent' ? 'Persentase harus antara 0% dan 100%.' : 'Nominal komisi tidak boleh negatif.');
        }

        $model   = new CommissionRuleModel();
        $maxSort = (int) (Database::connect()->table('commission_rules')->selectMax('sort_order')->get()->getRowArray()['sort_order'] ?? 0);
        $newId   = $model->insert([
            'name'           => $name,
            'recipient_role' => $recipient,
            'calc_type'      => $calcType,
            'value'          => $val,
            'is_active'      => 1,
            'sort_order'     => $maxSort + 1,
        ], true);

        SalesSupport::syncLegacyCommissionSetting();
        ActivityLogger::log('SETTING', 'Tambah Komisi', "Menambahkan komponen komisi: {$name} ({$recipient}, {$calcType}: {$val}).", 'INFO');

        return $this->jsonOk([
            'message' => 'Komponen komisi "' . $name . '" berhasil ditambahkan.',
            'rule'    => $model->find($newId),
            'rules'   => SalesSupport::allCommissionRules(),
        ], 201);
    }

    public function updateCommissionRule(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mengubah komponen komisi.')) {
            return $denied;
        }

        $model = new CommissionRuleModel();
        $rule  = $model->find($id);
        if (! $rule) {
            return $this->jsonError('Komponen komisi tidak ditemukan.', 404);
        }

        $in        = $this->input();
        $name      = trim((string) ($in['name'] ?? $rule['name']));
        $recipient = trim((string) ($in['recipient_role'] ?? $rule['recipient_role']));
        $calcType  = strtolower(trim((string) ($in['calc_type'] ?? $rule['calc_type'])));
        $rawVal    = array_key_exists('value', $in) ? str_replace(',', '.', trim((string) $in['value'])) : (string) $rule['value'];

        if ($name === '') {
            return $this->jsonError('Nama komponen komisi wajib diisi.');
        }
        if (! in_array($recipient, ['Sales', 'SM'], true)) {
            $recipient = 'Sales';
        }
        if (! in_array($calcType, ['percent', 'fixed'], true)) {
            return $this->jsonError('Tipe perhitungan harus percent (%) atau fixed (Rp).');
        }
        if ($rawVal === '' || ! is_numeric($rawVal)) {
            return $this->jsonError('Nilai komisi harus berupa angka.');
        }
        $val = round((float) $rawVal, 2);
        if ($val < 0 || ($calcType === 'percent' && $val > 100)) {
            return $this->jsonError($calcType === 'percent' ? 'Persentase harus antara 0% dan 100%.' : 'Nominal komisi tidak boleh negatif.');
        }

        $model->update($id, [
            'name'           => $name,
            'recipient_role' => $recipient,
            'calc_type'      => $calcType,
            'value'          => $val,
        ]);

        SalesSupport::syncLegacyCommissionSetting();
        ActivityLogger::log('SETTING', 'Ubah Komisi', "Memperbarui komponen komisi #{$id}: {$name} ({$recipient}, {$calcType}: {$val}).", 'INFO');

        return $this->jsonOk([
            'message' => 'Komponen komisi "' . $name . '" berhasil diperbarui.',
            'rules'   => SalesSupport::allCommissionRules(),
        ]);
    }

    public function deleteCommissionRule(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menghapus komponen komisi.')) {
            return $denied;
        }

        $model = new CommissionRuleModel();
        $rule  = $model->find($id);
        if (! $rule) {
            return $this->jsonError('Komponen komisi tidak ditemukan.', 404);
        }

        $model->delete($id);
        SalesSupport::syncLegacyCommissionSetting();
        ActivityLogger::log('SETTING', 'Hapus Komisi', "Menghapus komponen komisi #{$id}: {$rule['name']} ({$rule['recipient_role']}).", 'WARNING');

        return $this->jsonOk([
            'message' => 'Komponen komisi "' . $rule['name'] . '" berhasil dihapus.',
            'rules'   => SalesSupport::allCommissionRules(),
        ]);
    }

    public function addCustomCommissionItem(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menambahkan item komisi/reward.')) {
            return $denied;
        }

        $in        = $this->input();
        $name      = trim((string) ($in['name'] ?? ''));
        $recipient = trim((string) ($in['recipient_role'] ?? 'Sales'));
        $calcType  = strtolower(trim((string) ($in['calc_type'] ?? 'fixed')));
        $rawVal    = str_replace(',', '.', trim((string) ($in['value'] ?? '')));

        if ($name === '' || $rawVal === '' || ! is_numeric($rawVal)) {
            return $this->jsonError('Nama item dan nilai komisi/reward wajib diisi.');
        }
        if (! in_array($recipient, ['Sales', 'SM'], true)) {
            $recipient = 'Sales';
        }
        if (! in_array($calcType, ['percent', 'fixed'], true)) {
            $calcType = 'fixed';
        }
        $val = round((float) $rawVal, 2);
        if ($val < 0 || ($calcType === 'percent' && $val > 100)) {
            return $this->jsonError('Nilai komisi/reward tidak valid.');
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $sub = $db->query('SELECT * FROM `submissions` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable) {
            $db->transRollback();

            return $this->jsonError('Gagal mengunci data pengajuan.', 500);
        }
        if (! $sub || ($sub['status'] ?? '') !== 'Approved') {
            $db->transRollback();

            return $this->jsonError('Item komisi hanya dapat diatur pada pengajuan yang sudah Disetujui Direksi.');
        }
        if ((int) ($sub['commission_paid'] ?? 0) === 1) {
            $db->transRollback();

            return $this->jsonError('Komisi sudah dicairkan dan tidak dapat diubah lagi.');
        }

        $bd     = SalesSupport::resolveCommissionBreakdown($sub, SalesSupport::activeCommissionRules(), SalesSupport::commissionRatePct());
        $items  = $bd['items'];
        $price  = (int) ($sub['price'] ?? 0);
        $amount = $calcType === 'percent' ? (int) round($price * ($val / 100)) : (int) round($val);
        $items[] = [
            'name'           => $name,
            'recipient_role' => $recipient,
            'calc_type'      => $calcType,
            'value'          => $val,
            'amount'         => $amount,
            'is_custom'      => true,
        ];
        $total = array_sum(array_map(static fn (array $it): int => (int) ($it['amount'] ?? 0), $items));

        if (! SalesSupport::hasCommissionSnapshotColumns($db) || ! $db->fieldExists('commission_detail_json', 'submissions')) {
            $db->transRollback();

            return $this->jsonError('Kolom rincian komisi belum tersedia pada database. Muat ulang halaman untuk memperbarui skema.', 500);
        }

        $db->table('submissions')->where('id', $id)->update([
            'commission_amount'      => $total,
            'commission_detail_json' => json_encode($items, JSON_UNESCAPED_UNICODE),
            'updated_at'             => date('Y-m-d H:i:s'),
        ]);
        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menambahkan item komisi.', 500);
        }
        $db->transCommit();

        ActivityLogger::log('KOMISI', 'Tambah Item Komisi', "Admin menambahkan item komisi '{$name}' ({$recipient}: Rp " . number_format($amount, 0, ',', '.') . ") pada {$sub['submission_code']}.", 'INFO');

        return $this->jsonOk([
            'message' => 'Item komisi "' . $name . '" berhasil ditambahkan.',
            'items'   => $items,
            'total'   => $total,
        ]);
    }

    public function deleteCustomCommissionItem(int $id, int $index): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menghapus item komisi.')) {
            return $denied;
        }

        $db = Database::connect();
        $db->transBegin();
        try {
            $sub = $db->query('SELECT * FROM `submissions` WHERE `id` = ? FOR UPDATE', [$id])->getRowArray();
        } catch (\Throwable) {
            $db->transRollback();

            return $this->jsonError('Gagal mengunci data pengajuan.', 500);
        }
        if (! $sub || ($sub['status'] ?? '') !== 'Approved') {
            $db->transRollback();

            return $this->jsonError('Item komisi hanya dapat diatur pada pengajuan yang sudah Disetujui Direksi.');
        }
        if ((int) ($sub['commission_paid'] ?? 0) === 1) {
            $db->transRollback();

            return $this->jsonError('Komisi sudah dicairkan dan tidak dapat diubah lagi.');
        }

        $bd    = SalesSupport::resolveCommissionBreakdown($sub, SalesSupport::activeCommissionRules(), SalesSupport::commissionRatePct());
        $items = $bd['items'];
        if (! isset($items[$index])) {
            $db->transRollback();

            return $this->jsonError('Item komisi tidak ditemukan.', 404);
        }
        $removed = $items[$index];
        array_splice($items, $index, 1);
        $total = array_sum(array_map(static fn (array $it): int => (int) ($it['amount'] ?? 0), $items));

        if (! SalesSupport::hasCommissionSnapshotColumns($db) || ! $db->fieldExists('commission_detail_json', 'submissions')) {
            $db->transRollback();

            return $this->jsonError('Kolom rincian komisi belum tersedia pada database. Muat ulang halaman untuk memperbarui skema.', 500);
        }

        $db->table('submissions')->where('id', $id)->update([
            'commission_amount'      => $total,
            'commission_detail_json' => json_encode(array_values($items), JSON_UNESCAPED_UNICODE),
            'updated_at'             => date('Y-m-d H:i:s'),
        ]);
        if ($db->transStatus() === false) {
            $db->transRollback();

            return $this->jsonError('Gagal menghapus item komisi.', 500);
        }
        $db->transCommit();

        ActivityLogger::log('KOMISI', 'Hapus Item Komisi', "Admin menghapus item komisi '" . ($removed['name'] ?? '-') . "' pada {$sub['submission_code']}.", 'WARNING');

        return $this->jsonOk([
            'message' => 'Item komisi "' . ($removed['name'] ?? '') . '" berhasil dihapus.',
            'items'   => array_values($items),
            'total'   => $total,
        ]);
    }

    public function saveCommissionRate(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mengubah persentase komisi.')) {
            return $denied;
        }

        if (SalesSupport::activeCommissionRules() !== []) {
            return $this->jsonError('Aturan Komponen Komisi (SOP) sedang aktif. Ubah persentase melalui halaman Komponen Komisi (/admin/komisi/sop).', 422);
        }

        $in      = $this->input();
        $raw     = str_replace(',', '.', trim((string) ($in['rate_pct'] ?? '')));
        if ($raw === '' || ! is_numeric($raw)) {
            return $this->jsonError('Persentase komisi harus berupa angka (contoh: 1.5).');
        }
        $ratePct = round((float) $raw, 2);
        if ($ratePct < 0 || $ratePct > 100) {
            return $this->jsonError('Persentase komisi harus di antara 0% dan 100%.');
        }

        $oldRate = SalesSupport::commissionRatePct();
        $db      = Database::connect();
        $now     = date('Y-m-d H:i:s');
        $actor   = (string) (session()->get('user_username') ?? 'admin');
        $valStr  = rtrim(rtrim(number_format($ratePct, 2, '.', ''), '0'), '.');
        if ($valStr === '') {
            $valStr = '0';
        }

        $exists = $db->table('app_settings')->where('setting_key', 'commission_rate_pct')->get()->getRowArray();
        if ($exists) {
            $db->table('app_settings')->where('setting_key', 'commission_rate_pct')->update([
                'setting_value' => $valStr,
                'updated_by'    => $actor,
                'updated_at'    => $now,
            ]);
        } else {
            $db->table('app_settings')->insert([
                'setting_key'   => 'commission_rate_pct',
                'setting_value' => $valStr,
                'updated_by'    => $actor,
                'updated_at'    => $now,
            ]);
        }

        ActivityLogger::log('SETTING', 'Ubah Komisi', "Persentase komisi diubah: {$oldRate}% -> {$ratePct}%.", 'INFO');

        return $this->jsonOk([
            'message'  => 'Persentase komisi berhasil diperbarui menjadi ' . str_replace('.', ',', $valStr) . '%.',
            'rate_pct' => $ratePct,
        ]);
    }
}
