<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\AdmissionPayment;
use App\Models\User;
use App\Services\ClinicalAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdmissionPaymentController extends Controller
{
    public const FEE_SCHEDULE = [
        'normal' => 500.00,
        'priority' => 800.00,
        'urgent' => 1200.00,
    ];

    public const SUPPORTED_METHODS = [
        [
            'code' => 'bkash',
            'name' => 'bKash',
            'category' => 'Mobile Banking (MFS)',
            'merchant_number' => '01700-000100',
            'instructions' => 'Send Money / Payment to bKash Merchant 01700-000100 or use Instant Local Sandbox Checkout.',
        ],
        [
            'code' => 'nagad',
            'name' => 'Nagad',
            'category' => 'Mobile Banking (MFS)',
            'merchant_number' => '01700-000200',
            'instructions' => 'Send Payment to Nagad Merchant 01700-000200 or use Instant Local Sandbox Checkout.',
        ],
        [
            'code' => 'rocket',
            'name' => 'Rocket (DBBL)',
            'category' => 'Mobile Banking (MFS)',
            'merchant_number' => '01700-000300-1',
            'instructions' => 'Pay to Rocket Merchant 01700-000300-1 or use Instant Local Sandbox Checkout.',
        ],
        [
            'code' => 'upay',
            'name' => 'Upay',
            'category' => 'Mobile Banking (MFS)',
            'merchant_number' => '01700-000400',
            'instructions' => 'Pay to Upay Merchant 01700-000400 or use Instant Local Sandbox Checkout.',
        ],
        [
            'code' => 'card',
            'name' => 'Debit / Credit Card',
            'category' => 'Visa / Mastercard (Local Sandbox)',
            'merchant_number' => 'JOTNO-LOCAL-POS',
            'instructions' => 'Simulated local card checkout. Only the last 4 digits are stored for security.',
        ],
        [
            'code' => 'bank_transfer',
            'name' => 'Bank Transfer',
            'category' => 'Local Bank Deposit / BEFTN',
            'merchant_number' => 'Dutch-Bangla Bank A/C 101-120-0045890',
            'instructions' => 'Transfer to hospital account and enter deposit reference number for admin verification.',
        ],
    ];

    public function config()
    {
        return response()->json([
            'currency' => 'BDT',
            'currency_symbol' => '৳',
            'fee_schedule' => self::FEE_SCHEDULE,
            'methods' => self::SUPPORTED_METHODS,
            'local_mode_notice' => 'JotnoHealthcare processes payments through a local academic billing & sandbox engine without external paid gateway APIs.',
        ]);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = AdmissionPayment::with([
            'admission:id,chief_complaint,priority,status,admission_fee,payment_status',
            'patient:id,name,email,phone',
            'verifier:id,name',
        ]);

        if ($user->role === 'patient') {
            $query->where('patient_id', $user->id);
        } elseif ($user->role === 'duty_doctor') {
            $query->whereHas('admission', fn ($q) => $q->where('assigned_duty_doctor_id', $user->id));
        } elseif ($user->role !== 'admin') {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->string('payment_method'));
        }

        return response()->json([
            'payments' => $query->latest()->get(),
        ]);
    }

    public function pay(Request $request, int $admissionId)
    {
        $patient = $request->user();
        $admission = Admission::where('id', $admissionId)->where('patient_id', $patient->id)->firstOrFail();

        if ($admission->payment_status === 'paid') {
            return response()->json([
                'message' => 'This admission has already been paid.',
                'admission' => $admission->load('latestPayment'),
            ], 422);
        }

        $validated = $request->validate([
            'payment_method' => ['required', Rule::in(['bkash', 'nagad', 'rocket', 'upay', 'card', 'bank_transfer'])],
            'payment_mode' => ['required', Rule::in(['local_sandbox', 'manual_trx'])],
            'payer_account' => ['required', 'string', 'min:4', 'max:80'],
            'transaction_id' => ['nullable', 'string', 'min:5', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $method = $validated['payment_method'];
        $mode = $validated['payment_mode'];

        // Validate Bangladeshi mobile wallet numbers for MFS methods
        if (in_array($method, ['bkash', 'nagad', 'rocket', 'upay'], true)) {
            $digits = preg_replace('/\D+/', '', $validated['payer_account']);
            if (! preg_match('/^01[3-9]\d{8}$/', $digits)) {
                return response()->json([
                    'message' => 'Please enter a valid 11-digit Bangladeshi mobile wallet number (e.g. 01712345678).',
                ], 422);
            }
            $payerAccount = $digits;
        } elseif ($method === 'card') {
            // Security: store ONLY masked last-4 digits (never persist full PAN or CVV)
            $digits = preg_replace('/\D+/', '', $validated['payer_account']);
            if (strlen($digits) < 4) {
                return response()->json(['message' => 'Please enter valid card digits.'], 422);
            }
            $payerAccount = 'Card **** ' . substr($digits, -4);
        } else {
            $payerAccount = trim($validated['payer_account']);
        }

        if ($mode === 'manual_trx' && empty($validated['transaction_id'])) {
            return response()->json([
                'message' => 'Transaction ID (TrxID / Reference) is required for manual transfer verification.',
            ], 422);
        }

        $prefixMap = [
            'bkash' => 'BKH',
            'nagad' => 'NGD',
            'rocket' => 'RKT',
            'upay' => 'UPY',
            'card' => 'CRD',
            'bank_transfer' => 'BNK',
        ];
        $trxId = ! empty($validated['transaction_id'])
            ? strtoupper(trim($validated['transaction_id']))
            : ($prefixMap[$method] . date('ymd') . strtoupper(Str::random(6)));

        $isInstant = $mode === 'local_sandbox';
        $paymentStatus = $isInstant ? 'paid' : 'pending_verification';

        $receiptNumber = 'JOTNO-PAY-' . date('Ymd') . '-' . strtoupper(Str::random(5));

        $payment = AdmissionPayment::create([
            'admission_id' => $admission->id,
            'patient_id' => $patient->id,
            'receipt_number' => $receiptNumber,
            'payment_method' => $method,
            'payment_mode' => $mode,
            'amount' => $admission->admission_fee ?: self::feeForPriority($admission->priority),
            'currency' => 'BDT',
            'payer_account' => $payerAccount,
            'transaction_id' => $trxId,
            'status' => $paymentStatus,
            'paid_at' => $isInstant ? now() : null,
            'notes' => $validated['notes'] ?? ($isInstant ? 'Confirmed via JotnoHealthcare Local Payment Sandbox' : 'Submitted by patient for TrxID verification'),
        ]);

        $admission->update([
            'payment_status' => $paymentStatus,
        ]);

        // Notify patient
        ClinicalAccessService::notify(
            $patient->id,
            'payment_update',
            $isInstant ? 'Admission Payment Confirmed' : 'Payment Submitted for Verification',
            $isInstant
                ? "Payment of ৳{$payment->amount} via " . strtoupper($method) . " confirmed (Receipt: {$receiptNumber}, TrxID: {$trxId})."
                : "Your " . strtoupper($method) . " payment (TrxID: {$trxId}) of ৳{$payment->amount} has been submitted and awaits administrator verification.",
            'normal',
            '/patient/admission',
            ['payment_id' => $payment->id, 'admission_id' => $admission->id]
        );

        // Notify duty doctor & admin
        if ($admission->assigned_duty_doctor_id) {
            ClinicalAccessService::notify(
                $admission->assigned_duty_doctor_id,
                'admission_payment',
                'Admission Payment Received',
                "{$patient->name} paid ৳{$payment->amount} via " . strtoupper($method) . " for Admission #{$admission->id} ({$paymentStatus}).",
                'normal',
                '/doctor/dashboard'
            );
        }

        if (! $isInstant) {
            User::where('role', 'admin')->each(function ($admin) use ($patient, $payment, $method) {
                ClinicalAccessService::notify(
                    $admin->id,
                    'payment_verification',
                    'Admission Payment Verification Required',
                    "{$patient->name} submitted " . strtoupper($method) . " TrxID {$payment->transaction_id} (৳{$payment->amount}) for verification.",
                    'high',
                    '/admin/dashboard'
                );
            });
        }

        ClinicalAccessService::log($patient, 'admission.payment_created', 'AdmissionPayment', $payment->id, [
            'admission_id' => $admission->id,
            'method' => $method,
            'mode' => $mode,
            'amount' => $payment->amount,
            'status' => $paymentStatus,
        ], $request);

        return response()->json([
            'message' => $isInstant
                ? 'Admission payment completed successfully.'
                : 'Payment details submitted. An administrator will verify your Transaction ID shortly.',
            'payment' => $payment->load('admission'),
            'admission' => $admission->fresh(['assignedDutyDoctor:id,name', 'latestPayment']),
        ], 201);
    }

    public function verify(Request $request, int $id)
    {
        $admin = $request->user();
        $payment = AdmissionPayment::with(['admission', 'patient'])->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['paid', 'failed', 'refunded'])],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payment->update([
            'status' => $validated['status'],
            'verified_by' => $admin->id,
            'verified_at' => now(),
            'paid_at' => $validated['status'] === 'paid' ? ($payment->paid_at ?? now()) : $payment->paid_at,
            'notes' => $validated['notes'] ?? $payment->notes,
        ]);

        $admissionStatus = match ($validated['status']) {
            'paid' => 'paid',
            'refunded' => 'refunded',
            default => 'failed',
        };

        $payment->admission?->update(['payment_status' => $admissionStatus]);

        ClinicalAccessService::notify(
            $payment->patient_id,
            'payment_update',
            'Admission Payment Status Updated',
            "Your " . strtoupper($payment->payment_method) . " payment (Receipt: {$payment->receipt_number}) is now marked as \"{$validated['status']}\".",
            'high',
            '/patient/admission'
        );

        ClinicalAccessService::log($admin, 'admin.payment_verified', 'AdmissionPayment', $payment->id, [
            'status' => $validated['status'],
        ], $request);

        return response()->json([
            'message' => 'Payment status updated.',
            'payment' => $payment->fresh(['admission', 'patient:id,name,email', 'verifier:id,name']),
        ]);
    }

    public static function feeForPriority(?string $priority): float
    {
        return self::FEE_SCHEDULE[$priority ?? 'normal'] ?? 500.00;
    }
}
