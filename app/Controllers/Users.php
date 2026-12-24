<?php

namespace App\Controllers;

use App\Libraries\Workflow;
use CodeIgniter\HTTP\ResponseInterface;

class Users extends BaseController
{
    public function index(): string|ResponseInterface
    {
        if ($denied = $this->requirePageRoles([Workflow::ROLE_ADMIN])) {
            return $denied;
        }

        return view('roles/admin/users', [
            'title'  => 'Kelola Data User | Bumi Citra Regency',
            'active' => 'users',
        ]);
    }
}
