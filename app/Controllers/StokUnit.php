<?php

namespace App\Controllers;

class StokUnit extends BaseController
{
    public function index(): string
    {
        return view('crm/stok_unit', [
            'title'  => 'BCR | Stok Unit - CRM & Penjualan',
            'pageId' => 3,
        ]);
    }
}
