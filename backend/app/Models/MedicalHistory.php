<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MedicalHistory extends Model
{
    protected $fillable = [
        'patient_id',
        'existing_conditions',
        'past_surgeries',
        'current_medications',
        'family_history',
        'lifestyle_notes',
        'updated_by',
    ];

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }
}
