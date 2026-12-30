<?php

namespace App\Models;

use CodeIgniter\Model;

class SubmissionModel extends Model
{
    protected $table            = 'submissions';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'submission_code',
        'unit_id',
        'unit_code',
        'sales_user_id',
        'sales_name',
        'buyer_name',
        'buyer_phone',
        'payment_method',
        'periode_label',
        'due_date_note',
        'price',
        'booking_fee',
        'sales_note',
        'current_stage',
        'status',
        'submitted_at',
        'stage_entered_at',
        'expired_at',
        'decided_at',
        'commission_paid',
        'commission_paid_at',
        'commission_paid_by',
        'commission_paid_note',
        'commission_rate_pct',
        'commission_amount',
        'commission_detail_json',
    ];
}
