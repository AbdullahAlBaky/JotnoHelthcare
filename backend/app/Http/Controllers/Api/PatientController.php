<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Allergy;
use App\Models\CaregiverRelationship;
use App\Models\MedicalHistory;
use App\Models\PatientProfile;
use App\Models\User;
use App\Services\ClinicalAccessService;
use App\Services\MlServiceClient;
use Illuminate\Http\Request;

class PatientController extends Controller
{
    public function dashboard(Request $request)
    {
        $patient = $request->user();
        $profile = PatientProfile::with('assignedDutyDoctor.doctorProfile.department')
            ->firstOrCreate(['user_id' => $patient->id]);

        return response()->json([
            'patient' => $patient->only(['id', 'name', 'email', 'phone', 'role']),
            'profile' => $profile,
            'medical_history' => $patient->medicalHistory,
            'allergies' => $patient->allergies()->latest()->get(),
            'latest_admission' => $patient->admissions()->with('assignedDutyDoctor:id,name')->latest()->first(),
            'recent_predictions' => $patient->diseasePredictions()->with(['submission', 'reviewer:id,name'])->latest()->take(5)->get(),
            'recent_observations' => $patient->healthObservations()->latest('recorded_at')->take(10)->get(),
            'active_care_plans' => $patient->carePlans()->with('doctor:id,name')->where('status', 'active')->latest()->get(),
            'pending_reminders' => $patient->reminders()->where('status', 'pending')->orderBy('due_at')->take(5)->get(),
            'upcoming_consultations' => \App\Models\Consultation::where('patient_id', $patient->id)
                ->with(['doctor:id,name', 'department:id,name'])
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->orderBy('scheduled_at')
                ->take(5)
                ->get(),
            'unread_notifications_count' => $patient->userNotifications()->whereNull('read_at')->count(),
            'doctor_notes' => $patient->doctorNotes()->with('doctor:id,name')->where('is_visible_to_patient', true)->latest()->take(5)->get(),
        ]);
    }

    public function getProfile(Request $request)
    {
        $patient = $request->user();
        $profile = PatientProfile::with('assignedDutyDoctor:id,name,email')
            ->firstOrCreate(['user_id' => $patient->id]);
        $history = MedicalHistory::firstOrCreate(['patient_id' => $patient->id], ['updated_by' => $patient->id]);

        return response()->json([
            'user' => $patient->only(['id', 'name', 'email', 'phone', 'role']),
            'profile' => $profile,
            'medical_history' => $history,
            'allergies' => $patient->allergies()->latest()->get(),
            'caregivers' => CaregiverRelationship::with('caregiver:id,name,email,phone')
                ->where('patient_id', $patient->id)
                ->latest()
                ->get(),
        ]);
    }

    public function updateProfile(Request $request)
    {
        $patient = $request->user();
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'date_of_birth' => ['nullable', 'date'],
            'age' => ['nullable', 'integer', 'min:0', 'max:130'],
            'gender' => ['nullable', 'string', 'max:30'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:30'],
            'emergency_contact_relation' => ['nullable', 'string', 'max:60'],
            // Medical history fields
            'existing_conditions' => ['nullable', 'string', 'max:2000'],
            'past_surgeries' => ['nullable', 'string', 'max:2000'],
            'current_medications' => ['nullable', 'string', 'max:2000'],
            'family_history' => ['nullable', 'string', 'max:2000'],
            'lifestyle_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! empty($validated['name'])) {
            $patient->name = $validated['name'];
        }
        if (array_key_exists('phone', $validated)) {
            $patient->phone = $validated['phone'];
        }
        $patient->save();

        $age = $validated['age'] ?? null;
        if ($age === null && ! empty($validated['date_of_birth'])) {
            $age = \Carbon\Carbon::parse($validated['date_of_birth'])->age;
        }

        $profile = PatientProfile::updateOrCreate(
            ['user_id' => $patient->id],
            array_filter([
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'age' => $age,
                'gender' => $validated['gender'] ?? null,
                'blood_group' => $validated['blood_group'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'address' => $validated['address'] ?? null,
                'emergency_contact_name' => $validated['emergency_contact_name'] ?? null,
                'emergency_contact_phone' => $validated['emergency_contact_phone'] ?? null,
                'emergency_contact_relation' => $validated['emergency_contact_relation'] ?? null,
            ], fn ($v) => $v !== null)
        );

        $history = MedicalHistory::updateOrCreate(
            ['patient_id' => $patient->id],
            [
                'existing_conditions' => $validated['existing_conditions'] ?? $patient->medicalHistory?->existing_conditions,
                'past_surgeries' => $validated['past_surgeries'] ?? $patient->medicalHistory?->past_surgeries,
                'current_medications' => $validated['current_medications'] ?? $patient->medicalHistory?->current_medications,
                'family_history' => $validated['family_history'] ?? $patient->medicalHistory?->family_history,
                'lifestyle_notes' => $validated['lifestyle_notes'] ?? $patient->medicalHistory?->lifestyle_notes,
                'updated_by' => $patient->id,
            ]
        );

        ClinicalAccessService::log($patient, 'patient.profile_updated', 'PatientProfile', $profile->id, [], $request);

        return response()->json([
            'message' => 'Patient profile and medical history updated.',
            'profile' => $profile->fresh(),
            'medical_history' => $history->fresh(),
        ]);
    }

    public function addAllergy(Request $request)
    {
        $patient = $request->user();
        $validated = $request->validate([
            'allergen' => ['required', 'string', 'max:120'],
            'severity' => ['required', 'in:mild,moderate,severe'],
            'reaction' => ['nullable', 'string', 'max:500'],
        ]);

        $allergy = Allergy::create([
            'patient_id' => $patient->id,
            'allergen' => $validated['allergen'],
            'severity' => $validated['severity'],
            'reaction' => $validated['reaction'] ?? null,
            'recorded_by' => $patient->id,
        ]);

        return response()->json(['message' => 'Allergy added.', 'allergy' => $allergy], 201);
    }

    public function deleteAllergy(Request $request, int $id)
    {
        $allergy = Allergy::where('id', $id)->where('patient_id', $request->user()->id)->firstOrFail();
        $allergy->delete();
        return response()->json(['message' => 'Allergy removed.']);
    }

    public function authorizeCaregiver(Request $request)
    {
        $patient = $request->user();
        $validated = $request->validate([
            'caregiver_email' => ['required', 'email'],
            'relationship' => ['required', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:400'],
        ]);

        $caregiver = User::where('email', strtolower($validated['caregiver_email']))
            ->where('role', 'caregiver')
            ->first();

        if (! $caregiver) {
            return response()->json(['message' => 'No registered caregiver account found with that email.'], 404);
        }

        $rel = CaregiverRelationship::updateOrCreate(
            ['patient_id' => $patient->id, 'caregiver_id' => $caregiver->id],
            [
                'relationship' => $validated['relationship'],
                'consent_status' => 'approved',
                'authorized_at' => now(),
                'revoked_at' => null,
                'notes' => $validated['notes'] ?? null,
            ]
        );

        ClinicalAccessService::notify(
            $caregiver->id,
            'caregiver_authorized',
            'Patient Caregiver Access Granted',
            "{$patient->name} has authorized you as their caregiver ({$validated['relationship']}).",
            'normal',
            '/caregiver/dashboard'
        );
        ClinicalAccessService::log($patient, 'caregiver.authorized', 'CaregiverRelationship', $rel->id, ['caregiver_id' => $caregiver->id], $request);

        return response()->json([
            'message' => 'Caregiver access authorized.',
            'relationship' => $rel->load('caregiver:id,name,email,phone'),
        ], 201);
    }

    public function revokeCaregiver(Request $request, int $id)
    {
        $rel = CaregiverRelationship::where('id', $id)
            ->where('patient_id', $request->user()->id)
            ->firstOrFail();

        $rel->update([
            'consent_status' => 'revoked',
            'revoked_at' => now(),
        ]);

        ClinicalAccessService::log($request->user(), 'caregiver.revoked', 'CaregiverRelationship', $rel->id, [], $request);

        return response()->json(['message' => 'Caregiver authorization revoked.', 'relationship' => $rel]);
    }

    public function healthSummary(Request $request, int $patientId, MlServiceClient $ml)
    {
        if (! ClinicalAccessService::canAccessPatient($request->user(), $patientId)) {
            return response()->json(['message' => 'Forbidden: unauthorized access to patient summary.'], 403);
        }

        $patient = User::with(['patientProfile', 'medicalHistory', 'allergies'])->findOrFail($patientId);
        $payload = [
            'profile' => [
                'name' => $patient->name,
                'age' => $patient->patientProfile?->age,
                'gender' => $patient->patientProfile?->gender,
            ],
            'medical_history' => $patient->medicalHistory?->toArray() ?? [],
            'allergies' => $patient->allergies->toArray(),
            'admissions' => $patient->admissions()->latest()->take(5)->get()->toArray(),
            'predictions' => $patient->diseasePredictions()->with('submission')->latest()->take(5)->get()->map(function ($p) {
                return [
                    'predicted_disease' => $p->predicted_disease,
                    'confidence_score' => $p->confidence_score,
                    'review_status' => $p->review_status,
                    'symptoms' => $p->submission?->selected_symptoms ?? [],
                    'created_at' => $p->created_at?->toIso8601String(),
                ];
            })->toArray(),
            'observations' => $patient->healthObservations()->latest('recorded_at')->take(20)->get()->toArray(),
            'reports' => $patient->medicalReports()->latest()->take(10)->get()->toArray(),
            'doctor_notes' => $patient->doctorNotes()->with('doctor:id,name')->latest()->take(5)->get()->map(fn ($n) => [
                'doctor_name' => $n->doctor?->name,
                'note_type' => $n->note_type,
                'content' => $n->content,
                'created_at' => $n->created_at?->toIso8601String(),
            ])->toArray(),
        ];

        $summary = $ml->generateSummary($payload);
        return response()->json($summary);
    }

    public function riskAnalysis(Request $request, int $patientId, MlServiceClient $ml)
    {
        if (! ClinicalAccessService::canAccessPatient($request->user(), $patientId)) {
            return response()->json(['message' => 'Forbidden: unauthorized access to patient risk analysis.'], 403);
        }

        $patient = User::with('medicalHistory')->findOrFail($patientId);
        $observations = $patient->healthObservations()->orderBy('recorded_at')->take(50)->get()->map(fn ($o) => [
            'observation_type' => $o->observation_type,
            'value' => $o->value,
            'value_numeric' => $o->value_numeric,
            'unit' => $o->unit,
            'recorded_at' => $o->recorded_at?->toIso8601String(),
        ])->toArray();

        $latestSub = $patient->symptomSubmissions()->latest()->first();
        $recentPredictions = $patient->diseasePredictions()->latest()->take(5)->get()->toArray();

        $result = $ml->analyzeRisk([
            'observations' => $observations,
            'recent_symptoms' => $latestSub?->selected_symptoms ?? [],
            'recent_predictions' => $recentPredictions,
            'medical_history' => $patient->medicalHistory?->toArray() ?? [],
        ]);

        return response()->json($result);
    }
}
