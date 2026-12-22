<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        $this->call('UserSeeder');
        $this->call('UnitSeeder');
        $this->call('LeadSeeder');
        $this->call('LeadLogSeeder');
        $this->call('AdSpendSeeder');
        $this->call('MarketingContentSeeder');
        $this->call('SalesTargetSeeder');
    }
}
