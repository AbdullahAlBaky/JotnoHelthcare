<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CaregiverRelationship;
use App\Models\HealthObservation;
use App\Models\PatientProfile;
use App\Services\ClinicalAccessService;
use Illuminate\Http\Request;

class HealthObservationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $patientId = $request->filled('patient_id') ? (int) $request->input('patient_id') : ($user->role === 'patient' ? $user->id : null);

        if ($patientId) {
            if (! ClinicalAccessService::canAccessPatient($user, $patientId)) {
                return response()->json(['message' => 'Forbidden.'], 403);
            }
            $query = HealthObservation::with(['recorder:id,name,role', 'verifier:id,name'])
                ->where('patient_id', $patientId);
        } elseif ($user->role === 'caregiver') {
            $ids = CaregiverRelationship::where('caregiver_id', $user->id)->where('consent_status', 'approved')->pluck('patient_id');
            $query = HealthObservation::with(['patient:id,name', 'recorder:id,name,role', 'verifier:id,name'])->whereIn('patient_id', $ids);
        } else {
            $query = HealthObservation::with(['patient:id,name', 'recorder:id,name,role', 'verifier:id,name']);
        }

        if ($request->filled('observation_type')) {
            $query->where('observation_type', $request->string('observation_type'));
        }

        $observations = $query->orderByDesc('recorded_at')->take(200)->get();

        return response()->json([
            'observations' => $observations,
        ]);
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $validated = $request->validate([
            'patient_id' => ['nullable', 'exists:users,id'],
            'observation_type' => ['required', 'string', 'max:60'],
            'value' => ['required', 'string', 'max:60'],
            'unit' => ['required', 'string', 'max:30'],
            'recorded_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $patientId = $actor->role === 'patient'
            ? $actor->id
            : (int) ($validated['patient_id'] ?? 0);

        if (! $patientId || ! ClinicalAccessService::canAccessPatient($actor, $patientId)) {
            return response()->json(['message' => 'Forbidden: cannot record observation for this patient.'], 403);
        }

        $isDoctor = in_array($actor->role, ['duty_doctor', 'specialist_doctor'], true);
        $numeric = $this->extractNumericValue($validated['value']);
        $alertLevel = $this->evaluateAlertRule($validated['observation_type'], $validated['value'], $numeric);

        $observation = HealthObservation::create([
            'patient_id' => $patientId,
            'recorded_by' => $actor->id,
            'observation_type' => strtolower(trim($validated['observation_type'])),
            'value' => trim($validated['value']),
            'value_numeric' => $numeric,
            'unit' => trim($validated['unit']),
            'recorded_at' => $validated['recorded_at'] ?? now(),
            'is_clinically_verified' => $isDoctor,
            'verified_by' => $isDoctor ? $actor->id : null,
            'verified_at' => $isDoctor ? now() : null,
            'alert_level' => $alertLevel,
            'notes' => $validated['notes'] ?? null,
        ]);

        // Generate internal doctor alert when monitoring observation requires attention
        if (in_array($alertLevel, ['high', 'critical'], true) && ! $isDoctor) {
            $dutyDoctorId = PatientProfile::where('user_id', $patientId)->value('assigned_duty_doctor_id');
            if ($dutyDoctorId) {
                $patientName = $observation->patient?->name ?? 'Patient';
                ClinicalAccessService::notify(
                    $dutyDoctorId,
                    'monitoring_alert',
                    strtoupper($alertLevel) . ' Vital Monitoring Alert',
                    "{$patientName} logged {$observation->observation_type}: {$observation->value} {$observation->unit} ({$alertLevel} threshold).",
                    $alertLevel === 'critical' ? 'urgent' : 'high',
                    "/doctor/patients/{$patientId}",
                    ['observation_id' => $observation->id, 'patient_id' => $patientId]
                );
            }
        }

        ClinicalAccessService::log($actor, 'observation.created', 'HealthObservation', $observation->id, [
            'patient_id' => $patientId,
            'type' => $observation->observation_type,
            'alert_level' => $alertLevel,
        ], $request);

        return response()->json([
            'message' => 'Health observation recorded.',
            'observation' => $observation->load(['recorder:id,name,role', 'verifier:id,name']),
        ], 201);
    }

    public function verify(Request $request, int $id)
    {
        $doctor = $request->user();
        $obs = HealthObservation::findOrFail($id);

        if (! ClinicalAccessService::canAccessPatient($doctor, $obs->patient_id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $obs->update([
            'is_clinically_verified' => true,
            'verified_by' => $doctor->id,
            'verified_at' => now(),
            'notes' => $validated['notes'] ?? $obs->notes,
        ]);

        return response()->json([
            'message' => 'Observation marked as clinically verified.',
            'observation' => $obs->fresh(['recorder:id,name,role', 'verifier:id,name']),
        ]);
    }

    private function extractNumericValue(string $value): ?float
    {
        if (str_contains($value, '/')) {
            $parts = explode('/', $value);
            return is_numeric(trim($parts[0])) ? (float) trim($parts[0]) : null;
        }
        return is_numeric(trim($value)) ? (float) trim($value) : null;
    }

    private function evaluateAlertRule(string $type, string $raw, ?float $num): string
    {
        if ($num === null) {
            return 'normal';
        }
        $t = strtolower(trim($type));
        if ($t === 'temperature') {
            $c = $num > 50 ? ($num - 32) * 5 / 9 : $num;
            if ($c >= 39.5 || $c < 35.0) return 'critical';
            if ($c >= 38.8 || $c < 35.5) return 'high';
            if ($c >= 37.8) return 'moderate';
            return 'normal';
        }
        if ($t === 'oxygen_saturation') {
            if ($num < 92) return 'critical';
            if ($num < 95) return 'high';
            return 'normal';
        }
        if ($t === 'heart_rate') {
            if ($num >= 130 || $num <= 45) return 'critical';
            if ($num >= 115 || $num < 50) return 'high';
            if ($num >= 100 || $num < 55) return 'moderate';
            return 'normal';
        }
        if ($t === 'blood_pressure') {
            $dia = null;
            if (str_contains($raw, '/')) {
                $parts = explode('/', $raw);
                $dia = is_numeric(trim($parts[1] ?? '')) ? (float) trim($parts[1]) : null;
            }
            if ($num >= 180 || ($dia !== null && $dia >= 120) || $num < 85) return 'critical';
            if ($num >= 160 || ($dia !== null && $dia >= 100) || $num < 90) return 'high';
            if ($num >= 140 || ($dia !== null && $dia >= 90)) return 'moderate';
            return 'normal';
        }
        if ($t === 'blood_glucose') {
            if ($num < 60 || $num >= 300) return 'critical';
            if ($num < 70 || $num >= 240) return 'high';
            if ($num >= 180) return 'moderate';
            return 'normal';
        }
        return 'normal';
    }
}
