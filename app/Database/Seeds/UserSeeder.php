<?php

namespace App\Database\Seeds;

use App\Libraries\SchemaEnsurer;
use CodeIgniter\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run()
    {
        SchemaEnsurer::ensure(true);

        $this->db->disableForeignKeyChecks();
        $this->db->table('users')->truncate();
        $this->db->enableForeignKeyChecks();

        $now  = date('Y-m-d H:i:s');
        $hash = password_hash('admin123', PASSWORD_DEFAULT);

        $baseUsers = [
            [
                'name'           => 'Abdul Wahid',
                'email'          => 'admin@bcr.id',
                'role'           => 'Superadmin',
                'password_hash'  => $hash,
                'is_active'      => 1,
                'manager_id'     => null,
                'approver_stage' => null,
                'team_label'     => null,
                'created_at'     => $now,
                'updated_at'     => $now,
            ],
            [
                'name'           => 'Koordinator CRM',
                'email'          => 'koordinator@bcr.id',
                'role'           => 'Admin',
                'password_hash'  => $hash,
                'is_active'      => 1,
                'manager_id'     => null,
                'approver_stage' => null,
                'team_label'     => null,
                'created_at'     => $now,
                'updated_at'     => $now,
            ],
            [
                'name'           => 'Budi Santoso',
                'email'          => 'gm@bcr.id',
                'role'           => 'Approver',
                'password_hash'  => $hash,
                'is_active'      => 1,
                'manager_id'     => null,
                'approver_stage' => 1,
                'team_label'     => 'GM',
                'created_at'     => $now,
                'updated_at'     => $now,
            ],
            [
                'name'           => 'Sari Kusuma',
                'email'          => 'cmo@bcr.id',
                'role'           => 'Approver',
                'password_hash'  => $hash,
                'is_active'      => 1,
                'manager_id'     => null,
                'approver_stage' => 2,
                'team_label'     => 'CMO',
                'created_at'     => $now,
                'updated_at'     => $now,
            ],
            [
                'name'           => 'Hendra Pratama',
                'email'          => 'direksi@bcr.id',
                'role'           => 'Approver',
                'password_hash'  => $hash,
                'is_active'      => 1,
                'manager_id'     => null,
                'approver_stage' => 3,
                'team_label'     => 'Management',
                'created_at'     => $now,
                'updated_at'     => $now,
            ],
        ];
        $this->db->table('users')->insertBatch($baseUsers);

        $this->db->table('users')->insert([
            'name'           => 'Andi Wijaya',
            'email'          => 'manager1@bcr.id',
            'role'           => 'Manager',
            'password_hash'  => $hash,
            'is_active'      => 1,
            'manager_id'     => null,
            'approver_stage' => null,
            'team_label'     => 'Tim Manager 1',
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
        $mgr1Id = (int) $this->db->insertID();

        $this->db->table('users')->insert([
            'name'           => 'Dewi Anggraini',
            'email'          => 'manager2@bcr.id',
            'role'           => 'Manager',
            'password_hash'  => $hash,
            'is_active'      => 1,
            'manager_id'     => null,
            'approver_stage' => null,
            'team_label'     => 'Tim Manager 2',
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
        $mgr2Id = (int) $this->db->insertID();

        $salesUsers = [
            ['name' => 'Nadia Putri',   'email' => 'nadia@bcr.id', 'manager_id' => $mgr1Id],
            ['name' => 'Arif Rahman',   'email' => 'arif@bcr.id',  'manager_id' => $mgr1Id],
            ['name' => 'Dina Safitri',  'email' => 'dina@bcr.id',  'manager_id' => $mgr2Id],
            ['name' => 'Rizky Pratama', 'email' => 'rizky@bcr.id', 'manager_id' => $mgr2Id],
        ];
        foreach ($salesUsers as &$s) {
            $s['role']           = 'Sales';
            $s['password_hash']  = $hash;
            $s['is_active']      = 1;
            $s['approver_stage'] = null;
            $s['team_label']     = null;
            $s['created_at']     = $now;
            $s['updated_at']     = $now;
        }
        unset($s);
        $this->db->table('users')->insertBatch($salesUsers);
    }
}
