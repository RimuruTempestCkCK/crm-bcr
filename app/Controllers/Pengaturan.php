<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

class Pengaturan extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles(['Superadmin', 'Admin', 'Approver'])) {
            return $denied;
        }

        return view('crm/pengaturan', [
            'title'  => 'BCR | Pengaturan Tarif & Rumus - CRM & Penjualan',
            'pageId' => 10,
        ]);
    }
}
