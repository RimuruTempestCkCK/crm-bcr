<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

class Users extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles(['Superadmin', 'Admin'])) {
            return $denied;
        }

        return view('crm/users', [
            'title'  => 'BCR | Manajemen User & Sales - CRM & Penjualan',
            'pageId' => 7,
        ]);
    }
}
