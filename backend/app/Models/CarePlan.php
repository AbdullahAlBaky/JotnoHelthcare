<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarePlan extends Model
{
    protected $fillable = [
        'patient_id',
        'doctor_id',
        'title',
        'instructions',
        'simplified_explanation',
        'follow_up_date',
        'status',
        'approved_for_caregiver',
    ];

    protected $casts = [
        'simplified_explanation' => 'array',
        'follow_up_date' => 'date:Y-m-d',
        'approved_for_caregiver' => 'boolean',
    ];

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }
}
