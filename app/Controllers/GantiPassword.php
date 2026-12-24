<?php

namespace App\Controllers;

class GantiPassword extends BaseController
{
    public function index(): string
    {
        return view('crm/ganti_password', [
            'title'  => 'Ganti Password | Bumi Citra Regency',
            'active' => 'ganti-password',
        ]);
    }
}
