<?php

namespace App\Controllers;

class Dashboard extends BaseController
{
    public function index(): string
    {
        return view('crm/dashboard', [
            'title'  => 'BCR | Dashboard - CRM & Penjualan',
            'pageId' => 0,
        ]);
    }
}
