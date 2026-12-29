<?php

namespace App\Controllers\Api;

use App\Libraries\ActivityLogger;
use App\Libraries\PasswordVault;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;

class ProfileApi extends BaseApiController
{
    public function changePassword(): ResponseInterface
    {
        $userId          = $this->currentUser()['id'];
        $in              = $this->input();
        $currentPassword = (string) ($in['current_password'] ?? '');
        $newPassword     = (string) ($in['new_password'] ?? '');
        $confirmPassword = (string) ($in['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            return $this->jsonError('Semua kolom password wajib diisi.');
        }
        if (strlen($newPassword) < 4) {
            return $this->jsonError('Password baru minimal 4 karakter.');
        }
        if ($newPassword !== $confirmPassword) {
            return $this->jsonError('Konfirmasi password baru tidak cocok.');
        }

        $model = new UserModel();
        $user  = $model->find($userId);
        if (! $user || ! password_verify($currentPassword, (string) ($user['password_hash'] ?? ''))) {
            return $this->jsonError('Password lama tidak sesuai.');
        }

        $model->update($userId, [
            'password_hash'      => password_hash($newPassword, PASSWORD_DEFAULT),
            'password_encrypted' => PasswordVault::encrypt($newPassword),
        ]);
        session()->regenerate(true);
        ActivityLogger::log('PROFILE', 'Ganti Password', 'User mengubah password akun sendiri.', 'INFO');

        return $this->jsonOk([
            'message' => 'Password akun Anda berhasil diperbarui.',
        ]);
    }
}
