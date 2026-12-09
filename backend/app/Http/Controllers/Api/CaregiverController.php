<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CaregiverRelationship;
use App\Models\Consultation;
use App\Models\User;
use App\Services\ClinicalAccessService;
use Illuminate\Http\Request;

class CaregiverController extends Controller
{
    public function dashboard(Request $request)
    {
        $caregiver = $request->user();

        $links = CaregiverRelationship::with(['patient:id,name,email,phone', 'patient.patientProfile.assignedDutyDoctor:id,name'])
            ->where('caregiver_id', $caregiver->id)
            ->where('consent_status', 'approved')
            ->get();

        $patientIds = $links->pluck('patient_id')->all();

        $linkedPatients = $links->map(function ($link) {
            $p = $link->patient;
            return [
                'relationship_id' => $link->id,
                'relationship' => $link->relationship,
                'authorized_at' => $link->authorized_at,
                'patient' => $p->only(['id', 'name', 'email', 'phone']),
                'profile' => $p->patientProfile,
                'latest_observations' => $p->healthObservations()->latest('recorded_at')->take(5)->get(),
                'care_plans' => $p->carePlans()->with('doctor:id,name')
                    ->where('status', 'active')
                    ->where('approved_for_caregiver', true)
                    ->latest()
                    ->get(),
                'reminders' => $p->reminders()->where('status', 'pending')->orderBy('due_at')->take(5)->get(),
                'upcoming_consultations' => Consultation::where('patient_id', $p->id)
                    ->with(['doctor:id,name', 'department:id,name'])
                    ->whereIn('status', ['scheduled', 'in_progress'])
                    ->orderBy('scheduled_at')
                    ->get(),
            ];
        });

        return response()->json([
            'caregiver' => $caregiver->only(['id', 'name', 'email', 'phone', 'role']),
            'linked_patients' => $linkedPatients,
            'authorized_patient_count' => count($patientIds),
            'unread_notifications_count' => $caregiver->userNotifications()->whereNull('read_at')->count(),
        ]);
    }

    public function patientOverview(Request $request, int $patientId)
    {
        $caregiver = $request->user();
        if (! ClinicalAccessService::canAccessPatient($caregiver, $patientId)) {
            return response()->json([
                'message' => 'Forbidden: patient has not explicitly authorized your caregiver access.',
            ], 403);
        }

        $patient = User::with(['patientProfile.assignedDutyDoctor:id,name', 'medicalHistory', 'allergies'])
            ->findOrFail($patientId);

        return response()->json([
            'patient' => $patient->only(['id', 'name', 'email', 'phone']),
            'profile' => $patient->patientProfile,
            'allergies' => $patient->allergies,
            'observations' => $patient->healthObservations()->with('recorder:id,name,role')->latest('recorded_at')->take(30)->get(),
            'care_plans' => $patient->carePlans()->with('doctor:id,name')->where('approved_for_caregiver', true)->latest()->get(),
            'reminders' => $patient->reminders()->orderBy('due_at')->get(),
            'consultations' => Consultation::where('patient_id', $patient->id)->with(['doctor:id,name', 'department:id,name'])->latest('scheduled_at')->get(),
        ]);
    }
}
