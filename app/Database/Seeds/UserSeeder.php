<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run()
    {
        $this->db->disableForeignKeyChecks();
        $this->db->table('users')->truncate();
        $this->db->enableForeignKeyChecks();

        $now  = date('Y-m-d H:i:s');
        $hash = password_hash('admin123', PASSWORD_DEFAULT);

        $data = [
            [
                'name'          => 'Abdul Wahid',
                'email'         => 'admin@bcr.id',
                'role'          => 'Superadmin',
                'password_hash' => $hash,
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ],
            [
                'name'          => 'Koordinator CRM',
                'email'         => 'koordinator@bcr.id',
                'role'          => 'Admin',
                'password_hash' => $hash,
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ],
            [
                'name'          => 'Nadia Putri',
                'email'         => 'nadia@bcr.id',
                'role'          => 'Sales',
                'password_hash' => $hash,
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ],
            [
                'name'          => 'Arif Rahman',
                'email'         => 'arif@bcr.id',
                'role'          => 'Sales',
                'password_hash' => $hash,
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ],
            [
                'name'          => 'Dina Safitri',
                'email'         => 'dina@bcr.id',
                'role'          => 'Sales',
                'password_hash' => $hash,
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ],
            [
                'name'          => 'Rizky Pratama',
                'email'         => 'rizky@bcr.id',
                'role'          => 'Sales',
                'password_hash' => $hash,
                'is_active'     => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ],
        ];

        $this->db->table('users')->insertBatch($data);
    }
}
