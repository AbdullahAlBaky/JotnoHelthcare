<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaregiverRelationship extends Model
{
    protected $fillable = [
        'patient_id',
        'caregiver_id',
        'relationship',
        'consent_status',
        'authorized_at',
        'revoked_at',
        'notes',
    ];

    protected $casts = [
        'authorized_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function caregiver()
    {
        return $this->belongsTo(User::class, 'caregiver_id');
    }
}
