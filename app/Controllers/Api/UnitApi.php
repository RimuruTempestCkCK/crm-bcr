<?php

namespace App\Controllers\Api;

use App\Libraries\ActivityLogger;
use App\Libraries\Workflow;
use App\Models\SubmissionModel;
use App\Models\UnitModel;
use CodeIgniter\HTTP\ResponseInterface;

class UnitApi extends BaseApiController
{
    public function index(): ResponseInterface
    {
        if ($denied = $this->requireRoles([
            Workflow::ROLE_ADMIN,
            Workflow::ROLE_SALES,
            Workflow::ROLE_SM,
            Workflow::ROLE_GM,
            Workflow::ROLE_DM,
            Workflow::ROLE_COO,
            Workflow::ROLE_DIREKSI,
        ], 'Role Finance tidak memiliki akses ke master stok rumah.')) {
            return $denied;
        }

        SubmissionApi::expireOverdueSubmissions();

        $units = (new UnitModel())->orderBy('code', 'ASC')->findAll();

        $isSales       = $this->isSales();
        $myUserId      = $this->currentUser()['id'];
        $pendingByUnit = [];
        $pendingBuild  = (new SubmissionModel())
            ->select('id, submission_code, unit_id, sales_user_id, current_stage, status')
            ->whereIn('status', ['Pending', 'Revisi']);
        $db = \Config\Database::connect();
        if ($db->fieldExists('expired_at', 'submissions')) {
            $pendingBuild->where('expired_at IS NULL', null, false);
        }
        $pendingSubs = $pendingBuild->orderBy('id', 'DESC')->findAll();

        foreach ($pendingSubs as $sub) {
            if ($isSales && (int) ($sub['sales_user_id'] ?? 0) !== $myUserId) {
                continue;
            }
            $uid = (int) ($sub['unit_id'] ?? 0);
            if ($uid > 0 && ! isset($pendingByUnit[$uid])) {
                $stageNo             = (int) ($sub['current_stage'] ?? 1);
                $pendingByUnit[$uid] = [
                    'pending_submission_id'   => (int) $sub['id'],
                    'pending_submission_code' => (string) ($sub['submission_code'] ?? ''),
                    'pending_stage_no'        => $stageNo,
                    'pending_stage_short'     => Workflow::stageShort($stageNo),
                    'pending_stage_label'     => Workflow::stageLabel($stageNo),
                ];
            }
        }

        foreach ($units as &$u) {
            $uid = (int) ($u['id'] ?? 0);
            if (isset($pendingByUnit[$uid])) {
                $u = array_merge($u, $pendingByUnit[$uid]);
            } else {
                $u['pending_submission_id']   = null;
                $u['pending_submission_code'] = null;
                $u['pending_stage_no']        = null;
                $u['pending_stage_short']     = null;
                $u['pending_stage_label']     = null;
            }
            $u['is_open'] = ! isset($u['is_open']) || (int) $u['is_open'] === 1 ? 1 : 0;
            $decoded      = ! empty($u['prices_json']) ? json_decode((string) $u['prices_json'], true) : [];
            $u['prices']  = is_array($decoded) ? $decoded : [];
        }
        unset($u);

        $rekapBlok = self::buildRekapBlok($units);

        return $this->jsonOk([
            'units'      => $units,
            'rekap_blok' => $rekapBlok,
        ]);
    }

    private static function buildRekapBlok(array $units): array
    {
        $jsonPath = APPPATH . 'Database/Seeds/siteplan_blocks.json';
        $defs     = is_file($jsonPath) ? (json_decode((string) file_get_contents($jsonPath), true) ?: []) : [];

        $byBlock = [];
        foreach ($units as $u) {
            $b = strtoupper(trim((string) ($u['block'] ?? '')));
            if (! isset($byBlock[$b])) {
                $byBlock[$b] = ['master' => 0, 'avail' => 0, 'hold' => 0, 'pending' => 0, 'sold' => 0];
            }
            $byBlock[$b]['master']++;
            $st = strtolower(trim((string) ($u['status'] ?? '')));
            if ($st === 'tersedia') {
                $byBlock[$b]['avail']++;
            } elseif ($st === 'belum dibuka' || $st === 'tidak tersedia') {
                $byBlock[$b]['hold']++;
            } elseif ($st === 'menunggu approval') {
                $byBlock[$b]['pending']++;
            } else {
                $byBlock[$b]['sold']++;
            }
        }

        $out = [];
        foreach ($defs as $d) {
            $b   = strtoupper(trim((string) ($d['block'] ?? '')));
            $cnt = $byBlock[$b] ?? ['master' => 0, 'avail' => 0, 'hold' => 0, 'pending' => 0, 'sold' => 0];
            $sp  = (int) ($d['total_siteplan'] ?? 0);
            $out[] = [
                'no'             => (int) ($d['no'] ?? (count($out) + 1)),
                'block'          => $b,
                'building_type'  => (string) ($d['building_type'] ?? '66/72'),
                'std_siteplan'   => (int) ($d['std_siteplan'] ?? 0),
                'sdt_siteplan'   => (int) ($d['sdt_siteplan'] ?? 0),
                'total_siteplan' => $sp,
                'master_count'   => $cnt['master'],
                'avail_count'    => $cnt['avail'],
                'hold_count'     => $cnt['hold'],
                'pending_count'  => $cnt['pending'],
                'sold_count'     => $cnt['sold'],
                'diff'           => $sp - $cnt['master'],
                'note'           => (string) ($d['note'] ?? ''),
            ];
            unset($byBlock[$b]);
        }

        foreach ($byBlock as $b => $cnt) {
            $out[] = [
                'no'             => count($out) + 1,
                'block'          => $b,
                'building_type'  => '-',
                'std_siteplan'   => 0,
                'sdt_siteplan'   => 0,
                'total_siteplan' => 0,
                'master_count'   => $cnt['master'],
                'avail_count'    => $cnt['avail'],
                'hold_count'     => $cnt['hold'],
                'pending_count'  => $cnt['pending'],
                'sold_count'     => $cnt['sold'],
                'diff'           => -$cnt['master'],
                'note'           => 'Blok tambahan di luar siteplan awal.',
            ];
        }

        return $out;
    }

    public function create(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menambah master stok rumah.')) {
            return $denied;
        }

        $in   = $this->input();
        $code = strtoupper(trim((string) ($in['code'] ?? '')));
        if ($code === '') {
            return $this->jsonError('Kode unit wajib diisi.');
        }

        $unitModel = new UnitModel();
        if ($unitModel->where('code', $code)->first()) {
            return $this->jsonError('Kode unit ' . $code . ' sudah terdaftar.');
        }

        $status = trim((string) ($in['status'] ?? 'Tersedia'));
        if (! in_array($status, ['Tersedia', 'Belum Dibuka', 'Menunggu Approval', 'Terjual'], true)) {
            $status = 'Tersedia';
        }
        $isOpen = $status === 'Belum Dibuka' ? 0 : (isset($in['is_open']) ? (int) (bool) $in['is_open'] : 1);
        if ($isOpen === 0 && $status === 'Tersedia') {
            $status = 'Belum Dibuka';
        }

        $pricesJson = null;
        if (isset($in['prices']) && is_array($in['prices'])) {
            $cleanPrices = [];
            foreach ($in['prices'] as $pm => $val) {
                $pmKey = trim((string) $pm);
                $num   = max(0, (int) $val);
                if ($pmKey !== '' && $num > 0) {
                    $cleanPrices[$pmKey] = $num;
                }
            }
            $pricesJson = json_encode($cleanPrices, JSON_UNESCAPED_UNICODE);
        }

        $id = $unitModel->insert([
            'code'          => $code,
            'project_name'  => trim((string) ($in['project_name'] ?? 'Bumi Citra Regency')) ?: 'Bumi Citra Regency',
            'cluster_name'  => trim((string) ($in['cluster_name'] ?? '')),
            'block'         => strtoupper(trim((string) ($in['block'] ?? substr($code, 0, 1)))) ?: 'A1',
            'unit_type'     => trim((string) ($in['unit_type'] ?? '45/90')) ?: '45/90',
            'category'      => trim((string) ($in['category'] ?? '')) ?: null,
            'land_area'     => max(1, (int) ($in['land_area'] ?? 90)),
            'building_area' => max(1, (int) ($in['building_area'] ?? 45)),
            'base_price'    => max(0, (int) ($in['base_price'] ?? 0)),
            'prices_json'   => $pricesJson,
            'is_open'       => $isOpen,
            'status'        => $status,
            'notes'         => trim((string) ($in['notes'] ?? '')),
        ], true);

        ActivityLogger::log('UNIT', 'Tambah Unit', "Menambahkan unit {$code} (status: {$status}).", 'INFO');

        return $this->jsonOk([
            'message' => 'Unit ' . $code . ' berhasil ditambahkan.',
            'unit'    => $unitModel->find($id),
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mengubah master stok rumah.')) {
            return $denied;
        }

        SubmissionApi::expireOverdueSubmissions();

        $unitModel = new UnitModel();
        $unit      = $unitModel->find($id);
        if (! $unit) {
            return $this->jsonError('Unit rumah tidak ditemukan.', 404);
        }

        $in      = $this->input();
        $newCode = isset($in['code']) && trim((string) $in['code']) !== ''
            ? strtoupper(trim((string) $in['code']))
            : (string) $unit['code'];

        if ($newCode !== $unit['code']) {
            if ($unitModel->where('code', $newCode)->where('id !=', $id)->first()) {
                return $this->jsonError('Kode unit ' . $newCode . ' sudah digunakan.');
            }
            $dbCheck = \Config\Database::connect();
            if ($dbCheck->tableExists('sale_contracts')) {
                $linkedContract = $dbCheck->table('sale_contracts')->select('id')->where('unit_code', (string) $unit['code'])->get()->getRowArray();
                if ($linkedContract) {
                    return $this->jsonError('Kode unit ' . $unit['code'] . ' tidak dapat diubah karena sudah terhubung dengan kontrak penjualan aktif.');
                }
            }
        }

        $status = isset($in['status']) ? trim((string) $in['status']) : (string) $unit['status'];
        if (! in_array($status, ['Tersedia', 'Belum Dibuka', 'Menunggu Approval', 'Terjual'], true)) {
            $status = (string) $unit['status'];
        }
        $isOpen = $status === 'Belum Dibuka' ? 0 : (array_key_exists('is_open', $in) ? (int) (bool) $in['is_open'] : 1);
        if ($status === 'Tersedia') {
            $isOpen = 1;
        }

        if ($status !== (string) $unit['status']) {
            if (strtolower(trim((string) ($unit['status'] ?? ''))) === 'terjual') {
                return $this->jsonError(
                    'Status unit ' . $unit['code'] . ' yang sudah Terjual tidak dapat diubah secara manual.'
                );
            }
            $approvedSub = (new SubmissionModel())
                ->where('unit_id', $id)
                ->where('status', 'Approved')
                ->first();
            if ($approvedSub) {
                return $this->jsonError(
                    'Status unit ' . $unit['code'] . ' tidak dapat diubah karena sudah memiliki pengajuan disetujui (' . $approvedSub['submission_code'] . ').'
                );
            }
            $activeBuild = (new SubmissionModel())
                ->where('unit_id', $id)
                ->whereIn('status', ['Pending', 'Revisi']);
            $dbCheck = \Config\Database::connect();
            if ($dbCheck->fieldExists('expired_at', 'submissions')) {
                $activeBuild->where('expired_at IS NULL', null, false);
            }
            $activeSub = $activeBuild->first();
            if ($activeSub && $status !== 'Menunggu Approval') {
                return $this->jsonError(
                    'Status unit ' . $unit['code'] . ' tidak dapat diubah manual karena masih ada pengajuan aktif (' . $activeSub['submission_code'] . '). Proses pengajuan tersebut terlebih dahulu.'
                );
            }
        }

        $data = [
            'code'          => $newCode,
            'project_name'  => trim((string) ($in['project_name'] ?? $unit['project_name'])) ?: 'Bumi Citra Regency',
            'cluster_name'  => array_key_exists('cluster_name', $in) ? trim((string) $in['cluster_name']) : (string) ($unit['cluster_name'] ?? ''),
            'block'         => strtoupper(trim((string) ($in['block'] ?? $unit['block']))) ?: 'A',
            'unit_type'     => trim((string) ($in['unit_type'] ?? $unit['unit_type'])) ?: '45/90',
            'land_area'     => max(1, (int) ($in['land_area'] ?? $unit['land_area'])),
            'building_area' => max(1, (int) ($in['building_area'] ?? $unit['building_area'])),
            'base_price'    => max(0, (int) ($in['base_price'] ?? $unit['base_price'])),
            'category'      => array_key_exists('category', $in) ? (trim((string) $in['category']) ?: null) : ($unit['category'] ?? null),
            'is_open'       => $isOpen,
            'status'        => $status,
            'notes'         => array_key_exists('notes', $in) ? trim((string) $in['notes']) : (string) ($unit['notes'] ?? ''),
        ];

        if (isset($in['prices']) && is_array($in['prices'])) {
            $cleanPrices = [];
            foreach ($in['prices'] as $pm => $val) {
                $pmKey = trim((string) $pm);
                $num   = max(0, (int) $val);
                if ($pmKey !== '' && $num > 0) {
                    $cleanPrices[$pmKey] = $num;
                }
            }
            $data['prices_json'] = json_encode($cleanPrices, JSON_UNESCAPED_UNICODE);
        }

        $unitModel->update($id, $data);
        ActivityLogger::log('UNIT', 'Edit Unit', "Memperbarui unit {$newCode} (status: {$unit['status']} -> {$status}).", 'INFO');

        return $this->jsonOk([
            'message' => 'Unit ' . $newCode . ' berhasil diperbarui.',
            'unit'    => $unitModel->find($id),
        ]);
    }

    public function delete(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menghapus master stok rumah.')) {
            return $denied;
        }

        SubmissionApi::expireOverdueSubmissions();

        $unitModel = new UnitModel();
        $unit      = $unitModel->find($id);
        if (! $unit) {
            return $this->jsonError('Unit rumah tidak ditemukan.', 404);
        }

        if (strtolower(trim((string) ($unit['status'] ?? ''))) === 'terjual') {
            return $this->jsonError('Unit ' . $unit['code'] . ' sudah berstatus Terjual dan tidak dapat dihapus.');
        }

        $approvedSub = (new SubmissionModel())
            ->where('unit_id', $id)
            ->where('status', 'Approved')
            ->first();
        if ($approvedSub) {
            return $this->jsonError('Unit ' . $unit['code'] . ' sudah memiliki pengajuan disetujui (' . $approvedSub['submission_code'] . ') dan tidak dapat dihapus.');
        }

        $db = \Config\Database::connect();
        if ($db->tableExists('sale_contracts')) {
            $linkedContract = $db->table('sale_contracts')->select('id')->where('unit_code', (string) $unit['code'])->get()->getRowArray();
            if ($linkedContract) {
                return $this->jsonError('Unit ' . $unit['code'] . ' terhubung dengan kontrak penjualan aktif dan tidak dapat dihapus.');
            }
        }

        $activeBuild = (new SubmissionModel())
            ->where('unit_id', $id)
            ->whereIn('status', ['Pending', 'Revisi']);
        if ($db->fieldExists('expired_at', 'submissions')) {
            $activeBuild->where('expired_at IS NULL', null, false);
        }
        $activeSub = $activeBuild->first();
        if ($activeSub) {
            return $this->jsonError('Unit ' . $unit['code'] . ' sedang dalam proses pengajuan (' . $activeSub['submission_code'] . ') dan belum bisa dihapus.');
        }

        $unitModel->delete($id);
        ActivityLogger::log('UNIT', 'Hapus Unit', "Menghapus unit {$unit['code']}.", 'WARNING');

        return $this->jsonOk([
            'message'    => 'Unit ' . $unit['code'] . ' berhasil dihapus.',
            'deleted_id' => $id,
        ]);
    }
}
