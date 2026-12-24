<?php

namespace App\Controllers;

class Pengajuan extends BaseController
{
    public function index(): string
    {
        return view('roles/' . $this->roleFolder() . '/pengajuan', [
            'title'  => 'Pengajuan & Approval | Bumi Citra Regency',
            'active' => 'pengajuan',
        ]);
    }
}
