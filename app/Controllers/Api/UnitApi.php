<?php

namespace App\Controllers\Api;

use App\Models\LeadModel;
use App\Models\UnitModel;
use CodeIgniter\HTTP\ResponseInterface;

class UnitApi extends BaseApiController
{
    public function listUnits(): ResponseInterface
    {
        $units = $this->computeSyncedUnits();

        return $this->jsonOk(['units' => $units]);
    }

    public function createUnit(): ResponseInterface
    {
        if ($denied = $this->forbidSales('Sales hanya dapat melihat ketersediaan stok unit.')) {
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

        $id = $unitModel->insert([
            'code'       => $code,
            'block'      => strtoupper(trim((string) ($in['block'] ?? substr($code, 0, 1)))),
            'unit_type'  => trim((string) ($in['unit_type'] ?? '72/66')),
            'base_price' => max(0, (int) ($in['base_price'] ?? 900000000)),
            'status'     => trim((string) ($in['status'] ?? 'Tersedia')),
            'notes'      => trim((string) ($in['notes'] ?? '')),
        ], true);

        return $this->jsonOk(['unit' => $unitModel->find($id)], 201);
    }

    public function updateUnit(int $id): ResponseInterface
    {
        if ($denied = $this->forbidSales('Sales hanya dapat melihat ketersediaan stok unit.')) {
            return $denied;
        }

        $unitModel = new UnitModel();
        $unit      = $unitModel->find($id);
        if (! $unit) {
            return $this->jsonError('Unit tidak ditemukan.', 404);
        }

        $in   = $this->input();
        $data = array_filter([
            'block'      => isset($in['block']) && trim((string) $in['block']) !== '' ? strtoupper(trim((string) $in['block'])) : null,
            'unit_type'  => isset($in['unit_type']) ? trim((string) $in['unit_type']) : null,
            'base_price' => isset($in['base_price']) ? max(0, (int) $in['base_price']) : null,
            'status'     => isset($in['status']) ? trim((string) $in['status']) : null,
            'notes'      => isset($in['notes']) ? trim((string) $in['notes']) : null,
        ], static fn ($v): bool => $v !== null);

        $occupied = (new LeadModel())
            ->where('unit_code', $unit['code'])
            ->whereIn('stage', [6, 7, 8])
            ->first();
        if ($occupied) {
            $data['status'] = match ((int) $occupied['stage']) {
                6       => 'Booking',
                7       => 'Terjual',
                8       => 'Serah terima',
                default => $unit['status'],
            };
        }

        if ($data !== []) {
            $unitModel->update($id, $data);
        }

        return $this->jsonOk(['unit' => $unitModel->find($id)]);
    }

    public function deleteUnit(int $id): ResponseInterface
    {
        if ($denied = $this->forbidSales('Sales hanya dapat melihat ketersediaan stok unit.')) {
            return $denied;
        }

        $unitModel = new UnitModel();
        $unit      = $unitModel->find($id);
        if (! $unit) {
            return $this->jsonError('Unit tidak ditemukan.', 404);
        }

        $occupied = (new LeadModel())
            ->where('unit_code', $unit['code'])
            ->whereIn('stage', [6, 7, 8])
            ->first();
        if ($occupied) {
            return $this->jsonError('Unit sedang terikat transaksi aktif.');
        }

        $unitModel->delete($id);

        return $this->jsonOk(['deleted_id' => $id]);
    }
}
