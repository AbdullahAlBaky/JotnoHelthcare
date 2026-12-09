<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiseasePrediction extends Model
{
    protected $fillable = [
        'symptom_submission_id',
        'patient_id',
        'predicted_disease',
        'confidence_score',
        'top_predictions',
        'recommended_department',
        'emergency_flag',
        'red_flag_symptoms',
        'low_symptom_warning',
        'model_name',
        'model_version',
        'disclaimer',
        'review_status',
        'reviewed_by',
        'reviewed_at',
        'doctor_assessment_notes',
    ];

    protected $casts = [
        'confidence_score' => 'float',
        'top_predictions' => 'array',
        'red_flag_symptoms' => 'array',
        'emergency_flag' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function submission()
    {
        return $this->belongsTo(SymptomSubmission::class, 'symptom_submission_id');
    }

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
