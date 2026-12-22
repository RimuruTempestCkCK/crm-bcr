<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSalesTargetsTable extends Migration
{
    public function up()
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('sales_targets', true);
        $this->db->enableForeignKeyChecks();

        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 10,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'pic_index' => [
                'type'       => 'TINYINT',
                'constraint' => 3,
                'unsigned'   => true,
            ],
            'pic_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
            ],
            'target_units' => [
                'type'     => 'INT',
                'unsigned' => true,
                'default'  => 4,
            ],
            'period_month' => [
                'type'       => 'VARCHAR',
                'constraint' => 7,
                'default'    => '2026-12',
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
            'updated_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('pic_index');
        $this->forge->createTable('sales_targets', true);
    }

    public function down()
    {
        $this->db->disableForeignKeyChecks();
        $this->forge->dropTable('sales_targets', true);
        $this->db->enableForeignKeyChecks();
    }
}
