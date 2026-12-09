<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpecialistAssignment extends Model
{
    protected $fillable = [
        'patient_id',
        'duty_doctor_id',
        'specialist_doctor_id',
        'department_id',
        'disease_prediction_id',
        'reason',
        'priority',
        'status',
    ];

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function dutyDoctor()
    {
        return $this->belongsTo(User::class, 'duty_doctor_id');
    }

    public function specialistDoctor()
    {
        return $this->belongsTo(User::class, 'specialist_doctor_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function prediction()
    {
        return $this->belongsTo(DiseasePrediction::class, 'disease_prediction_id');
    }
}
