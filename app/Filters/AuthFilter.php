<?php

namespace App\Filters;

use App\Libraries\SchemaEnsurer;
use App\Libraries\Workflow;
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
        $rawPath   = strtolower(trim($request->getPath(), '/'));
        $path      = (string) preg_replace('#^index\.php/?#', '', $rawPath);
        $isApiPath = $path === 'api' || str_starts_with($path, 'api/');
        $wantsJson = $isApiPath
            || str_contains(strtolower($request->getHeaderLine('Accept')), 'application/json');

        if (! session()->get('logged_in')) {
            if ($wantsJson) {
                return Services::response()->setStatusCode(401)->setJSON([
                    'ok'      => false,
                    'message' => 'Sesi berakhir. Silakan masuk kembali.',
                ]);
            }

            return redirect()->to('/login')->with('error', 'Silakan masuk terlebih dahulu untuk mengakses sistem.');
        }

        $userId = (int) session()->get('user_id');
        try {
            SchemaEnsurer::ensure();
            $user = Database::connect()->table('users')
                ->select('id, name, username, role, is_active')
                ->where('id', $userId)
                ->get()
                ->getRowArray();
        } catch (Throwable $e) {
            log_message('error', 'AuthFilter DB error: {message}', ['message' => $e->getMessage()]);
            $user = null;
        }

        $canonicalRole = Workflow::normalizeRole($user['role'] ?? null);

        if (! $user || (int) ($user['is_active'] ?? 0) !== 1 || $canonicalRole === '') {
            session()->destroy();
            if ($wantsJson) {
                return Services::response()->setStatusCode(401)->setJSON([
                    'ok'      => false,
                    'message' => 'Akun Anda tidak aktif atau telah dinonaktifkan.',
                ]);
            }

            return redirect()->to('/login')->with('error', 'Akun Anda tidak aktif atau telah dinonaktifkan.');
        }

        session()->set([
            'user_name'     => $user['name'],
            'user_username' => $user['username'],
            'user_role'     => $canonicalRole,
        ]);

        if (! $isApiPath) {
            $isAndre    = strtolower(trim((string) ($user['username'] ?? ''))) === 'andre';
            $rolePrefix = strtolower($canonicalRole); // admin | sales | sm | gm | dm | coo | direksi | finance
            $rolePages  = match ($canonicalRole) {
                Workflow::ROLE_ADMIN   => ['dashboard', 'pengajuan', 'stok-unit', 'rekap-penjualan', 'komisi', 'users', 'ganti-password'],
                Workflow::ROLE_SALES   => ['dashboard', 'pengajuan', 'stok-unit', 'komisi', 'ganti-password'],
                Workflow::ROLE_FINANCE => ['dashboard', 'komisi', 'rekap-penjualan', 'ganti-password'],
                default                => ['dashboard', 'pengajuan', 'stok-unit', 'rekap-penjualan', 'ganti-password'],
            };
            if ($isAndre) {
                $rolePages[] = 'logs';
            }

            $segments     = $path === '' ? [] : explode('/', $path);
            $firstSegment = $segments[0] ?? '';
            $allPrefixes  = ['admin', 'sales', 'sm', 'gm', 'dm', 'coo', 'direksi', 'finance'];

            // Redirect unprefixed paths (/, /dashboard, /pengajuan, etc.) to /{role}/{page}
            if ($firstSegment === '' || in_array($firstSegment, $rolePages, true)) {
                $targetPage = $firstSegment === '' ? 'dashboard' : $firstSegment;

                return redirect()->to('/' . $rolePrefix . '/' . $targetPage);
            }

            // Strictly enforce matching role prefix (/admin/* only for Admin, /sales/* only for Sales, etc.)
            if (in_array($firstSegment, $allPrefixes, true)) {
                if ($firstSegment !== $rolePrefix) {
                    $msg = 'Halaman tersebut tidak tersedia untuk peran ' . Workflow::roleLabel($canonicalRole) . '.';
                    if ($wantsJson) {
                        return Services::response()->setStatusCode(403)->setJSON(['ok' => false, 'message' => $msg]);
                    }

                    return redirect()->to('/' . $rolePrefix . '/dashboard')->with('error', $msg);
                }

                $subPage = $segments[1] ?? 'dashboard';
                if (! in_array($subPage, $rolePages, true)) {
                    $msg = 'Halaman tersebut tidak tersedia untuk peran ' . Workflow::roleLabel($canonicalRole) . '.';
                    if ($wantsJson) {
                        return Services::response()->setStatusCode(403)->setJSON(['ok' => false, 'message' => $msg]);
                    }

                    return redirect()->to('/' . $rolePrefix . '/dashboard')->with('error', $msg);
                }
            } else {
                $msg = 'Halaman tersebut tidak tersedia untuk peran ' . Workflow::roleLabel($canonicalRole) . '.';
                if ($wantsJson) {
                    return Services::response()->setStatusCode(403)->setJSON(['ok' => false, 'message' => $msg]);
                }

                return redirect()->to('/' . $rolePrefix . '/dashboard')->with('error', $msg);
            }
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Prevent browser back-button caching of authenticated/sensitive pages
        $response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
        $response->setHeader('Pragma', 'no-cache');
        $response->setHeader('Expires', '0');
    }
}
