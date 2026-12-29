<?php

namespace App\Controllers;

use App\Libraries\Workflow;
use CodeIgniter\HTTP\ResponseInterface;

class Komisi extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles([Workflow::ROLE_SALES, Workflow::ROLE_FINANCE, Workflow::ROLE_ADMIN])) {
            return $denied;
        }

        $role = Workflow::normalizeRole((string) session()->get('user_role'));
        if ($role === Workflow::ROLE_ADMIN) {
            return view('roles/finance/komisi', [
                'title'  => 'Rekap Komisi | Bumi Citra Regency',
                'active' => 'komisi',
            ]);
        }
        if ($role === Workflow::ROLE_FINANCE) {
            return view('roles/finance/komisi', [
                'title'  => 'Pencairan Komisi Sales | Bumi Citra Regency',
                'active' => 'komisi',
            ]);
        }

        return view('roles/sales/komisi', [
            'title'  => 'Komisi Saya | Bumi Citra Regency',
            'active' => 'komisi',
        ]);
    }

    public function sop(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles([Workflow::ROLE_ADMIN])) {
            return $denied;
        }

        return view('roles/admin/komisi_sop', [
            'title'  => 'Komponen Komisi (SOP) | Bumi Citra Regency',
            'active' => 'komisi-sop',
        ]);
    }
}
