<?php

namespace App\Models;

use CodeIgniter\Model;

class LeadLockLogModel extends Model
{
    protected $table            = 'lead_lock_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'lead_id',
        'event_type',
        'from_sales_name',
        'to_sales_name',
        'attempted_by_name',
        'reason',
        'created_at',
    ];
}
