<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

class Logs extends BaseController
{
    public function index(): string|ResponseInterface
    {
        $username = strtolower(trim((string) (session()->get('user_username') ?? '')));
        if ($username !== 'andre') {
            return redirect()->to('/' . $this->roleFolder() . '/dashboard')
                ->with('error', 'Anda tidak memiliki akses ke halaman Log Sistem.');
        }

        return view('crm/logs', [
            'title'  => 'Log Sistem | Bumi Citra Regency',
            'active' => 'logs',
        ]);
    }
}
