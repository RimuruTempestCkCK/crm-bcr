<?php

namespace App\Models;

use CodeIgniter\Model;

class BookingModel extends Model
{
    protected $table            = 'bookings';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'booking_code',
        'lead_id',
        'sales_user_id',
        'pic_index',
        'unit_code',
        'payment_term',
        'deal_name',
        'price',
        'booking_fee',
        'paid_amount',
        'bank_name',
        'loan_status',
        'due_date',
        'ktp_no',
        'npwp_no',
        'email',
        'approval_stage',
        'approval_status',
        'deal_stage',
        'closing_fee_snapshot',
        'won_bonus_snapshot',
        'ppn_rate_snapshot',
        'submitted_at',
        'stage_updated_at',
        'won_at',
        'rejected_at',
    ];
}
