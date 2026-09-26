<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiCameraSession extends Model
{
    protected $table = 'api_camera_sessions';

    protected $fillable = [
        'session_uuid',
        'site_key',
        'user_id',
        'idempotency_key',
        'status_key',
        'token_hash',
        'expires_at',
        'closed_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }
}
