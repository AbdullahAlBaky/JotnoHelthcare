<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdmissionPayment extends Model
{
    protected $fillable = [
        'admission_id',
        'patient_id',
        'receipt_number',
        'payment_method',
        'payment_mode',
        'amount',
        'currency',
        'payer_account',
        'transaction_id',
        'status',
        'verified_by',
        'verified_at',
        'paid_at',
        'notes',
    ];

    protected $casts = [
        'amount' => 'float',
        'verified_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function admission()
    {
        return $this->belongsTo(Admission::class);
    }

    public function patient()
    {
        return $this->belongsTo(User::class, 'patient_id');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
