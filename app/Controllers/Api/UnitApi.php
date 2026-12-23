<?php

namespace App\Controllers\Api;

use App\Models\BookingModel;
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

        $defPrice = (int) ($this->getSettingsMap()['default_unit_base_price_rp'] ?? 1215000000);
        $id       = $unitModel->insert([
            'code'          => $code,
            'project_name'  => trim((string) ($in['project_name'] ?? 'Bumi Citra Regency')) ?: 'Bumi Citra Regency',
            'cluster_name'  => trim((string) ($in['cluster_name'] ?? 'Asoka')) ?: 'Asoka',
            'block'         => strtoupper(trim((string) ($in['block'] ?? substr($code, 0, 1)))),
            'unit_type'     => trim((string) ($in['unit_type'] ?? '45/90')),
            'land_area'     => max(1, (int) ($in['land_area'] ?? 90)),
            'building_area' => max(1, (int) ($in['building_area'] ?? 45)),
            'base_price'    => max(0, (int) ($in['base_price'] ?? $defPrice)),
            'status'        => trim((string) ($in['status'] ?? 'Tersedia')),
            'notes'         => trim((string) ($in['notes'] ?? '')),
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

        $soldLead = (new LeadModel())
            ->where('unit_code', $unit['code'])
            ->whereIn('stage', [7, 8])
            ->first();
        $soldBook = (new BookingModel())
            ->where('unit_code', $unit['code'])
            ->where('approval_status', 'Won')
            ->whereIn('deal_stage', ['Sold', 'Handover'])
            ->first();
        if (in_array($unit['status'] ?? '', ['Terjual', 'Serah terima'], true) || $soldLead || $soldBook) {
            return $this->jsonError('Unit yang sudah Sold tidak dapat diedit lagi.');
        }

        $in   = $this->input();
        $data = array_filter([
            'project_name'  => isset($in['project_name']) && trim((string) $in['project_name']) !== '' ? trim((string) $in['project_name']) : null,
            'cluster_name'  => isset($in['cluster_name']) && trim((string) $in['cluster_name']) !== '' ? trim((string) $in['cluster_name']) : null,
            'block'         => isset($in['block']) && trim((string) $in['block']) !== '' ? strtoupper(trim((string) $in['block'])) : null,
            'unit_type'     => isset($in['unit_type']) ? trim((string) $in['unit_type']) : null,
            'land_area'     => isset($in['land_area']) ? max(1, (int) $in['land_area']) : null,
            'building_area' => isset($in['building_area']) ? max(1, (int) $in['building_area']) : null,
            'base_price'    => isset($in['base_price']) ? max(0, (int) $in['base_price']) : null,
            'status'        => isset($in['status']) ? trim((string) $in['status']) : null,
            'notes'         => isset($in['notes']) ? trim((string) $in['notes']) : null,
        ], static fn ($v): bool => $v !== null);

        $occupied = (new LeadModel())
            ->where('unit_code', $unit['code'])
            ->whereIn('stage', [6, 7, 8])
            ->first();
        $activeBook = (new BookingModel())
            ->where('unit_code', $unit['code'])
            ->whereIn('approval_status', ['Pending', 'Won'])
            ->first();
        if ($activeBook) {
            $data['status'] = ($activeBook['approval_status'] ?? '') === 'Pending'
                ? 'Pending Booking'
                : match ($activeBook['deal_stage'] ?? 'Booked') {
                    'Sold'     => 'Terjual',
                    'Handover' => 'Serah terima',
                    default    => 'Booking',
                };
        } elseif ($occupied) {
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
        $activeBook = (new BookingModel())
            ->where('unit_code', $unit['code'])
            ->whereIn('approval_status', ['Pending', 'Won'])
            ->first();
        if ($occupied || $activeBook) {
            return $this->jsonError('Unit sedang terikat pengajuan/transaksi aktif.');
        }

        $unitModel->delete($id);

        return $this->jsonOk(['deleted_id' => $id]);
    }
}
