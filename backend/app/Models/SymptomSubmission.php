<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SymptomSubmission extends Model
{
    protected $fillable = [
        'patient_id',
        'submitted_by',
        'selected_symptoms',
        'additional_description',
        'symptom_count',
        'status',
    ];

    protected $casts = [
        'selected_symptoms' => 'array',
        'symptom_count' => 'integer',
    ];

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function submitter()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function prediction()
    {
        return $this->hasOne(DiseasePrediction::class);
    }
}
