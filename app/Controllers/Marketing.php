<?php

namespace App\Controllers;

class Marketing extends BaseController
{
    public function index(): string
    {
        return view('crm/marketing', [
            'title'  => 'BCR | Kinerja Marketing - CRM & Penjualan',
            'pageId' => 5,
        ]);
    }
}
