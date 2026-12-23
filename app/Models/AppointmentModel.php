<?php

namespace App\Models;

use CodeIgniter\Model;

class AppointmentModel extends Model
{
    protected $table            = 'appointments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'lead_id',
        'sales_user_id',
        'pic_index',
        'scheduled_date',
        'scheduled_time',
        'location',
        'visit_status',
        'actual_date',
        'actual_time',
        'visit_notes',
        'photo_url',
    ];
}
