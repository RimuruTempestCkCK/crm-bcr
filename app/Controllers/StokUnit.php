<?php

namespace App\Controllers;

class StokUnit extends BaseController
{
    public function index(): string
    {
        return view('roles/' . $this->roleFolder() . '/stok_unit', [
            'title'  => 'Master Stok Rumah | Bumi Citra Regency',
            'active' => 'stok-unit',
        ]);
    }
}
