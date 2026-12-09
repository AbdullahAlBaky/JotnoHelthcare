<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PatientProfile extends Model
{
    protected $fillable = [
        'user_id',
        'date_of_birth',
        'age',
        'gender',
        'blood_group',
        'phone',
        'address',
        'emergency_contact_name',
        'emergency_contact_phone',
        'emergency_contact_relation',
        'assigned_duty_doctor_id',
    ];

    protected $casts = [
        'date_of_birth' => 'date:Y-m-d',
        'age' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignedDutyDoctor()
    {
        return $this->belongsTo(User::class, 'assigned_duty_doctor_id');
    }
}
