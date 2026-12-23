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
        'log_type',
        'temp_before',
        'temp_after',
        'actor_user_id',
        'actor_name',
        'attachment_url',
        'note',
    ];
}
