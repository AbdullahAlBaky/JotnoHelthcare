<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoctorProfile extends Model
{
    protected $fillable = [
        'user_id',
        'department_id',
        'doctor_type',
        'license_number',
        'qualification',
        'specialization',
        'years_experience',
        'bio',
        'verification_status',
        'verified_by',
        'verified_at',
    ];

    protected $casts = [
        'years_experience' => 'integer',
        'verified_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
