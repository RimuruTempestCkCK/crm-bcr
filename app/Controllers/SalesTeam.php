<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

class SalesTeam extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles(['Superadmin', 'Admin'])) {
            return $denied;
        }

        return view('crm/sales_team', [
            'title'  => 'BCR | Tim Sales - CRM & Penjualan',
            'pageId' => 8,
        ]);
    }
}
