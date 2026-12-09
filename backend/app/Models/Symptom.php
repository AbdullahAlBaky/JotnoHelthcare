<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Symptom extends Model
{
    protected $fillable = [
        'feature_name',
        'raw_column',
        'label',
        'category',
        'feature_index',
        'is_active',
    ];

    protected $casts = [
        'feature_index' => 'integer',
        'is_active' => 'boolean',
    ];
}
