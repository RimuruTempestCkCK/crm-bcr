<?php

namespace App\Models;

use CodeIgniter\Model;

class SubmissionApprovalModel extends Model
{
    protected $table            = 'submission_approvals';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'submission_id',
        'stage_no',
        'stage_label',
        'decision',
        'actor_user_id',
        'actor_name',
        'actor_role',
        'note',
        'decided_at',
    ];
}
