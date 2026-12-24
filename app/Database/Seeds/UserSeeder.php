<?php

namespace App\Database\Seeds;

use App\Libraries\PasswordVault;
use App\Libraries\SchemaEnsurer;
use App\Libraries\Workflow;
use CodeIgniter\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run()
    {
        SchemaEnsurer::ensure(true);

        $this->db->disableForeignKeyChecks();
        $this->db->table('users')->truncate();
        $this->db->enableForeignKeyChecks();

        $now = date('Y-m-d H:i:s');

        $users = [
            ['name' => 'Administrator BCR',  'username' => 'admin', 'role' => Workflow::ROLE_ADMIN, 'password' => 'admin123'],
            ['name' => 'Sales Manager',      'username' => 'sm',    'role' => Workflow::ROLE_SM,    'password' => 'sm1234'],
            ['name' => 'General Manager',    'username' => 'gm',    'role' => Workflow::ROLE_GM,    'password' => 'gm1234'],
            ['name' => 'Direktur Marketing', 'username' => 'dm',    'role' => Workflow::ROLE_DM,    'password' => 'dm1234'],
            ['name' => 'Nadia Putri',        'username' => 'nadia', 'role' => Workflow::ROLE_SALES, 'password' => 'sales123'],
            ['name' => 'Arif Rahman',        'username' => 'arif',  'role' => Workflow::ROLE_SALES, 'password' => 'sales123'],
        ];

        $batch = [];
        foreach ($users as $u) {
            $batch[] = [
                'name'               => $u['name'],
                'username'           => $u['username'],
                'email'              => null,
                'role'               => $u['role'],
                'password_hash'      => password_hash($u['password'], PASSWORD_DEFAULT),
                'password_encrypted' => PasswordVault::encrypt($u['password']),
                'is_active'          => 1,
                'created_at'         => $now,
                'updated_at'         => $now,
            ];
        }

        $this->db->table('users')->insertBatch($batch);
    }
}
