<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class EdgePrincipal extends Authenticatable
{
    use HasApiTokens;

    protected $table = 'api_edge_principals';

    protected $fillable = [
        'principal_uuid',
        'site_key',
        'device_key',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
