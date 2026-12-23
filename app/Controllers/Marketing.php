<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

class Marketing extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles(['Superadmin', 'Admin', 'Approver'])) {
            return $denied;
        }

        return view('crm/marketing', [
            'title'  => 'BCR | Kinerja Marketing - CRM & Penjualan',
            'pageId' => 5,
        ]);
    }
}
