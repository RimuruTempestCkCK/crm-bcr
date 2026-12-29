<?php

namespace App\Controllers\Api;

use App\Libraries\ActivityLogger;
use App\Libraries\PasswordVault;
use App\Libraries\Workflow;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class UserApi extends BaseApiController
{
    public function index(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mengelola data user.')) {
            return $denied;
        }

        $rows = (new UserModel())
            ->select('id, name, username, role, password_encrypted, is_active, created_at, updated_at')
            ->orderBy('id', 'ASC')
            ->findAll();

        $users = array_map(static function (array $u): array {
            $role = Workflow::normalizeRole($u['role'] ?? '') ?: (string) ($u['role'] ?? '');

            return [
                'id'           => (int) $u['id'],
                'name'         => (string) $u['name'],
                'username'     => (string) $u['username'],
                'role'         => $role,
                'role_label'   => Workflow::roleLabel($role),
                'is_active'    => (int) $u['is_active'],
                'has_password' => ! empty($u['password_encrypted']),
                'created_at'   => $u['created_at'],
            ];
        }, $rows);

        return $this->jsonOk(['users' => $users]);
    }

    public function revealPassword(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat melihat password user.')) {
            return $denied;
        }

        $user = (new UserModel())
            ->select('id, username, password_encrypted')
            ->find($id);
        if (! $user) {
            return $this->jsonError('User tidak ditemukan.', 404);
        }

        $plain = PasswordVault::decrypt($user['password_encrypted'] ?? null);
        if ($plain === null) {
            return $this->jsonError('Password akun lama belum tersimpan untuk ditampilkan. Silakan atur ulang password user ini terlebih dahulu.');
        }

        ActivityLogger::log('USER', 'Lihat Password', "Admin melihat password akun @{$user['username']}", 'WARNING');

        return $this->jsonOk([
            'id'       => (int) $user['id'],
            'username' => (string) $user['username'],
            'password' => $plain,
        ]);
    }

    public function create(): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menambahkan user baru.')) {
            return $denied;
        }

        $in       = $this->input();
        $name     = trim((string) ($in['name'] ?? ''));
        $username = strtolower(trim((string) ($in['username'] ?? '')));
        $role     = Workflow::normalizeRole((string) ($in['role'] ?? ''));
        $password = (string) ($in['password'] ?? '');
        $active   = isset($in['is_active']) ? (int) (bool) $in['is_active'] : 1;

        if ($name === '' || $username === '') {
            return $this->jsonError('Nama lengkap dan username wajib diisi.');
        }
        if (! preg_match('/^[a-z0-9._-]{3,40}$/', $username)) {
            return $this->jsonError('Username hanya boleh huruf kecil, angka, titik, garis bawah, atau strip (3-40 karakter).');
        }
        if (! in_array($role, Workflow::ALL_ROLES, true)) {
            return $this->jsonError('Role tidak valid. Pilih Sales, SM, GM, DM, COO, Direksi, Finance, atau Admin.');
        }
        if (strlen($password) < 4) {
            return $this->jsonError('Password minimal 4 karakter.');
        }

        $model = new UserModel();
        if ($model->where('username', $username)->first()) {
            return $this->jsonError('Username "' . $username . '" sudah digunakan.');
        }

        $id = $model->insert([
            'name'               => $name,
            'username'           => $username,
            'email'              => null,
            'role'               => $role,
            'password_hash'      => password_hash($password, PASSWORD_DEFAULT),
            'password_encrypted' => PasswordVault::encrypt($password),
            'is_active'          => $active,
        ], true);

        ActivityLogger::log('USER', 'Tambah User', "Menambahkan user baru @{$username} ({$name}) dengan role {$role}.", 'INFO');

        return $this->jsonOk([
            'message' => 'User ' . $username . ' berhasil ditambahkan.',
            'user'    => [
                'id'           => (int) $id,
                'name'         => $name,
                'username'     => $username,
                'role'         => $role,
                'role_label'   => Workflow::roleLabel($role),
                'is_active'    => $active,
                'has_password' => true,
            ],
        ], 201);
    }

    public function update(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat mengubah data user.')) {
            return $denied;
        }

        $model = new UserModel();
        $user  = $model->find($id);
        if (! $user) {
            return $this->jsonError('User tidak ditemukan.', 404);
        }

        $in       = $this->input();
        $name     = trim((string) ($in['name'] ?? $user['name']));
        $username = strtolower(trim((string) ($in['username'] ?? $user['username'])));
        $role     = Workflow::normalizeRole((string) ($in['role'] ?? $user['role']));
        $active   = array_key_exists('is_active', $in)
            ? (((string) $in['is_active'] === '1' || $in['is_active'] === true || $in['is_active'] === 1) ? 1 : 0)
            : (int) $user['is_active'];

        if ((int) session()->get('user_id') === $id && $active === 0) {
            return $this->jsonError('Tidak dapat menonaktifkan akun yang sedang digunakan.');
        }
        if ((int) session()->get('user_id') === $id && $role !== Workflow::ROLE_ADMIN) {
            return $this->jsonError('Tidak dapat mengubah role akun Admin yang sedang digunakan.');
        }

        if ($name === '' || $username === '') {
            return $this->jsonError('Nama lengkap dan username wajib diisi.');
        }
        if (! preg_match('/^[a-z0-9._-]{3,40}$/', $username)) {
            return $this->jsonError('Username hanya boleh huruf kecil, angka, titik, garis bawah, atau strip (3-40 karakter).');
        }
        if (! in_array($role, Workflow::ALL_ROLES, true)) {
            return $this->jsonError('Role tidak valid. Pilih Sales, SM, GM, DM, COO, Direksi, Finance, atau Admin.');
        }

        $dup = $model->where('username', $username)->where('id !=', $id)->first();
        if ($dup) {
            return $this->jsonError('Username "' . $username . '" sudah digunakan user lain.');
        }

        $update = [
            'name'      => $name,
            'username'  => $username,
            'role'      => $role,
            'is_active' => $active,
        ];

        $password = (string) ($in['password'] ?? '');
        if ($password !== '') {
            if (strlen($password) < 4) {
                return $this->jsonError('Password baru minimal 4 karakter.');
            }
            $update['password_hash']      = password_hash($password, PASSWORD_DEFAULT);
            $update['password_encrypted'] = PasswordVault::encrypt($password);
        }

        $model->update($id, $update);
        $pwChanged = $password !== '' ? ' (termasuk ubah password)' : '';
        ActivityLogger::log('USER', 'Edit User', "Memperbarui data user @{$username} ({$role}){$pwChanged}.", 'INFO');

        if ((int) session()->get('user_id') === $id) {
            session()->set([
                'user_name'     => $name,
                'user_username' => $username,
            ]);
        }

        $fresh = $model->select('id, name, username, role, password_encrypted, is_active')->find($id);

        return $this->jsonOk([
            'message' => 'Data user ' . $username . ' berhasil diperbarui.',
            'user'    => [
                'id'           => (int) $fresh['id'],
                'name'         => (string) $fresh['name'],
                'username'     => (string) $fresh['username'],
                'role'         => (string) $fresh['role'],
                'role_label'   => Workflow::roleLabel($fresh['role']),
                'is_active'    => (int) $fresh['is_active'],
                'has_password' => ! empty($fresh['password_encrypted']),
            ],
        ]);
    }

    public function delete(int $id): ResponseInterface
    {
        if ($denied = $this->requireRoles([Workflow::ROLE_ADMIN], 'Hanya Admin yang dapat menghapus data user.')) {
            return $denied;
        }

        if ((int) session()->get('user_id') === $id) {
            return $this->jsonError('Tidak dapat menghapus akun yang sedang digunakan.');
        }

        $model = new UserModel();
        $user  = $model->find($id);
        if (! $user) {
            return $this->jsonError('User tidak ditemukan.', 404);
        }

        $model->delete($id);
        ActivityLogger::log('USER', 'Hapus User', "Menghapus user @{$user['username']} ({$user['name']}).", 'WARNING');

        return $this->jsonOk([
            'message'    => 'User ' . $user['username'] . ' berhasil dihapus.',
            'deleted_id' => $id,
        ]);
    }
}
