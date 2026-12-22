<?php

namespace App\Controllers;

class Laporan extends BaseController
{
    public function index(): string
    {
        return view('crm/laporan', [
            'title'  => 'BCR | Laporan Penjualan - CRM & Penjualan',
            'pageId' => 6,
        ]);
    }
}
