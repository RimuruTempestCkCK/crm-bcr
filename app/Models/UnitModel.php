<?php

namespace App\Models;

use CodeIgniter\Model;

class UnitModel extends Model
{
    protected $table            = 'units';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'code',
        'project_name',
        'cluster_name',
        'block',
        'unit_type',
        'category',
        'land_area',
        'building_area',
        'base_price',
        'prices_json',
        'is_open',
        'status',
        'notes',
    ];
}
