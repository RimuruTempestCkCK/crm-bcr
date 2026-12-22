<?php

namespace App\Models;

use CodeIgniter\Model;

class LeadLogModel extends Model
{
    protected $table            = 'lead_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'lead_id',
        'log_date',
        'note',
    ];
}
