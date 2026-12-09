<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'role',
        'phone',
        'is_active',
        'is_verified',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_verified' => 'boolean',
        ];
    }

    public function patientProfile()
    {
        return $this->hasOne(PatientProfile::class, 'user_id');
    }

    public function doctorProfile()
    {
        return $this->hasOne(DoctorProfile::class, 'user_id');
    }

    public function medicalHistory()
    {
        return $this->hasOne(MedicalHistory::class, 'patient_id');
    }

    public function allergies()
    {
        return $this->hasMany(Allergy::class, 'patient_id');
    }

    public function admissions()
    {
        return $this->hasMany(Admission::class, 'patient_id');
    }

    public function symptomSubmissions()
    {
        return $this->hasMany(SymptomSubmission::class, 'patient_id');
    }

    public function diseasePredictions()
    {
        return $this->hasMany(DiseasePrediction::class, 'patient_id');
    }

    public function healthObservations()
    {
        return $this->hasMany(HealthObservation::class, 'patient_id');
    }

    public function medicalReports()
    {
        return $this->hasMany(MedicalReport::class, 'patient_id');
    }

    public function doctorNotes()
    {
        return $this->hasMany(DoctorNote::class, 'patient_id');
    }

    public function carePlans()
    {
        return $this->hasMany(CarePlan::class, 'patient_id');
    }

    public function reminders()
    {
        return $this->hasMany(Reminder::class, 'patient_id');
    }

    public function userNotifications()
    {
        return $this->hasMany(Notification::class, 'user_id');
    }
}
