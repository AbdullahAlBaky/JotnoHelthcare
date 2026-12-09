<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsultationRequest extends Model
{
    protected $fillable = [
        'patient_id',
        'requested_by',
        'doctor_id',
        'department_id',
        'consultation_type',
        'reason',
        'preferred_time',
        'status',
        'response_notes',
    ];

    protected $casts = [
        'preferred_time' => 'datetime',
    ];

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function consultation()
    {
        return $this->hasOne(Consultation::class);
    }
}
