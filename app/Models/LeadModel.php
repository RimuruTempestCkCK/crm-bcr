<?php

namespace App\Models;

use CodeIgniter\Model;

class LeadModel extends Model
{
    protected $table            = 'leads';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'name',
        'phone',
        'source',
        'pic_index',
        'stage',
        'created_date',
        'visit_date',
        'booking_date',
        'sold_date',
        'handover_date',
        'cancel_date',
        'unit_code',
        'payment_mode',
        'price',
        'paid',
        'bank',
        'loan_status',
        'due_date',
        'next_date',
        'next_action',
        'next_time',
        'budget',
        'sales_user_id',
        'is_locked',
        'locked_at',
        'last_activity_at',
        'lead_temp',
        'ktp_no',
        'npwp_no',
        'email',
    ];
}
