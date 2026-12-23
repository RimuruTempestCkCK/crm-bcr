<?php

namespace App\Controllers\Api;

use App\Models\AdSpendModel;
use App\Models\MarketingContentModel;
use CodeIgniter\HTTP\ResponseInterface;

class MarketingApi extends BaseApiController
{
    private function guardMarketing(): ?ResponseInterface
    {
        if (in_array($this->currentRole(), ['Superadmin', 'Admin'], true)) {
            return null;
        }
        if ($this->isApprover() && $this->approverStage() >= 2) {
            return null;
        }

        return $this->jsonError('Akses ditolak. Fitur Marketing hanya untuk Admin, Superadmin, CMO, atau Management.', 403);
    }
    public function listAdSpends(): ResponseInterface
    {
        if ($denied = $this->guardMarketing()) {
            return $denied;
        }

        $rows = (new AdSpendModel())->orderBy('spend_date', 'DESC')->findAll();

        return $this->jsonOk(['ad_spends' => $rows]);
    }

    public function saveAdSpend(): ResponseInterface
    {
        if ($denied = $this->guardMarketing()) {
            return $denied;
        }

        $in        = $this->input();
        $spendDate = $this->fromDayInput($in['day'] ?? $in['spend_date'] ?? null);
        if (! $spendDate) {
            return $this->jsonError('Tanggal biaya iklan tidak valid.');
        }

        $meta   = max(0, (int) ($in['c0'] ?? $in['meta_cost'] ?? 0));
        $tiktok = max(0, (int) ($in['c1'] ?? $in['tiktok_cost'] ?? 0));

        $model    = new AdSpendModel();
        $existing = $model->where('spend_date', $spendDate)->first();

        if ($existing) {
            $model->update($existing['id'], [
                'meta_cost'   => $meta,
                'tiktok_cost' => $tiktok,
            ]);
            $id = (int) $existing['id'];
        } else {
            $id = (int) $model->insert([
                'spend_date'  => $spendDate,
                'meta_cost'   => $meta,
                'tiktok_cost' => $tiktok,
            ], true);
        }

        return $this->jsonOk([
            'ad_spend' => $model->find($id),
            'day_num'  => $this->toDayNum($spendDate),
        ]);
    }

    public function deleteAdSpend(int $id): ResponseInterface
    {
        if ($denied = $this->guardMarketing()) {
            return $denied;
        }

        $model = new AdSpendModel();
        if (! $model->find($id)) {
            return $this->jsonError('Data biaya iklan tidak ditemukan.', 404);
        }
        $model->delete($id);

        return $this->jsonOk(['deleted_id' => $id]);
    }

    // ------------------------------------------------------------------
    // MARKETING CONTENTS CRUD (Konten ASTA)
    // ------------------------------------------------------------------

    public function listContents(): ResponseInterface
    {
        if ($denied = $this->guardMarketing()) {
            return $denied;
        }

        $rows = (new MarketingContentModel())->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk(['contents' => $rows]);
    }

    public function createContent(): ResponseInterface
    {
        if ($denied = $this->guardMarketing()) {
            return $denied;
        }

        $in    = $this->input();
        $code  = strtoupper(trim((string) ($in['code'] ?? '')));
        $title = trim((string) ($in['title'] ?? ''));

        if ($code === '' || $title === '') {
            return $this->jsonError('Kode dan judul konten wajib diisi.');
        }

        $model = new MarketingContentModel();
        if ($model->where('code', $code)->first()) {
            return $this->jsonError('Kode konten sudah ada.');
        }

        $id = $model->insert([
            'code'        => $code,
            'title'       => $title,
            'format'      => trim((string) ($in['format'] ?? 'Feed')),
            'is_approved' => ! empty($in['ok']) || ! empty($in['is_approved']) ? 1 : 0,
            'is_live'     => ! empty($in['live']) || ! empty($in['is_live']) ? 1 : 0,
        ], true);

        return $this->jsonOk(['content' => $model->find($id)], 201);
    }

    public function updateContent(int $id): ResponseInterface
    {
        if ($denied = $this->guardMarketing()) {
            return $denied;
        }

        $model = new MarketingContentModel();
        $row   = $model->find($id);
        if (! $row) {
            return $this->jsonError('Konten tidak ditemukan.', 404);
        }

        $in     = $this->input();
        $update = [];

        if (array_key_exists('ok', $in) || array_key_exists('is_approved', $in)) {
            $update['is_approved'] = ! empty($in['ok'] ?? $in['is_approved']) ? 1 : 0;
        }
        if (array_key_exists('live', $in) || array_key_exists('is_live', $in)) {
            $update['is_live'] = ! empty($in['live'] ?? $in['is_live']) ? 1 : 0;
        }
        if (isset($in['title']) && trim((string) $in['title']) !== '') {
            $update['title'] = trim((string) $in['title']);
        }
        if (isset($in['format']) && trim((string) $in['format']) !== '') {
            $update['format'] = trim((string) $in['format']);
        }

        if ($update !== []) {
            $model->update($id, $update);
        }

        return $this->jsonOk(['content' => $model->find($id)]);
    }

    public function deleteContent(int $id): ResponseInterface
    {
        if ($denied = $this->guardMarketing()) {
            return $denied;
        }

        $model = new MarketingContentModel();
        if (! $model->find($id)) {
            return $this->jsonError('Konten tidak ditemukan.', 404);
        }
        $model->delete($id);

        return $this->jsonOk(['deleted_id' => $id]);
    }
}
