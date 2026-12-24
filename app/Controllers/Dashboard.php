<?php

namespace App\Controllers;

class Dashboard extends BaseController
{
    public function index(): string
    {
        return view('roles/' . $this->roleFolder() . '/dashboard', [
            'title'  => 'Dashboard | Bumi Citra Regency',
            'active' => 'dashboard',
        ]);
    }
}
