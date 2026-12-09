<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Admission extends Model
{
    protected $fillable = [
        'patient_id',
        'assigned_duty_doctor_id',
        'status',
        'priority',
        'admission_fee',
        'payment_status',
        'chief_complaint',
        'complaint_duration',
        'current_medications',
        'medical_history_summary',
        'additional_notes',
        'reviewed_at',
        'review_notes',
    ];

    protected $casts = [
        'admission_fee' => 'float',
        'reviewed_at' => 'datetime',
    ];

    public function payments()
    {
        return $this->hasMany(AdmissionPayment::class)->latest();
    }

    public function latestPayment()
    {
        return $this->hasOne(AdmissionPayment::class)->latestOfMany();
    }

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function assignedDutyDoctor()
    {
        return $this->belongsTo(User::class, 'assigned_duty_doctor_id');
    }

    public function medicalReports()
    {
        return $this->hasMany(MedicalReport::class);
    }
}
