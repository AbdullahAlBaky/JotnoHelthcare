<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Allergy extends Model
{
    protected $fillable = [
        'patient_id',
        'allergen',
        'severity',
        'reaction',
        'recorded_by',
    ];

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }
}
