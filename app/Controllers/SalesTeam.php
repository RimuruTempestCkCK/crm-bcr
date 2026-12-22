<?php

namespace App\Controllers;

class SalesTeam extends BaseController
{
    public function index(): string
    {
        return view('crm/sales_team', [
            'title'  => 'BCR | Tim Sales - CRM & Penjualan',
            'pageId' => 8,
        ]);
    }
}
