<?php

namespace App\Controllers;

use App\Libraries\Workflow;
use CodeIgniter\HTTP\ResponseInterface;

class RekapPenjualan extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles([
            Workflow::ROLE_ADMIN,
            Workflow::ROLE_SM,
            Workflow::ROLE_GM,
            Workflow::ROLE_DM,
            Workflow::ROLE_COO,
            Workflow::ROLE_DIREKSI,
            Workflow::ROLE_FINANCE,
        ])) {
            return $denied;
        }

        return view('roles/admin/rekap_penjualan', [
            'title'  => 'Rekap Data Penjualan | Bumi Citra Regency',
            'active' => 'rekap-penjualan',
        ]);
    }
}
