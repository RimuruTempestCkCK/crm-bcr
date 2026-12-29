<?php

namespace App\Models;

use CodeIgniter\Model;

class CommissionRuleModel extends Model
{
    protected $table            = 'commission_rules';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'name',
        'recipient_role',
        'calc_type',
        'value',
        'is_active',
        'sort_order',
    ];
}
