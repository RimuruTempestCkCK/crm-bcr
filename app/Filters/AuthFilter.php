<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Config\Services;
use Throwable;

class AuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $isApi = str_starts_with(ltrim($request->getPath(), '/'), 'api/')
            || str_contains($request->getHeaderLine('Accept'), 'application/json');

        if (! session()->get('logged_in')) {
            if ($isApi) {
                return Services::response()->setStatusCode(401)->setJSON([
                    'ok'      => false,
                    'message' => 'Sesi berakhir. Silakan masuk kembali.',
                ]);
            }

            return redirect()->to('/login')->with('error', 'Silakan masuk terlebih dahulu untuk mengakses CRM.');
        }

        $userId = (int) session()->get('user_id');
        try {
            $user = Database::connect()->table('users')
                ->select('id, name, email, role, is_active')
                ->where('id', $userId)
                ->get()
                ->getRowArray();
        } catch (Throwable $e) {
            log_message('error', 'AuthFilter DB error: {message}', ['message' => $e->getMessage()]);
            $user = null;
        }

        if (
            ! $user
            || (int) ($user['is_active'] ?? 0) !== 1
            || ! in_array($user['role'] ?? '', ['Superadmin', 'Admin', 'Sales'], true)
        ) {
            session()->destroy();
            if ($isApi) {
                return Services::response()->setStatusCode(401)->setJSON([
                    'ok'      => false,
                    'message' => 'Akun Anda tidak aktif atau telah dinonaktifkan.',
                ]);
            }

            return redirect()->to('/login')->with('error', 'Akun Anda tidak aktif atau telah dinonaktifkan.');
        }

        // Batasi halaman khusus Admin/Superadmin agar tidak dapat diakses langsung oleh Sales
        if (($user['role'] ?? '') === 'Sales' && ! $isApi) {
            $path = trim($request->getPath(), '/');
            $restricted = ['marketing', 'laporan', 'users', 'sales-team'];
            foreach ($restricted as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                    return redirect()->to('/dashboard')->with('error', 'Halaman tersebut hanya dapat diakses oleh Admin atau Superadmin.');
                }
            }
        }

        // Sinkronkan nama & role terbaru dari database ke sesi
        session()->set([
            'user_name' => $user['name'],
            'user_role' => $user['role'],
        ]);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // No action needed after request
    }
}
