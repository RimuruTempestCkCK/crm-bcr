<?php

namespace App\Models;

use CodeIgniter\Model;

class AdSpendModel extends Model
{
    protected $table            = 'ad_spends';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'spend_date',
        'meta_cost',
        'tiktok_cost',
    ];
}
