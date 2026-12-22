<?php

namespace App\Models;

use CodeIgniter\Model;

class SalesTargetModel extends Model
{
    protected $table            = 'sales_targets';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'pic_index',
        'pic_name',
        'target_units',
        'period_month',
    ];
}
