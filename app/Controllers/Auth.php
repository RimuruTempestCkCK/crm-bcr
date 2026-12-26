<?php

namespace App\Controllers;

use App\Libraries\ActivityLogger;
use App\Libraries\PasswordVault;
use App\Libraries\SchemaEnsurer;
use App\Libraries\Workflow;
use Config\Database;
use Config\Services;
use Throwable;

class Auth extends BaseController
{
    public function login()
    {
        if (session()->get('logged_in')) {
            $prefix = strtolower(Workflow::normalizeRole((string) session()->get('user_role')) ?: 'sales');

            return redirect()->to('/' . $prefix . '/dashboard');
        }

        return view('auth/login', [
            'title' => 'Masuk | Bumi Citra Regency',
        ]);
    }

    public function attempt()
    {
        $throttler = Services::throttler();
        $ipKey     = 'login_' . md5((string) $this->request->getIPAddress());
        if ($throttler->check($ipKey, 12, MINUTE) === false) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Terlalu banyak percobaan masuk. Silakan tunggu 1 menit.');
        }

        $rules = [
            'username' => [
                'rules'  => 'required|min_length[2]|max_length[60]',
                'errors' => [
                    'required'   => 'Username wajib diisi.',
                    'min_length' => 'Username minimal 2 karakter.',
                    'max_length' => 'Username maksimal 60 karakter.',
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

        $username = strtolower(trim((string) $this->request->getPost('username')));
        $password = (string) $this->request->getPost('password');

        try {
            SchemaEnsurer::ensure();
            $db   = Database::connect();
            $user = $db->table('users')
                ->select('id, name, username, role, password_hash, password_encrypted, is_active')
                ->where('username', $username)
                ->get()
                ->getRowArray();
        } catch (Throwable $e) {
            log_message('error', 'Auth database error: {message}', ['message' => $e->getMessage()]);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Layanan autentikasi database belum tersedia.');
        }

        $canonicalRole = Workflow::normalizeRole($user['role'] ?? null);

        if (
            ! $user
            || (int) ($user['is_active'] ?? 0) !== 1
            || $canonicalRole === ''
            || ! password_verify($password, (string) ($user['password_hash'] ?? ''))
        ) {
            ActivityLogger::log('AUTH', 'Login Gagal', "Percobaan login gagal untuk username: {$username}", 'WARNING', $username, 'Guest');

            return redirect()->back()
                ->withInput()
                ->with('error', 'Username atau kata sandi tidak sesuai, atau akun tidak aktif.');
        }

        // Self-heal legacy accounts created before PasswordVault was added
        if (empty($user['password_encrypted'])) {
            try {
                $enc = PasswordVault::encrypt($password);
                if ($enc !== '') {
                    $db->table('users')
                        ->where('id', (int) $user['id'])
                        ->update(['password_encrypted' => $enc]);
                }
            } catch (Throwable) {
            }
        }

        session()->regenerate(true);
        session()->set([
            'logged_in'     => true,
            'user_id'       => (int) $user['id'],
            'user_username' => $user['username'],
            'user_name'     => $user['name'],
            'user_role'     => $canonicalRole,
        ]);

        ActivityLogger::log('AUTH', 'Login Berhasil', "User {$user['username']} ({$canonicalRole}) masuk ke sistem.", 'INFO', (string) $user['username'], $canonicalRole);

        return redirect()->to('/' . strtolower($canonicalRole) . '/dashboard')
            ->with('toast', 'Berhasil masuk. Selamat datang, ' . $user['name'] . '.');
    }

    public function logout()
    {
        if (session()->get('logged_in')) {
            ActivityLogger::log('AUTH', 'Logout', 'User ' . (session('user_username') ?? '') . ' keluar dari sistem.', 'INFO');
        }
        session()->destroy();

        return redirect()->to('/login?logged_out=1');
    }
}
