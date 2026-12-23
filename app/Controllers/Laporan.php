<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

class Laporan extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles(['Superadmin', 'Admin', 'Approver'])) {
            return $denied;
        }

        return view('crm/laporan', [
            'title'  => 'BCR | Laporan Penjualan - CRM & Penjualan',
            'pageId' => 6,
        ]);
    }
}
