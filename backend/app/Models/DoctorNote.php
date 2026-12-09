<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoctorNote extends Model
{
    protected $fillable = [
        'patient_id',
        'doctor_id',
        'admission_id',
        'consultation_id',
        'note_type',
        'title',
        'content',
        'is_visible_to_patient',
    ];

    protected $casts = [
        'is_visible_to_patient' => 'boolean',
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
