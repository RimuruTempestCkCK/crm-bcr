<?php

namespace App\Controllers\Api;

use App\Models\SettingModel;
use CodeIgniter\HTTP\ResponseInterface;

class SettingsApi extends BaseApiController
{
    public function getSettings(): ResponseInterface
    {
        return $this->jsonOk([
            'settings'        => $this->getSettingsMap(),
            'canEditSettings' => $this->canEditSettings(),
        ]);
    }

    public function saveSettings(): ResponseInterface
    {
        if (! $this->canEditSettings()) {
            return $this->jsonError(
                'Akses ditolak. Hanya Superadmin atau Management (Approver Tahap 3) yang dapat mengubah tarif & parameter perhitungan.',
                403
            );
        }

        $in      = $this->input();
        $current = $this->getSettingsMap();

        $ppnRate   = isset($in['ppn_rate_percent']) ? (float) $in['ppn_rate_percent'] : $current['ppn_rate_percent'];
        $inclPpn   = array_key_exists('price_includes_ppn', $in)
            ? (! empty($in['price_includes_ppn']) && $in['price_includes_ppn'] !== '0' ? '1' : '0')
            : ($current['price_includes_ppn'] ? '1' : '0');
        $closeFee  = isset($in['closing_fee_rp']) ? max(0, (int) $in['closing_fee_rp']) : $current['closing_fee_rp'];
        $wonBonus  = isset($in['won_bonus_percent']) ? (float) $in['won_bonus_percent'] : $current['won_bonus_percent'];
        $bookFee   = isset($in['default_booking_fee_rp']) ? max(0, (int) $in['default_booking_fee_rp']) : $current['default_booking_fee_rp'];
        $basePrice = isset($in['default_unit_base_price_rp']) ? max(0, (int) $in['default_unit_base_price_rp']) : $current['default_unit_base_price_rp'];
        $defTarget = isset($in['default_sales_target_units']) ? max(1, (int) $in['default_sales_target_units']) : $current['default_sales_target_units'];
        $fuDays    = isset($in['followup_reminder_days']) ? max(1, (int) $in['followup_reminder_days']) : $current['followup_reminder_days'];
        $agingDays = isset($in['lead_aging_days']) ? max(1, (int) $in['lead_aging_days']) : $current['lead_aging_days'];
        $slaHours  = isset($in['approval_sla_hours']) ? max(1, (int) $in['approval_sla_hours']) : $current['approval_sla_hours'];
        $convMode  = trim((string) ($in['conversion_formula_mode'] ?? $current['conversion_formula_mode']));

        if ($ppnRate < 0 || $ppnRate > 100) {
            return $this->jsonError('Tarif PPN harus antara 0% sampai 100%.');
        }
        if ($wonBonus < 0 || $wonBonus > 100) {
            return $this->jsonError('Persentase Won Bonus harus antara 0% sampai 100%.');
        }
        if (! in_array($convMode, ['won_per_database', 'won_per_hot', 'booking_per_database'], true)) {
            return $this->jsonError('Rumus conversion rate tidak valid.');
        }

        $terms = $current['payment_terms'];
        if (isset($in['payment_terms'])) {
            $rawTerms = is_array($in['payment_terms'])
                ? $in['payment_terms']
                : preg_split('/\r?\n|,/', (string) $in['payment_terms']);
            $clean = array_values(array_filter(array_map('trim', (array) $rawTerms), static fn ($v): bool => $v !== ''));
            if ($clean === []) {
                return $this->jsonError('Minimal harus ada 1 pilihan Payment Term.');
            }
            $terms = $clean;
        }

        $sources = $current['data_sources'];
        if (isset($in['data_sources'])) {
            $rawSrc = is_array($in['data_sources'])
                ? $in['data_sources']
                : preg_split('/\r?\n|,/', (string) $in['data_sources']);
            $cleanSrc = array_values(array_filter(array_map('trim', (array) $rawSrc), static fn ($v): bool => $v !== ''));
            if ($cleanSrc === []) {
                return $this->jsonError('Minimal harus ada 1 Data Source.');
            }
            $sources = $cleanSrc;
        }

        $pairs = [
            'ppn_rate_percent'           => (string) $ppnRate,
            'price_includes_ppn'         => $inclPpn,
            'closing_fee_rp'             => (string) $closeFee,
            'won_bonus_percent'          => (string) $wonBonus,
            'default_booking_fee_rp'     => (string) $bookFee,
            'default_unit_base_price_rp' => (string) $basePrice,
            'default_sales_target_units' => (string) $defTarget,
            'followup_reminder_days'     => (string) $fuDays,
            'lead_aging_days'            => (string) $agingDays,
            'approval_sla_hours'         => (string) $slaHours,
            'conversion_formula_mode'    => $convMode,
            'payment_terms_json'         => json_encode($terms, JSON_UNESCAPED_UNICODE),
            'data_sources_json'          => json_encode($sources, JSON_UNESCAPED_UNICODE),
        ];

        $model = new SettingModel();
        $actor = (string) ($this->currentUser()['name'] ?? 'Superadmin');
        $now   = date('Y-m-d H:i:s');

        foreach ($pairs as $key => $val) {
            $existing = $model->where('setting_key', $key)->first();
            if ($existing) {
                $model->update($existing['id'], [
                    'setting_value'   => $val,
                    'updated_by_name' => $actor,
                    'updated_at'      => $now,
                ]);
            } else {
                $model->insert([
                    'setting_key'     => $key,
                    'setting_value'   => $val,
                    'updated_by_name' => $actor,
                    'updated_at'      => $now,
                ]);
            }
        }

        return $this->jsonOk([
            'settings'        => $this->getSettingsMap(),
            'canEditSettings' => $this->canEditSettings(),
        ]);
    }
}
