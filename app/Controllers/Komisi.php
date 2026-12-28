<?php

namespace App\Controllers;

use App\Libraries\Workflow;
use CodeIgniter\HTTP\ResponseInterface;

class Komisi extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles([Workflow::ROLE_SALES])) {
            return $denied;
        }

        return view('roles/sales/komisi', [
            'title'  => 'Komisi Saya | Bumi Citra Regency',
            'active' => 'komisi',
        ]);
    }
}
