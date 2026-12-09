<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Consultation extends Model
{
    protected $fillable = [
        'consultation_request_id',
        'patient_id',
        'doctor_id',
        'scheduled_by',
        'department_id',
        'room_code',
        'scheduled_at',
        'started_at',
        'ended_at',
        'status',
        'specialist_notes',
        'follow_up_recommendations',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function request()
    {
        return $this->belongsTo(ConsultationRequest::class, 'consultation_request_id');
    }

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function scheduler()
    {
        return $this->belongsTo(User::class, 'scheduled_by');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }
}
