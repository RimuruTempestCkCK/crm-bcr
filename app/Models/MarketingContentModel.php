<?php

namespace App\Models;

use CodeIgniter\Model;

class MarketingContentModel extends Model
{
    protected $table            = 'marketing_contents';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'code',
        'title',
        'format',
        'is_approved',
        'is_live',
    ];
}
