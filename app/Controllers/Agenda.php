<?php

namespace App\Controllers;

class Agenda extends BaseController
{
    public function index(): string
    {
        return view('crm/agenda', [
            'title'  => 'BCR | Agenda Tindak Lanjut - CRM & Penjualan',
            'pageId' => 2,
        ]);
    }
}
