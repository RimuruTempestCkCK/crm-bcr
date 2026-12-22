<?php

namespace App\Controllers;

class Users extends BaseController
{
    public function index(): string
    {
        return view('crm/users', [
            'title'  => 'BCR | Manajemen User & Sales - CRM & Penjualan',
            'pageId' => 7,
        ]);
    }
}
