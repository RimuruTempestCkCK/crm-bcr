<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

class Approvals extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles(['Superadmin', 'Approver'])) {
            return $denied;
        }

        return view('crm/approvals', [
            'title'  => 'BCR | Antrean Approval - CRM & Penjualan',
            'pageId' => 9,
        ]);
    }
}
