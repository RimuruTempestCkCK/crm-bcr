<?php

namespace App\Models;

use CodeIgniter\Model;

class PaymentSchemeModel extends Model
{
    protected $table            = 'payment_schemes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'name',
        'scheme_type',
        'dp_pct',
        'tenor_months',
        'booking_fee',
        'quota_units',
        'notes',
        'sort_order',
        'is_active',
    ];
}
