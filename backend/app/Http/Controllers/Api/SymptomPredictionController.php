<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DiseasePrediction;
use App\Models\PatientProfile;
use App\Models\Symptom;
use App\Models\SymptomSubmission;
use App\Models\User;
use App\Services\ClinicalAccessService;
use App\Services\MlServiceClient;
use Illuminate\Http\Request;

class SymptomPredictionController extends Controller
{
    public function supportedSymptoms(Request $request)
    {
        $query = Symptom::where('is_active', true)->orderBy('feature_index');
        if ($request->filled('search')) {
            $term = strtolower(trim((string) $request->string('search')));
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(label) LIKE ?', ["%{$term}%"])
                    ->orWhereRaw('LOWER(feature_name) LIKE ?', ["%{$term}%"])
                    ->orWhereRaw('LOWER(category) LIKE ?', ["%{$term}%"]);
            });
        }
        if ($request->filled('category')) {
            $query->where('category', $request->string('category'));
        }

        $symptoms = $query->get(['id', 'feature_name', 'label', 'category', 'feature_index']);
        $categories = Symptom::where('is_active', true)->distinct()->orderBy('category')->pluck('category');

        return response()->json([
            'count' => $symptoms->count(),
            'categories' => $categories,
            'symptoms' => $symptoms,
        ]);
    }

    public function analyze(Request $request, MlServiceClient $ml)
    {
        $user = $request->user();
        $validated = $request->validate([
            'symptoms' => ['required', 'array', 'min:1'],
            'symptoms.*' => ['required', 'string', 'max:120'],
            'additional_description' => ['nullable', 'string', 'max:2000'],
        ]);

        // Normalize and strictly validate every symptom against the trained model's feature table
        $requested = array_values(array_unique(array_map(fn ($s) => strtolower(trim($s)), $validated['symptoms'])));
        $validFeatures = Symptom::where('is_active', true)->pluck('feature_name')->all();
        $validMap = array_flip($validFeatures);

        $unsupported = [];
        foreach ($requested as $sym) {
            if (! isset($validMap[$sym])) {
                $unsupported[] = $sym;
            }
        }

        if (! empty($unsupported)) {
            return response()->json([
                'message' => 'Validation failed: one or more selected symptoms are not supported by the trained ML model.',
                'unsupported_symptoms' => $unsupported,
            ], 422);
        }

        $patient = $user;
        $history = $patient->medicalHistory?->toArray();

        // Invoke local Flask ML inference service
        $mlResult = $ml->predictDisease($requested, $history);

        if (! empty($mlResult['_validation_error'])) {
            return response()->json($mlResult['body'], 422);
        }

        // Persist submission & prediction in SQLite (additional_description stored separately, never fed as fake ML feature)
        $submission = SymptomSubmission::create([
            'patient_id' => $patient->id,
            'submitted_by' => $user->id,
            'selected_symptoms' => $requested,
            'additional_description' => $validated['additional_description'] ?? null,
            'symptom_count' => count($requested),
            'status' => 'analyzed',
        ]);

        $prediction = DiseasePrediction::create([
            'symptom_submission_id' => $submission->id,
            'patient_id' => $patient->id,
            'predicted_disease' => $mlResult['predicted_disease'],
            'confidence_score' => $mlResult['confidence_score'],
            'top_predictions' => $mlResult['top_predictions'] ?? [],
            'recommended_department' => $mlResult['specialist_recommendation']['recommended_department'] ?? null,
            'emergency_flag' => (bool) ($mlResult['emergency_flag'] ?? false),
            'red_flag_symptoms' => $mlResult['red_flag_symptoms'] ?? [],
            'low_symptom_warning' => $mlResult['low_symptom_warning'] ?? null,
            'model_name' => $mlResult['model_info']['model_name'] ?? null,
            'model_version' => $mlResult['model_info']['model_version'] ?? null,
            'disclaimer' => $mlResult['disclaimer'] ?? 'Preliminary AI-assisted assessment — not a medical diagnosis.',
            'review_status' => 'pending_review',
        ]);

        // Notify assigned duty doctor (or verified duty doctors)
        $dutyDoctorId = PatientProfile::where('user_id', $patient->id)->value('assigned_duty_doctor_id');
        $docTargets = $dutyDoctorId
            ? [$dutyDoctorId]
            : User::where('role', 'duty_doctor')->pluck('id')->all();

        foreach ($docTargets as $docId) {
            ClinicalAccessService::notify(
                $docId,
                'new_prediction',
                $prediction->emergency_flag ? 'Urgent Preliminary AI Assessment Requires Review' : 'New Preliminary AI Assessment Available',
                "{$patient->name} submitted " . count($requested) . " symptom(s). Preliminary category: {$prediction->predicted_disease}. Awaiting doctor review.",
                $prediction->emergency_flag ? 'urgent' : 'high',
                "/doctor/patients/{$patient->id}",
                ['prediction_id' => $prediction->id, 'patient_id' => $patient->id]
            );
        }

        ClinicalAccessService::log($user, 'prediction.created', 'DiseasePrediction', $prediction->id, [
            'symptom_count' => count($requested),
            'predicted_disease' => $prediction->predicted_disease,
            'emergency_flag' => $prediction->emergency_flag,
        ], $request);

        return response()->json([
            'message' => 'Preliminary symptom assessment completed and queued for duty doctor review.',
            'submission' => $submission,
            'prediction' => $prediction->load(['patient:id,name,email', 'patient.patientProfile', 'submission']),
            'ml_details' => $mlResult,
        ], 201);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = DiseasePrediction::with(['submission', 'patient:id,name,email', 'patient.patientProfile', 'reviewer:id,name']);

        if ($request->filled('patient_id')) {
            $pid = (int) $request->input('patient_id');
            if (! ClinicalAccessService::canAccessPatient($user, $pid)) {
                return response()->json(['message' => 'Forbidden.'], 403);
            }
            $query->where('patient_id', $pid);
        } elseif ($user->role === 'patient') {
            $query->where('patient_id', $user->id);
        } elseif ($user->role === 'caregiver') {
            $allowedIds = \App\Models\CaregiverRelationship::where('caregiver_id', $user->id)
                ->where('consent_status', 'approved')
                ->pluck('patient_id');
            $query->whereIn('patient_id', $allowedIds);
        } elseif ($user->role === 'specialist_doctor') {
            $allowedIds = \App\Models\SpecialistAssignment::where('specialist_doctor_id', $user->id)->pluck('patient_id');
            $query->whereIn('patient_id', $allowedIds);
        }

        if ($request->filled('review_status')) {
            $query->where('review_status', $request->string('review_status'));
        }

        return response()->json([
            'predictions' => $query->latest()->get(),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $prediction = DiseasePrediction::with(['submission', 'patient:id,name,email', 'patient.patientProfile', 'reviewer:id,name'])
            ->findOrFail($id);

        if (! ClinicalAccessService::canAccessPatient($request->user(), $prediction->patient_id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json(['prediction' => $prediction]);
    }

    public function review(Request $request, int $id)
    {
        $doctor = $request->user();
        $prediction = DiseasePrediction::findOrFail($id);

        if (! ClinicalAccessService::canAccessPatient($doctor, $prediction->patient_id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'review_status' => ['required', 'in:reviewed,needs_followup,overridden'],
            'doctor_assessment_notes' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        $prediction->update([
            'review_status' => $validated['review_status'],
            'reviewed_by' => $doctor->id,
            'reviewed_at' => now(),
            'doctor_assessment_notes' => $validated['doctor_assessment_notes'],
        ]);

        ClinicalAccessService::notify(
            $prediction->patient_id,
            'prediction_reviewed',
            'Doctor Reviewed Your Symptom Assessment',
            "Dr. {$doctor->name} reviewed your preliminary assessment ({$prediction->predicted_disease}) and added clinical guidance.",
            'normal',
            '/patient/predictions',
            ['prediction_id' => $prediction->id]
        );

        ClinicalAccessService::log($doctor, 'prediction.reviewed', 'DiseasePrediction', $prediction->id, [
            'review_status' => $prediction->review_status,
        ], $request);

        return response()->json([
            'message' => 'Prediction reviewed successfully.',
            'prediction' => $prediction->fresh(['submission', 'reviewer:id,name']),
        ]);
    }

    public function recommendSpecialist(Request $request, int $id, MlServiceClient $ml)
    {
        $prediction = DiseasePrediction::with(['submission', 'patient.medicalHistory'])->findOrFail($id);

        if (! ClinicalAccessService::canAccessPatient($request->user(), $prediction->patient_id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $rec = $ml->recommendSpecialist([
            'predicted_disease' => $prediction->predicted_disease,
            'symptoms' => $prediction->submission?->selected_symptoms ?? [],
            'medical_history' => $prediction->patient?->medicalHistory?->toArray(),
        ]);

        return response()->json($rec);
    }
}
