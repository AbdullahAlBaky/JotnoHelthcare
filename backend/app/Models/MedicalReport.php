<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MedicalReport extends Model
{
    protected $fillable = [
        'patient_id',
        'uploaded_by',
        'admission_id',
        'title',
        'report_type',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'extracted_text',
        'doctor_reviewed',
        'reviewed_by',
        'notes',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'doctor_reviewed' => 'boolean',
    ];

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
