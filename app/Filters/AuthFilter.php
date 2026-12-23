<?php

namespace App\Filters;

use App\Libraries\SchemaEnsurer;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Config\Services;
use Throwable;

class AuthFilter implements FilterInterface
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

            return redirect()->to('/login')->with('error', 'Silakan masuk terlebih dahulu untuk mengakses CRM.');
        }

        $userId = (int) session()->get('user_id');
        try {
            SchemaEnsurer::ensure();
            $user = Database::connect()->table('users')
                ->select('id, name, email, role, is_active, manager_id, approver_stage, team_label')
                ->where('id', $userId)
                ->get()
                ->getRowArray();
        } catch (Throwable $e) {
            log_message('error', 'AuthFilter DB error: {message}', ['message' => $e->getMessage()]);
            $user = null;
        }

        $canonicalRole = self::normalizeRole($user['role'] ?? null);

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

        $stage = $user['approver_stage'] !== null ? (int) $user['approver_stage'] : null;
        session()->set([
            'user_name'           => $user['name'],
            'user_role'           => $canonicalRole,
            'user_manager_id'     => $user['manager_id'] !== null ? (int) $user['manager_id'] : null,
            'user_approver_stage' => $stage,
            'user_team_label'     => $user['team_label'] ?? null,
        ]);

        if (! $isApiPath && $canonicalRole !== 'Superadmin') {
            $allowed = match ($canonicalRole) {
                'Sales', 'Manager' => ['', 'dashboard', 'prospek', 'agenda', 'stok-unit', 'transaksi'],
                'Approver' => $stage !== null && $stage >= 2
                    ? ['', 'dashboard', 'approvals', 'stok-unit', 'transaksi', 'marketing', 'laporan', 'pengaturan']
                    : ['', 'dashboard', 'approvals', 'stok-unit', 'transaksi', 'laporan', 'pengaturan'],
                'Admin' => ['', 'dashboard', 'prospek', 'agenda', 'stok-unit', 'transaksi', 'marketing', 'laporan', 'users', 'sales-team', 'pengaturan'],
                default => [''],
            };

            $firstSegment = explode('/', $path)[0] ?? '';
            if (! in_array($firstSegment, $allowed, true)) {
                $msg = 'Halaman tersebut tidak tersedia untuk peran ' . $canonicalRole . '.';
                if ($wantsJson) {
                    return Services::response()->setStatusCode(403)->setJSON(['ok' => false, 'message' => $msg]);
                }

                return redirect()->to('/dashboard')->with('error', $msg);
            }
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
