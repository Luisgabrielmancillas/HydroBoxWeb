<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiRefreshToken extends Model
{
    protected $fillable = [
        'family_uuid',
        'user_id',
        'access_token_id',
        'token_hash',
        'device_name',
        'expires_at',
        'used_at',
        'revoked_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
