<?php

namespace App\Database\Seeds;

use App\Libraries\PasswordVault;
use App\Libraries\SchemaEnsurer;
use App\Libraries\Workflow;
use CodeIgniter\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Default active user roster aligned with current BCR configuration.
     *
     * @return list<array{name: string, username: string, role: string, password: string}>
     */
    public static function defaultUsers(): array
    {
        return [
            ['name' => 'Liza',            'username' => 'admin',   'role' => Workflow::ROLE_ADMIN,   'password' => 'admin123'],
            ['name' => 'Dev Account',     'username' => 'andre',   'role' => Workflow::ROLE_ADMIN,   'password' => 'admin123'],
            ['name' => 'Budi Santoso',    'username' => 'gm',      'role' => Workflow::ROLE_GM,      'password' => 'admin123'],
            ['name' => 'Sari Kusuma',     'username' => 'cmo',     'role' => Workflow::ROLE_SM,      'password' => 'admin123'],
            ['name' => 'Hendra Pratama',  'username' => 'dm',      'role' => Workflow::ROLE_DM,      'password' => 'admin123'],
            ['name' => 'Andi Wijaya',     'username' => 'sm',      'role' => Workflow::ROLE_SM,      'password' => 'admin123'],
            ['name' => 'Dewi Anggraini',  'username' => 'sm2',     'role' => Workflow::ROLE_SM,      'password' => 'admin123'],
            ['name' => 'Nadia Putri',     'username' => 'nadia',   'role' => Workflow::ROLE_SALES,   'password' => 'admin123'],
            ['name' => 'Arif Rahman',     'username' => 'arif',    'role' => Workflow::ROLE_SALES,   'password' => 'admin123'],
            ['name' => 'Rangga',          'username' => 'rangga',  'role' => Workflow::ROLE_DIREKSI, 'password' => 'admin123'],
            ['name' => 'Awan',            'username' => 'awan',    'role' => Workflow::ROLE_DIREKSI, 'password' => 'admin123'],
            ['name' => 'Widi',            'username' => 'widi',    'role' => Workflow::ROLE_COO,     'password' => 'admin123'],
            ['name' => 'Tim Finance',     'username' => 'finance', 'role' => Workflow::ROLE_FINANCE, 'password' => 'admin123'],
        ];
    }

    public function run()
    {
        SchemaEnsurer::ensure();

        $now = date('Y-m-d H:i:s');

        // Idempotent by username: never truncate or modify existing accounts
        foreach (self::defaultUsers() as $u) {
            $exists = $this->db->table('users')
                ->select('id')
                ->where('username', $u['username'])
                ->get()
                ->getRowArray();

            if ($exists) {
                continue;
            }

            $this->db->table('users')->insert([
                'name'               => $u['name'],
                'username'           => $u['username'],
                'email'              => null,
                'role'               => $u['role'],
                'password_hash'      => password_hash($u['password'], PASSWORD_DEFAULT),
                'password_encrypted' => PasswordVault::encrypt($u['password']),
                'is_active'          => 1,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);
        }
    }
}
