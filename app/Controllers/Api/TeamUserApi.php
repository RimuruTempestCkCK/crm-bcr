<?php

namespace App\Controllers\Api;

use App\Models\LeadModel;
use App\Models\SalesTargetModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class TeamUserApi extends BaseApiController
{
    public function listTargets(): ResponseInterface
    {
        if ($denied = $this->forbidSales()) {
            return $denied;
        }

        $rows = (new SalesTargetModel())->orderBy('pic_index', 'ASC')->findAll();

        return $this->jsonOk(['targets' => $rows]);
    }

    public function saveTargets(): ResponseInterface
    {
        if ($denied = $this->forbidSales()) {
            return $denied;
        }

        $in    = $this->input();
        $model = new SalesTargetModel();
        $month = date('Y-m');
        $rows  = $this->getSalesRows();

        foreach ($rows as $idx => $row) {
            $pIdx = (int) $row['pic_index'];
            $raw  = $in['t' . $pIdx] ?? $in['targets'][$pIdx] ?? $in['t' . $idx] ?? $row['target_units'];
            $val  = max(1, (int) $raw);
            $model->update($row['id'], [
                'target_units' => $val,
                'period_month' => $month,
            ]);
        }

        return $this->jsonOk([
            'target'    => $this->getTargetValues(),
            'salesList' => $this->getSalesRows(),
            'sales'     => $this->getSalesNames(),
        ]);
    }

    // ------------------------------------------------------------------
    // USERS & SALES CRUD
    // ------------------------------------------------------------------

    public function listUsers(): ResponseInterface
    {
        if ($denied = $this->forbidSales()) {
            return $denied;
        }

        $users = array_map(
            static function (array $u): array {
                $u['role']           = self::normalizeRole($u['role'] ?? null) ?: ($u['role'] ?? '');
                $u['manager_id']     = $u['manager_id'] !== null ? (int) $u['manager_id'] : null;
                $u['approver_stage'] = $u['approver_stage'] !== null ? (int) $u['approver_stage'] : null;

                return $u;
            },
            (new UserModel())
                ->select('id, name, email, role, is_active, manager_id, approver_stage, team_label, created_at')
                ->orderBy('id', 'ASC')
                ->findAll()
        );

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
        if (! in_array($role, ['Superadmin', 'Admin', 'Manager', 'Approver', 'Sales'], true)) {
            return $this->jsonError('Peran user hanya boleh Superadmin, Admin, Manager, Approver, atau Sales.');
        }

        $managerId     = $role === 'Sales' && ! empty($in['manager_id']) ? (int) $in['manager_id'] : null;
        $approverStage = $role === 'Approver' ? max(1, min(3, (int) ($in['approver_stage'] ?? 1))) : null;
        $teamLabel     = $role === 'Manager'
            ? (trim((string) ($in['team_label'] ?? '')) ?: ('Tim ' . $name))
            : ($role === 'Approver' ? (self::APPROVER_LABELS[$approverStage] ?? 'GM') : null);

        $model = new UserModel();
        if ($model->where('email', $email)->first()) {
            return $this->jsonError('Email sudah terdaftar.');
        }

        $id = $model->insert([
            'name'           => $name,
            'email'          => $email,
            'role'           => $role,
            'password'       => $password,
            'is_active'      => $active,
            'manager_id'     => $managerId,
            'approver_stage' => $approverStage,
            'team_label'     => $teamLabel,
        ], true);

        if ($role === 'Sales') {
            $this->syncSalesTargetForUser($name);
        }

        $user = $model->select('id, name, email, role, is_active, manager_id, approver_stage, team_label, created_at')->find($id);

        return $this->jsonOk([
            'user'      => $user,
            'salesList' => $this->getSalesRows(),
            'sales'     => $this->getSalesNames(),
            'target'    => $this->getTargetValues(),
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
        if ((int) session()->get('user_id') === $id && $role !== 'Superadmin') {
            return $this->jsonError('Tidak dapat mengubah peran akun Superadmin yang sedang digunakan.');
        }

        if ($name === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->jsonError('Nama dan email yang valid wajib diisi.');
        }
        if (! in_array($role, ['Superadmin', 'Admin', 'Manager', 'Approver', 'Sales'], true)) {
            return $this->jsonError('Peran user hanya boleh Superadmin, Admin, Manager, Approver, atau Sales.');
        }
        $dup = $model->where('email', $email)->where('id !=', $id)->first();
        if ($dup) {
            return $this->jsonError('Email sudah digunakan user lain.');
        }

        $managerId     = $role === 'Sales' && ! empty($in['manager_id']) ? (int) $in['manager_id'] : null;
        $approverStage = $role === 'Approver' ? max(1, min(3, (int) ($in['approver_stage'] ?? ($user['approver_stage'] ?? 1)))) : null;
        $teamLabel     = $role === 'Manager'
            ? (trim((string) ($in['team_label'] ?? ($user['team_label'] ?? ''))) ?: ('Tim ' . $name))
            : ($role === 'Approver' ? (self::APPROVER_LABELS[$approverStage] ?? 'GM') : null);

        $update = [
            'name'           => $name,
            'email'          => $email,
            'role'           => $role,
            'is_active'      => $active,
            'manager_id'     => $managerId,
            'approver_stage' => $approverStage,
            'team_label'     => $teamLabel,
        ];

        $password = (string) ($in['password'] ?? '');
        if ($password !== '') {
            if (strlen($password) < 4) {
                return $this->jsonError('Kata sandi baru minimal 4 karakter.');
            }
            $update['password'] = $password;
        }

        $model->update($id, $update);
        if ($role === 'Sales') {
            $this->syncSalesTargetForUser($name, $user['role'] === 'Sales' ? (string) $user['name'] : null);
        }
        if ((int) session()->get('user_id') === $id) {
            session()->set('user_name', $name);
        }
        $fresh = $model->select('id, name, email, role, is_active, manager_id, approver_stage, team_label, created_at')->find($id);

        return $this->jsonOk([
            'user'      => $fresh,
            'salesList' => $this->getSalesRows(),
            'sales'     => $this->getSalesNames(),
            'target'    => $this->getTargetValues(),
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
            'salesList'  => $this->getSalesRows(),
            'sales'      => $this->getSalesNames(),
            'target'     => $this->getTargetValues(),
        ]);
    }

    // ------------------------------------------------------------------
    // SALES TEAM CRUD (Karyawan Sales & Target)
    // ------------------------------------------------------------------

    public function listSales(): ResponseInterface
    {
        if ($denied = $this->forbidSales()) {
            return $denied;
        }

        return $this->jsonOk([
            'salesList' => $this->getSalesRows(),
            'sales'     => $this->getSalesNames(),
            'target'    => $this->getTargetValues(),
        ]);
    }

    public function createSale(): ResponseInterface
    {
        if ($denied = $this->forbidSales()) {
            return $denied;
        }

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
        if ($denied = $this->forbidSales()) {
            return $denied;
        }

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

        $oldName = trim((string) ($row['pic_name'] ?? ''));
        $model->update($id, [
            'pic_name'     => $name,
            'target_units' => $target,
            'period_month' => $month,
        ]);

        if ($oldName !== '' && strtolower($oldName) !== strtolower($name)) {
            $userModel  = new UserModel();
            $salesUsers = $userModel->where('role', 'Sales')->findAll();
            foreach ($salesUsers as $su) {
                if (strtolower(trim((string) ($su['name'] ?? ''))) === strtolower($oldName)) {
                    $userModel->update($su['id'], ['name' => $name]);
                }
            }
        }

        return $this->jsonOk([
            'sale'      => $model->find($id),
            'salesList' => $this->getSalesRows(),
            'sales'     => $this->getSalesNames(),
            'target'    => $this->getTargetValues(),
        ]);
    }

    public function deleteSale(int $id): ResponseInterface
    {
        if ($denied = $this->forbidSales()) {
            return $denied;
        }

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
