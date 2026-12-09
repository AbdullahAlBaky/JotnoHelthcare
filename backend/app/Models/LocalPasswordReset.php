<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LocalPasswordReset extends Model
{
    protected $fillable = ['email', 'reset_code', 'expires_at', 'used_at'];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];
}
