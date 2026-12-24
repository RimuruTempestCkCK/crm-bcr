<?php

namespace App\Controllers;

use App\Libraries\Workflow;
use CodeIgniter\HTTP\ResponseInterface;

class RekapPenjualan extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles([Workflow::ROLE_ADMIN])) {
            return $denied;
        }

        return view('roles/admin/rekap_penjualan', [
            'title'  => 'Rekap Data Penjualan | Bumi Citra Regency',
            'active' => 'rekap-penjualan',
        ]);
    }
}
