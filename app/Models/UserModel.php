<?php

namespace App\Models;

use App\Libraries\PasswordVault;
use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table            = 'users';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';

    protected $allowedFields = [
        'name',
        'username',
        'email',
        'role',
        'password_hash',
        'password_encrypted',
        'is_active',
    ];

    protected $beforeInsert = ['protectPassword'];
    protected $beforeUpdate = ['protectPassword'];

    protected function protectPassword(array $data): array
    {
        if (isset($data['data']['password']) && (string) $data['data']['password'] !== '') {
            $plain                                = (string) $data['data']['password'];
            $data['data']['password_hash']        = password_hash($plain, PASSWORD_DEFAULT);
            $data['data']['password_encrypted']   = PasswordVault::encrypt($plain);
            unset($data['data']['password']);
        }

        return $data;
    }
}
