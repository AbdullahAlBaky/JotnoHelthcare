<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\PatientProfile;
use App\Models\User;
use App\Services\ClinicalAccessService;
use Illuminate\Http\Request;

class AdmissionController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Admission::with([
            'patient:id,name,email,phone',
            'patient.patientProfile',
            'assignedDutyDoctor:id,name',
            'medicalReports',
            'latestPayment',
            'payments',
        ]);

        if ($user->role === 'patient') {
            $query->where('patient_id', $user->id);
        } elseif ($user->role === 'duty_doctor') {
            $query->where(function ($q) use ($user) {
                $q->where('assigned_duty_doctor_id', $user->id)
                    ->orWhereNull('assigned_duty_doctor_id')
                    ->orWhere('status', 'pending');
            });
        } elseif ($user->role !== 'admin') {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return response()->json([
            'admissions' => $query->latest()->get(),
        ]);
    }

    public function store(Request $request)
    {
        $patient = $request->user();
        $validated = $request->validate([
            'chief_complaint' => ['required', 'string', 'min:5', 'max:2000'],
            'complaint_duration' => ['nullable', 'string', 'max:100'],
            'current_medications' => ['nullable', 'string', 'max:1500'],
            'medical_history_summary' => ['nullable', 'string', 'max:2000'],
            'additional_notes' => ['nullable', 'string', 'max:2000'],
            'priority' => ['nullable', 'in:normal,priority,urgent'],
        ]);

        $profile = PatientProfile::firstOrCreate(['user_id' => $patient->id]);
        $dutyDoctorId = $profile->assigned_duty_doctor_id
            ?? User::where('role', 'duty_doctor')
                ->whereHas('doctorProfile', fn ($q) => $q->where('verification_status', 'verified'))
                ->value('id');

        $priority = $validated['priority'] ?? 'normal';
        $admission = Admission::create([
            'patient_id' => $patient->id,
            'assigned_duty_doctor_id' => $dutyDoctorId,
            'status' => 'pending',
            'priority' => $priority,
            'admission_fee' => AdmissionPaymentController::feeForPriority($priority),
            'payment_status' => 'unpaid',
            'chief_complaint' => $validated['chief_complaint'],
            'complaint_duration' => $validated['complaint_duration'] ?? null,
            'current_medications' => $validated['current_medications'] ?? null,
            'medical_history_summary' => $validated['medical_history_summary'] ?? null,
            'additional_notes' => $validated['additional_notes'] ?? null,
        ]);

        if ($dutyDoctorId && ! $profile->assigned_duty_doctor_id) {
            $profile->update(['assigned_duty_doctor_id' => $dutyDoctorId]);
        }

        // Notify duty doctor(s)
        $notifyTargets = $dutyDoctorId
            ? [$dutyDoctorId]
            : User::where('role', 'duty_doctor')->pluck('id')->all();

        foreach ($notifyTargets as $docId) {
            ClinicalAccessService::notify(
                $docId,
                'new_admission',
                'New Virtual Admission Request',
                "{$patient->name} submitted a virtual admission request: \"{$admission->chief_complaint}\".",
                $admission->priority === 'urgent' ? 'urgent' : 'high',
                '/doctor/dashboard',
                ['admission_id' => $admission->id, 'patient_id' => $patient->id]
            );
        }

        ClinicalAccessService::log($patient, 'admission.created', 'Admission', $admission->id, ['priority' => $admission->priority], $request);

        return response()->json([
            'message' => 'Virtual admission request submitted and sent to duty doctor.',
            'admission' => $admission->load(['assignedDutyDoctor:id,name']),
        ], 201);
    }

    public function review(Request $request, int $id)
    {
        $doctor = $request->user();
        $admission = Admission::with('patient')->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'in:under_review,admitted,discharged,rejected'],
            'priority' => ['nullable', 'in:normal,priority,urgent'],
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $admission->update([
            'assigned_duty_doctor_id' => $doctor->id,
            'status' => $validated['status'],
            'priority' => $validated['priority'] ?? $admission->priority,
            'review_notes' => $validated['review_notes'] ?? $admission->review_notes,
            'reviewed_at' => now(),
        ]);

        PatientProfile::updateOrCreate(
            ['user_id' => $admission->patient_id],
            ['assigned_duty_doctor_id' => $doctor->id]
        );

        ClinicalAccessService::notify(
            $admission->patient_id,
            'admission_update',
            'Virtual Admission Status Updated',
            "Dr. {$doctor->name} updated your admission status to \"" . str_replace('_', ' ', $admission->status) . "\".",
            'normal',
            '/patient/admission',
            ['admission_id' => $admission->id, 'status' => $admission->status]
        );

        ClinicalAccessService::log($doctor, 'admission.reviewed', 'Admission', $admission->id, ['status' => $admission->status], $request);

        return response()->json([
            'message' => 'Admission reviewed successfully.',
            'admission' => $admission->fresh(['patient:id,name,email', 'assignedDutyDoctor:id,name']),
        ]);
    }
}
