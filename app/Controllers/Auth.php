<?php

namespace App\Controllers;

use App\Libraries\SchemaEnsurer;
use Config\Database;
use Config\Services;
use Throwable;

class Auth extends BaseController
{
    private static function normalizeRole(?string $role): string
    {
        return match (strtolower(trim((string) $role))) {
            'superadmin' => 'Superadmin',
            'admin'      => 'Admin',
            'manager'    => 'Manager',
            'approver'   => 'Approver',
            'sales'      => 'Sales',
            default      => '',
        };
    }

    public function login()
    {
        if (session()->get('logged_in')) {
            return redirect()->to('/dashboard');
        }

        return view('auth/login', [
            'title' => 'Masuk | BCR CRM & Penjualan',
        ]);
    }

    public function attempt()
    {
        $throttler = Services::throttler();
        $ipKey     = 'login_' . md5((string) $this->request->getIPAddress());
        if ($throttler->check($ipKey, 8, MINUTE) === false) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Terlalu banyak percobaan masuk. Silakan tunggu 1 menit.');
        }

        $rules = [
            'email' => [
                'rules'  => 'required|valid_email',
                'errors' => [
                    'required'    => 'Email wajib diisi.',
                    'valid_email' => 'Format email tidak valid.',
                ],
            ],
            'password' => [
                'rules'  => 'required|min_length[4]',
                'errors' => [
                    'required'   => 'Kata sandi wajib diisi.',
                    'min_length' => 'Kata sandi minimal 4 karakter.',
                ],
            ],
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $password = (string) $this->request->getPost('password');

        try {
            SchemaEnsurer::ensure();
            $db   = Database::connect();
            $user = $db->table('users')
                ->select('id, name, email, role, password_hash, is_active, manager_id, approver_stage, team_label')
                ->where('email', $email)
                ->get()
                ->getRowArray();
        } catch (Throwable $e) {
            log_message('error', 'Auth database error: {message}', ['message' => $e->getMessage()]);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Layanan autentikasi database belum tersedia.');
        }

        $canonicalRole = self::normalizeRole($user['role'] ?? null);

        if (
            ! $user
            || (int) ($user['is_active'] ?? 0) !== 1
            || $canonicalRole === ''
            || ! password_verify($password, (string) ($user['password_hash'] ?? ''))
        ) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Email atau kata sandi tidak sesuai, atau akun tidak aktif.');
        }

        session()->regenerate(true);
        session()->set([
            'logged_in'           => true,
            'user_id'             => (int) $user['id'],
            'user_email'          => $user['email'],
            'user_name'           => $user['name'],
            'user_role'           => $canonicalRole,
            'user_manager_id'     => $user['manager_id'] !== null ? (int) $user['manager_id'] : null,
            'user_approver_stage' => $user['approver_stage'] !== null ? (int) $user['approver_stage'] : null,
            'user_team_label'     => $user['team_label'] ?? null,
        ]);

        return redirect()->to($canonicalRole === 'Approver' ? '/approvals' : '/dashboard');
    }

    public function logout()
    {
        session()->destroy();

        return redirect()->to('/login')->with('success', 'Anda telah keluar dari sesi CRM.');
    }
}
