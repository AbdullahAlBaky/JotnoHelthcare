<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HealthObservation extends Model
{
    protected $fillable = [
        'patient_id',
        'recorded_by',
        'observation_type',
        'value',
        'value_numeric',
        'unit',
        'recorded_at',
        'is_clinically_verified',
        'verified_by',
        'verified_at',
        'alert_level',
        'notes',
    ];

    protected $casts = [
        'value_numeric' => 'float',
        'recorded_at' => 'datetime',
        'is_clinically_verified' => 'boolean',
        'verified_at' => 'datetime',
    ];

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
