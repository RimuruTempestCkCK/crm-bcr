<?php

namespace App\Controllers;

class Prospek extends BaseController
{
    public function index(): string
    {
        return view('crm/prospek', [
            'title'  => 'BCR | Database Prospek - CRM & Penjualan',
            'pageId' => 1,
        ]);
    }
}
