<?php

namespace App\Models;

use CodeIgniter\Model;

class BookingApprovalModel extends Model
{
    protected $table            = 'booking_approvals';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'booking_id',
        'stage_no',
        'stage_label',
        'decision',
        'approver_user_id',
        'approver_name',
        'note',
        'decided_at',
    ];
}
