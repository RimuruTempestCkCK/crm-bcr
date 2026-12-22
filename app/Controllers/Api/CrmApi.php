<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\AdSpendModel;
use App\Models\LeadLogModel;
use App\Models\LeadModel;
use App\Models\MarketingContentModel;
use App\Models\SalesTargetModel;
use App\Models\UnitModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class CrmApi extends BaseController
{
    private const STAGES = [
        'Baru',
        'Dihubungi',
        'Terkualifikasi',
        'Janji kunjungan',
        'Sudah berkunjung',
        'Negosiasi',
        'Booking',
        'Terjual',
        'Serah terima',
        'Tidak lanjut',
        'Batal booking',
    ];

    private const TEAM = [
        'Nadia Putri',
        'Arif Rahman',
        'Dina Safitri',
        'Rizky Pratama',
    ];

    private const CHANNELS = [
        'Meta Ads',
        'TikTok Ads',
        'Website',
        'Event',
        'Referensi',
    ];

    private function jsonOk(array $payload = [], int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(array_merge($payload, [
            'ok'        => true,
            'csrf_hash' => csrf_hash(),
        ]));
    }

    private function jsonError(string $message, int $status = 422): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON([
            'ok'        => false,
            'message'   => $message,
            'csrf_hash' => csrf_hash(),
        ]);
    }

    private function input(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json)) {
            return $json;
        }

        return $this->request->getPost() ?: [];
    }

    private function toDayNum(?string $date): ?int
    {
        if (! $date) {
            return null;
        }
        $ts = strtotime($date . ' 00:00:00 UTC');

        return $ts === false ? null : (int) floor($ts / 86400);
    }

    private function fromDayInput($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return gmdate('Y-m-d', ((int) $value) * 86400);
        }
        $str = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
            return $str;
        }
        $ts = strtotime($str);

        return $ts === false ? null : date('Y-m-d', $ts);
    }

    private function formatLead(array $row, array $logs): array
    {
        return [
            'id'       => (int) $row['id'],
            'name'     => $row['name'],
            'phone'    => $row['phone'],
            'src'      => (int) $row['source'],
            'pic'      => (int) $row['pic_index'],
            's'        => (int) $row['stage'],
            'c'        => $this->toDayNum($row['created_date']),
            'visit'    => $this->toDayNum($row['visit_date']),
            'b'        => $this->toDayNum($row['booking_date']),
            'sold'     => $this->toDayNum($row['sold_date']),
            'handover' => $this->toDayNum($row['handover_date']),
            'cancel'   => $this->toDayNum($row['cancel_date']),
            'unit'     => $row['unit_code'] ?? '',
            'mode'     => (int) $row['payment_mode'],
            'price'    => (int) $row['price'],
            'paid'     => (int) $row['paid'],
            'bank'     => $row['bank'] ?? '',
            'loan'     => $row['loan_status'] ?? '',
            'due'      => $this->toDayNum($row['due_date']),
            'next'     => $this->toDayNum($row['next_date']),
            'action'   => $row['next_action'] ?? '',
            'time'     => $row['next_time'] ?? '',
            'budget'   => (int) $row['budget'],
            'logs'     => array_map(fn (array $l): array => [
                'd' => $this->toDayNum($l['log_date']),
                't' => $l['note'],
            ], $logs),
        ];
    }

    private function currentRole(): string
    {
        $uid = (int) session()->get('user_id');
        if ($uid > 0) {
            $row = (new UserModel())->select('role, is_active')->find($uid);
            if ($row && (int) $row['is_active'] === 1 && in_array($row['role'], ['Superadmin', 'Admin'], true)) {
                session()->set('user_role', $row['role']);

                return $row['role'];
            }
        }

        return (string) (session()->get('user_role') ?? 'Admin');
    }

    private function isSuperadmin(): bool
    {
        return $this->currentRole() === 'Superadmin';
    }

    private function forbidNonSuperadmin(): ?ResponseInterface
    {
        if (! $this->isSuperadmin()) {
            return $this->jsonError('Akses ditolak. Hanya Superadmin yang dapat mengelola akun, role, atau kata sandi pengguna.', 403);
        }

        return null;
    }

    private function getSalesRows(): array
    {
        return (new SalesTargetModel())
            ->where('pic_name !=', 'Cadangan Tim')
            ->orderBy('pic_index', 'ASC')
            ->findAll();
    }

    private function getSalesNames(): array
    {
        $rows  = $this->getSalesRows();
        $names = array_values(array_filter(array_map(
            static fn (array $r): string => trim((string) ($r['pic_name'] ?? '')),
            $rows
        )));

        return $names !== [] ? $names : self::TEAM;
    }

    private function getTargetValues(): array
    {
        $rows = $this->getSalesRows();

        return $rows !== []
            ? array_map(static fn (array $r): int => (int) $r['target_units'], $rows)
            : [4, 4, 4, 4];
    }

    private function buildSnapshot(): array
    {
        $leadModel    = new LeadModel();
        $logModel     = new LeadLogModel();
        $spendModel   = new AdSpendModel();
        $contentModel = new MarketingContentModel();
        $targetModel  = new SalesTargetModel();
        $unitModel    = new UnitModel();
        $userModel    = new UserModel();

        $leads = $leadModel->orderBy('id', 'ASC')->findAll();
        $logs  = $logModel->orderBy('id', 'ASC')->findAll();

        $logsByLead = [];
        foreach ($logs as $log) {
            $logsByLead[(int) $log['lead_id']][] = $log;
        }

        $formattedLeads = array_map(
            fn (array $row): array => $this->formatLead($row, $logsByLead[(int) $row['id']] ?? []),
            $leads
        );

        $rawSpends = $spendModel->orderBy('spend_date', 'DESC')->findAll();
        $spends    = array_map(
            fn (array $s): array => [
                $this->toDayNum($s['spend_date']),
                (int) $s['meta_cost'],
                (int) $s['tiktok_cost'],
            ],
            $rawSpends
        );
        $adSpends = array_map(
            fn (array $s): array => [
                'id'          => (int) $s['id'],
                'spend_date'  => $s['spend_date'],
                'day_num'     => $this->toDayNum($s['spend_date']),
                'meta_cost'   => (int) $s['meta_cost'],
                'tiktok_cost' => (int) $s['tiktok_cost'],
            ],
            $rawSpends
        );

        $contents = array_map(
            static fn (array $c): array => [
                'id'     => (int) $c['id'],
                'code'   => $c['code'],
                't'      => $c['title'],
                'format' => $c['format'],
                'ok'     => (bool) $c['is_approved'],
                'live'   => (bool) $c['is_live'],
            ],
            $contentModel->orderBy('id', 'ASC')->findAll()
        );

        $salesRows = $this->getSalesRows();
        $sales     = $this->getSalesNames();
        $target    = $this->getTargetValues();

        $units = $unitModel->orderBy('code', 'ASC')->findAll();
        $users = $userModel
            ->select('id, name, email, role, is_active, created_at')
            ->orderBy('id', 'ASC')
            ->findAll();

        return [
            'leads'        => $formattedLeads,
            'spend'        => $spends,
            'adSpends'     => $adSpends,
            'content'      => $contents,
            'target'       => $target,
            'sales'        => $sales,
            'salesList'    => $salesRows,
            'users'        => $users,
            'units'        => array_map(static fn (array $u): string => $u['code'], $units),
            'unitList'     => $units,
            'isSuperadmin' => $this->isSuperadmin(),
            'userRole'     => $this->currentRole(),
        ];
    }

    public function bootstrap(): ResponseInterface
    {
        return $this->jsonOk($this->buildSnapshot());
    }

    // ------------------------------------------------------------------
    // LEADS CRUD (Prospek, Agenda, Transaksi & KPR)
    // ------------------------------------------------------------------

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
        if ($leadModel->where('phone', $phone)->first()) {
            return $this->jsonError('Nomor sudah ada. Telusuri kontak ' . $phone . ' di menu Prospek.');
        }

        $src      = (int) ($in['src'] ?? 0);
        $pic      = (int) ($in['pic'] ?? 0);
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
            'note'     => 'Prospek baru · ' . ($note !== '' ? $note : (self::CHANNELS[$src] ?? 'Meta Ads')),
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
            $occupied = $leadModel
                ->where('unit_code', $unitCode)
                ->whereIn('stage', [6, 7, 8])
                ->where('id !=', $id)
                ->first();
            if ($occupied) {
                return $this->jsonError('Unit sudah dipilih. Pilih unit lain.');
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
            self::TEAM[$pic] ?? 'Sales',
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
            'note'     => implode(' · ', $logParts),
        ]);

        $db->transComplete();

        if (! $db->transStatus()) {
            return $this->jsonError('Gagal memperbarui prospek.', 500);
        }

        $fresh = $leadModel->find($id);
        $logs  = $logModel->where('lead_id', $id)->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk([
            'lead' => $this->formatLead($fresh, $logs),
        ]);
    }

    public function deleteLead(int $id): ResponseInterface
    {
        $leadModel = new LeadModel();
        $lead      = $leadModel->find($id);
        if (! $lead) {
            return $this->jsonError('Prospek tidak ditemukan.', 404);
        }

        $db = Database::connect();
        $db->transStart();

        if (! empty($lead['unit_code']) && in_array((int) $lead['stage'], [6, 7, 8], true)) {
            (new UnitModel())->where('code', $lead['unit_code'])->set(['status' => 'Tersedia'])->update();
        }
        $leadModel->delete($id);

        $db->transComplete();

        return $this->jsonOk(['deleted_id' => $id]);
    }

    // ------------------------------------------------------------------
    // UNITS CRUD (Stok Unit)
    // ------------------------------------------------------------------

    public function listUnits(): ResponseInterface
    {
        $units = (new UnitModel())->orderBy('code', 'ASC')->findAll();

        return $this->jsonOk(['units' => $units]);
    }

    public function createUnit(): ResponseInterface
    {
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
        $unitModel = new UnitModel();
        $unit      = $unitModel->find($id);
        if (! $unit) {
            return $this->jsonError('Unit tidak ditemukan.', 404);
        }

        $in   = $this->input();
        $data = array_filter([
            'unit_type'  => isset($in['unit_type']) ? trim((string) $in['unit_type']) : null,
            'base_price' => isset($in['base_price']) ? max(0, (int) $in['base_price']) : null,
            'status'     => isset($in['status']) ? trim((string) $in['status']) : null,
            'notes'      => isset($in['notes']) ? trim((string) $in['notes']) : null,
        ], static fn ($v): bool => $v !== null);

        if ($data !== []) {
            $unitModel->update($id, $data);
        }

        return $this->jsonOk(['unit' => $unitModel->find($id)]);
    }

    public function deleteUnit(int $id): ResponseInterface
    {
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

    // ------------------------------------------------------------------
    // AD SPENDS CRUD (Biaya Iklan)
    // ------------------------------------------------------------------

    public function listAdSpends(): ResponseInterface
    {
        $rows = (new AdSpendModel())->orderBy('spend_date', 'DESC')->findAll();

        return $this->jsonOk(['ad_spends' => $rows]);
    }

    public function saveAdSpend(): ResponseInterface
    {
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
        $rows = (new MarketingContentModel())->orderBy('id', 'ASC')->findAll();

        return $this->jsonOk(['contents' => $rows]);
    }

    public function createContent(): ResponseInterface
    {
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
        $model = new MarketingContentModel();
        if (! $model->find($id)) {
            return $this->jsonError('Konten tidak ditemukan.', 404);
        }
        $model->delete($id);

        return $this->jsonOk(['deleted_id' => $id]);
    }

    // ------------------------------------------------------------------
    // SALES TARGETS CRUD (Target Penjualan)
    // ------------------------------------------------------------------

    public function listTargets(): ResponseInterface
    {
        $rows = (new SalesTargetModel())->orderBy('pic_index', 'ASC')->findAll();

        return $this->jsonOk(['targets' => $rows]);
    }

    public function saveTargets(): ResponseInterface
    {
        $in      = $this->input();
        $model   = new SalesTargetModel();
        $month   = date('Y-m');
        $sales   = $this->getSalesNames();
        $targets = [];

        for ($i = 0, $n = count($sales); $i < $n; $i++) {
            $val = max(1, (int) ($in['t' . $i] ?? ($in['targets'][$i] ?? 4)));
            $row = $model->where('pic_index', $i)->first();
            if ($row) {
                $model->update($row['id'], [
                    'pic_name'     => $sales[$i],
                    'target_units' => $val,
                    'period_month' => $month,
                ]);
            } else {
                $model->insert([
                    'pic_index'    => $i,
                    'pic_name'     => $sales[$i],
                    'target_units' => $val,
                    'period_month' => $month,
                ]);
            }
            $targets[] = $val;
        }

        return $this->jsonOk(['target' => $targets]);
    }

    // ------------------------------------------------------------------
    // USERS & SALES CRUD
    // ------------------------------------------------------------------

    public function listUsers(): ResponseInterface
    {
        $users = (new UserModel())
            ->select('id, name, email, role, is_active, created_at')
            ->orderBy('id', 'ASC')
            ->findAll();

        return $this->jsonOk([
            'users' => $users,
            'sales' => $this->getSalesNames(),
        ]);
    }

    public function createUser(): ResponseInterface
    {
        if ($denied = $this->forbidNonSuperadmin()) {
            return $denied;
        }

        $in       = $this->input();
        $name     = trim((string) ($in['name'] ?? ''));
        $email    = strtolower(trim((string) ($in['email'] ?? '')));
        $role     = trim((string) ($in['role'] ?? 'Admin'));
        $password = (string) ($in['password'] ?? '');
        $active   = isset($in['is_active']) ? (int) (bool) $in['is_active'] : 1;

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->jsonError('Nama dan email yang valid wajib diisi.');
        }
        if (strlen($password) < 4) {
            return $this->jsonError('Kata sandi minimal 4 karakter.');
        }
        if (! in_array($role, ['Superadmin', 'Admin'], true)) {
            return $this->jsonError('Peran user hanya boleh Superadmin atau Admin.');
        }

        $model = new UserModel();
        if ($model->where('email', $email)->first()) {
            return $this->jsonError('Email sudah terdaftar.');
        }

        $id = $model->insert([
            'name'      => $name,
            'email'     => $email,
            'role'      => $role,
            'password'  => $password,
            'is_active' => $active,
        ], true);

        $user = $model->select('id, name, email, role, is_active, created_at')->find($id);

        return $this->jsonOk([
            'user'  => $user,
            'sales' => $this->getSalesNames(),
        ], 201);
    }

    public function updateUser(int $id): ResponseInterface
    {
        if ($denied = $this->forbidNonSuperadmin()) {
            return $denied;
        }

        $model = new UserModel();
        $user  = $model->find($id);
        if (! $user) {
            return $this->jsonError('User tidak ditemukan.', 404);
        }

        $in     = $this->input();
        $name   = trim((string) ($in['name'] ?? $user['name']));
        $email  = strtolower(trim((string) ($in['email'] ?? $user['email'])));
        $role   = trim((string) ($in['role'] ?? $user['role']));
        $active = array_key_exists('is_active', $in)
            ? (((string) $in['is_active'] === '1' || $in['is_active'] === true || $in['is_active'] === 1) ? 1 : 0)
            : (int) $user['is_active'];

        if ((int) session()->get('user_id') === $id && $active === 0) {
            return $this->jsonError('Tidak dapat menonaktifkan akun yang sedang digunakan.');
        }

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->jsonError('Nama dan email yang valid wajib diisi.');
        }
        if (! in_array($role, ['Superadmin', 'Admin'], true)) {
            return $this->jsonError('Peran user hanya boleh Superadmin atau Admin.');
        }
        $dup = $model->where('email', $email)->where('id !=', $id)->first();
        if ($dup) {
            return $this->jsonError('Email sudah digunakan user lain.');
        }

        $update = [
            'name'      => $name,
            'email'     => $email,
            'role'      => $role,
            'is_active' => $active,
        ];

        $password = (string) ($in['password'] ?? '');
        if ($password !== '') {
            if (strlen($password) < 4) {
                return $this->jsonError('Kata sandi baru minimal 4 karakter.');
            }
            $update['password'] = $password;
        }

        $model->update($id, $update);
        $fresh = $model->select('id, name, email, role, is_active, created_at')->find($id);

        return $this->jsonOk([
            'user'  => $fresh,
            'sales' => $this->getSalesNames(),
        ]);
    }

    public function deleteUser(int $id): ResponseInterface
    {
        if ($denied = $this->forbidNonSuperadmin()) {
            return $denied;
        }

        if ((int) session()->get('user_id') === $id) {
            return $this->jsonError('Tidak dapat menghapus akun yang sedang digunakan.');
        }

        $model = new UserModel();
        if (! $model->find($id)) {
            return $this->jsonError('User tidak ditemukan.', 404);
        }

        $model->delete($id);

        return $this->jsonOk([
            'deleted_id' => $id,
            'sales'      => $this->getSalesNames(),
        ]);
    }

    // ------------------------------------------------------------------
    // SALES TEAM CRUD (Karyawan Sales & Target)
    // ------------------------------------------------------------------

    public function listSales(): ResponseInterface
    {
        return $this->jsonOk([
            'salesList' => $this->getSalesRows(),
            'sales'     => $this->getSalesNames(),
            'target'    => $this->getTargetValues(),
        ]);
    }

    public function createSale(): ResponseInterface
    {
        $in     = $this->input();
        $name   = trim((string) ($in['pic_name'] ?? ''));
        $target = max(1, (int) ($in['target_units'] ?? 4));
        $month  = trim((string) ($in['period_month'] ?? date('Y-m'))) ?: date('Y-m');

        if ($name === '') {
            return $this->jsonError('Nama sales wajib diisi.');
        }

        $model = new SalesTargetModel();
        if ($model->where('pic_name', $name)->first()) {
            return $this->jsonError('Nama sales sudah terdaftar.');
        }

        $maxRow  = $model->selectMax('pic_index')->first();
        $nextIdx = $maxRow && $maxRow['pic_index'] !== null ? ((int) $maxRow['pic_index'] + 1) : 0;

        $id = $model->insert([
            'pic_index'    => $nextIdx,
            'pic_name'     => $name,
            'target_units' => $target,
            'period_month' => $month,
        ], true);

        return $this->jsonOk([
            'sale'      => $model->find($id),
            'salesList' => $this->getSalesRows(),
            'sales'     => $this->getSalesNames(),
            'target'    => $this->getTargetValues(),
        ], 201);
    }

    public function updateSale(int $id): ResponseInterface
    {
        $model = new SalesTargetModel();
        $row   = $model->find($id);
        if (! $row) {
            return $this->jsonError('Data sales tidak ditemukan.', 404);
        }

        $in     = $this->input();
        $name   = trim((string) ($in['pic_name'] ?? $row['pic_name']));
        $target = max(1, (int) ($in['target_units'] ?? $row['target_units']));
        $month  = trim((string) ($in['period_month'] ?? $row['period_month'])) ?: date('Y-m');

        if ($name === '') {
            return $this->jsonError('Nama sales wajib diisi.');
        }
        $dup = $model->where('pic_name', $name)->where('id !=', $id)->first();
        if ($dup) {
            return $this->jsonError('Nama sales sudah digunakan.');
        }

        $model->update($id, [
            'pic_name'     => $name,
            'target_units' => $target,
            'period_month' => $month,
        ]);

        return $this->jsonOk([
            'sale'      => $model->find($id),
            'salesList' => $this->getSalesRows(),
            'sales'     => $this->getSalesNames(),
            'target'    => $this->getTargetValues(),
        ]);
    }

    public function deleteSale(int $id): ResponseInterface
    {
        $model = new SalesTargetModel();
        $row   = $model->find($id);
        if (! $row) {
            return $this->jsonError('Data sales tidak ditemukan.', 404);
        }

        $hasLeads = (new LeadModel())->where('pic_index', (int) $row['pic_index'])->first();
        if ($hasLeads) {
            return $this->jsonError('Sales masih memiliki data prospek terkait. Pindahkan prospek terlebih dahulu.');
        }

        $model->delete($id);

        return $this->jsonOk([
            'deleted_id' => $id,
            'salesList'  => $this->getSalesRows(),
            'sales'      => $this->getSalesNames(),
            'target'     => $this->getTargetValues(),
        ]);
    }
}
