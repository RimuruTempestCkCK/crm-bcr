<?php

namespace App\Controllers;

class Transaksi extends BaseController
{
    public function index(): string
    {
        return view('crm/transaksi', [
            'title'  => 'BCR | Transaksi & KPR - CRM & Penjualan',
            'pageId' => 4,
        ]);
    }
}
