<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\CarePlan;
use App\Models\Consultation;
use App\Models\ConsultationRequest;
use App\Models\Department;
use App\Models\DiseasePrediction;
use App\Models\DoctorNote;
use App\Models\HealthObservation;
use App\Models\PatientProfile;
use App\Models\Reminder;
use App\Models\SpecialistAssignment;
use App\Models\User;
use App\Services\ClinicalAccessService;
use App\Services\MlServiceClient;
use Illuminate\Http\Request;

class ClinicalCareController extends Controller
{
    public function dutyDoctorDashboard(Request $request)
    {
        $doctor = $request->user();

        $assignedPatientIds = PatientProfile::where('assigned_duty_doctor_id', $doctor->id)->pluck('user_id');
        $allPatientIds = User::where('role', 'patient')->pluck('id');

        $patients = User::whereIn('id', $assignedPatientIds->isNotEmpty() ? $assignedPatientIds : $allPatientIds)
            ->with(['patientProfile', 'admissions' => fn ($q) => $q->latest()->limit(1), 'diseasePredictions' => fn ($q) => $q->latest()->limit(1)])
            ->get()
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'email' => $p->email,
                    'phone' => $p->phone,
                    'profile' => $p->patientProfile,
                    'latest_admission' => $p->admissions->first(),
                    'latest_prediction' => $p->diseasePredictions->first(),
                ];
            });

        $pendingAdmissions = Admission::with(['patient:id,name,email', 'patient.patientProfile', 'latestPayment'])
            ->whereIn('status', ['pending', 'under_review'])
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 1 WHEN 'priority' THEN 2 ELSE 3 END")
            ->latest()
            ->get();

        $pendingPredictions = DiseasePrediction::with(['patient:id,name', 'submission'])
            ->where('review_status', 'pending_review')
            ->orderByDesc('emergency_flag')
            ->latest()
            ->take(20)
            ->get();

        $alertObservations = HealthObservation::with(['patient:id,name'])
            ->whereIn('alert_level', ['high', 'critical'])
            ->where('is_clinically_verified', false)
            ->latest('recorded_at')
            ->take(15)
            ->get();

        $specialists = User::where('role', 'specialist_doctor')
            ->whereHas('doctorProfile', fn ($q) => $q->where('verification_status', 'verified'))
            ->with('doctorProfile.department')
            ->get(['id', 'name', 'email']);

        $consultations = Consultation::with(['patient:id,name', 'department:id,name'])
            ->where('doctor_id', $doctor->id)
            ->orderByDesc('scheduled_at')
            ->take(10)
            ->get();

        $consultationRequests = ConsultationRequest::with(['patient:id,name', 'department:id,name'])
            ->where(fn ($q) => $q->where('doctor_id', $doctor->id)->orWhere('consultation_type', 'duty_doctor'))
            ->where('status', 'pending')
            ->latest()
            ->get();

        return response()->json([
            'doctor' => $doctor->load('doctorProfile.department'),
            'stats' => [
                'assigned_patients' => $patients->count(),
                'pending_admissions' => $pendingAdmissions->count(),
                'pending_predictions' => $pendingPredictions->count(),
                'urgent_alerts' => $alertObservations->count() + $pendingPredictions->where('emergency_flag', true)->count(),
            ],
            'patients' => $patients,
            'pending_admissions' => $pendingAdmissions,
            'pending_predictions' => $pendingPredictions,
            'alert_observations' => $alertObservations,
            'specialists' => $specialists,
            'departments' => Department::where('is_active', true)->get(),
            'consultations' => $consultations,
            'consultation_requests' => $consultationRequests,
        ]);
    }

    public function specialistDashboard(Request $request)
    {
        $specialist = $request->user();

        $assignments = SpecialistAssignment::with([
            'patient:id,name,email,phone',
            'patient.patientProfile',
            'dutyDoctor:id,name',
            'department:id,name',
            'prediction.submission',
        ])
            ->where('specialist_doctor_id', $specialist->id)
            ->latest()
            ->get();

        $consultationRequests = ConsultationRequest::with(['patient:id,name,email', 'requester:id,name', 'department:id,name'])
            ->where('doctor_id', $specialist->id)
            ->latest()
            ->get();

        $consultations = Consultation::with(['patient:id,name,email', 'department:id,name'])
            ->where('doctor_id', $specialist->id)
            ->orderByDesc('scheduled_at')
            ->get();

        return response()->json([
            'doctor' => $specialist->load('doctorProfile.department'),
            'stats' => [
                'assigned_cases' => $assignments->count(),
                'pending_requests' => $consultationRequests->where('status', 'pending')->count(),
                'scheduled_consultations' => $consultations->whereIn('status', ['scheduled', 'in_progress'])->count(),
                'completed_consultations' => $consultations->where('status', 'completed')->count(),
            ],
            'assignments' => $assignments,
            'consultation_requests' => $consultationRequests,
            'consultations' => $consultations,
        ]);
    }

    public function patientChart(Request $request, int $patientId)
    {
        $actor = $request->user();
        if (! ClinicalAccessService::canAccessPatient($actor, $patientId)) {
            return response()->json(['message' => 'Forbidden: you are not authorized to view this patient chart.'], 403);
        }

        $patient = User::with(['patientProfile.assignedDutyDoctor:id,name', 'medicalHistory', 'allergies'])
            ->where('role', 'patient')
            ->findOrFail($patientId);

        return response()->json([
            'patient' => $patient->only(['id', 'name', 'email', 'phone']),
            'profile' => $patient->patientProfile,
            'medical_history' => $patient->medicalHistory,
            'allergies' => $patient->allergies,
            'admissions' => $patient->admissions()->with('assignedDutyDoctor:id,name')->latest()->get(),
            'predictions' => $patient->diseasePredictions()->with(['submission', 'reviewer:id,name'])->latest()->get(),
            'observations' => $patient->healthObservations()->with(['recorder:id,name,role', 'verifier:id,name'])->latest('recorded_at')->get(),
            'reports' => $patient->medicalReports()->with(['uploader:id,name', 'reviewer:id,name'])->latest()->get(),
            'doctor_notes' => $patient->doctorNotes()->with('doctor:id,name,role')->latest()->get(),
            'care_plans' => $patient->carePlans()->with('doctor:id,name')->latest()->get(),
            'reminders' => $patient->reminders()->with('creator:id,name')->latest()->get(),
            'specialist_assignments' => SpecialistAssignment::with(['specialistDoctor:id,name', 'dutyDoctor:id,name', 'department:id,name'])
                ->where('patient_id', $patientId)->latest()->get(),
            'consultations' => Consultation::with(['doctor:id,name,role', 'department:id,name'])
                ->where('patient_id', $patientId)->latest('scheduled_at')->get(),
        ]);
    }

    public function storeNote(Request $request)
    {
        $doctor = $request->user();
        $validated = $request->validate([
            'patient_id' => ['required', 'exists:users,id'],
            'admission_id' => ['nullable', 'exists:admissions,id'],
            'consultation_id' => ['nullable', 'exists:consultations,id'],
            'note_type' => ['required', 'in:clinical_observation,prediction_review,specialist_opinion,followup'],
            'title' => ['required', 'string', 'max:180'],
            'content' => ['required', 'string', 'min:3', 'max:4000'],
            'is_visible_to_patient' => ['boolean'],
        ]);

        if (! ClinicalAccessService::canAccessPatient($doctor, (int) $validated['patient_id'])) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $note = DoctorNote::create([
            'patient_id' => $validated['patient_id'],
            'doctor_id' => $doctor->id,
            'admission_id' => $validated['admission_id'] ?? null,
            'consultation_id' => $validated['consultation_id'] ?? null,
            'note_type' => $validated['note_type'],
            'title' => $validated['title'],
            'content' => $validated['content'],
            'is_visible_to_patient' => $validated['is_visible_to_patient'] ?? true,
        ]);

        if ($note->is_visible_to_patient) {
            ClinicalAccessService::notify(
                $note->patient_id,
                'doctor_note',
                'New Clinical Note from Physician',
                "Dr. {$doctor->name} added a clinical note: \"{$note->title}\".",
                'normal',
                '/patient/dashboard'
            );
        }

        return response()->json(['message' => 'Doctor note saved.', 'note' => $note->load('doctor:id,name,role')], 201);
    }

    public function storeCarePlan(Request $request, MlServiceClient $ml)
    {
        $doctor = $request->user();
        $validated = $request->validate([
            'patient_id' => ['required', 'exists:users,id'],
            'title' => ['required', 'string', 'max:180'],
            'instructions' => ['required', 'string', 'min:5', 'max:4000'],
            'follow_up_date' => ['nullable', 'date'],
            'approved_for_caregiver' => ['boolean'],
        ]);

        if (! ClinicalAccessService::canAccessPatient($doctor, (int) $validated['patient_id'])) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $simplified = null;
        try {
            $simplified = $ml->explainInstructions(
                $validated['instructions'],
                $validated['title'],
                $validated['follow_up_date'] ?? null
            );
        } catch (\Throwable $e) {
            $simplified = null;
        }

        $plan = CarePlan::create([
            'patient_id' => $validated['patient_id'],
            'doctor_id' => $doctor->id,
            'title' => $validated['title'],
            'instructions' => $validated['instructions'],
            'simplified_explanation' => $simplified,
            'follow_up_date' => $validated['follow_up_date'] ?? null,
            'status' => 'active',
            'approved_for_caregiver' => $validated['approved_for_caregiver'] ?? true,
        ]);

        ClinicalAccessService::notify(
            $plan->patient_id,
            'care_plan',
            'New Doctor Care Instructions',
            "Dr. {$doctor->name} created care plan \"{$plan->title}\".",
            'high',
            '/patient/dashboard'
        );

        return response()->json(['message' => 'Care plan created.', 'care_plan' => $plan->load('doctor:id,name')], 201);
    }

    public function explainCarePlan(Request $request, int $id, MlServiceClient $ml)
    {
        $plan = CarePlan::findOrFail($id);
        if (! ClinicalAccessService::canAccessPatient($request->user(), $plan->patient_id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $explanation = $ml->explainInstructions(
            $plan->instructions,
            $plan->title,
            $plan->follow_up_date?->toDateString()
        );
        $plan->update(['simplified_explanation' => $explanation]);

        return response()->json([
            'care_plan_id' => $plan->id,
            'explanation' => $explanation,
        ]);
    }

    public function assignSpecialist(Request $request)
    {
        $dutyDoctor = $request->user();
        $validated = $request->validate([
            'patient_id' => ['required', 'exists:users,id'],
            'specialist_doctor_id' => ['required', 'exists:users,id'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'disease_prediction_id' => ['nullable', 'exists:disease_predictions,id'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'priority' => ['nullable', 'in:normal,priority,urgent'],
        ]);

        $specialist = User::where('id', $validated['specialist_doctor_id'])
            ->where('role', 'specialist_doctor')
            ->with('doctorProfile')
            ->first();

        if (! $specialist) {
            return response()->json(['message' => 'Selected user is not a specialist doctor.'], 422);
        }

        $assignment = SpecialistAssignment::create([
            'patient_id' => $validated['patient_id'],
            'duty_doctor_id' => $dutyDoctor->id,
            'specialist_doctor_id' => $specialist->id,
            'department_id' => $validated['department_id'] ?? $specialist->doctorProfile?->department_id,
            'disease_prediction_id' => $validated['disease_prediction_id'] ?? null,
            'reason' => $validated['reason'],
            'priority' => $validated['priority'] ?? 'normal',
            'status' => 'assigned',
        ]);

        ClinicalAccessService::notify(
            $specialist->id,
            'specialist_assignment',
            'New Specialist Referral Assigned',
            "Dr. {$dutyDoctor->name} referred patient {$assignment->patient->name} to you: \"{$assignment->reason}\".",
            $assignment->priority === 'urgent' ? 'urgent' : 'high',
            '/specialist/dashboard',
            ['assignment_id' => $assignment->id, 'patient_id' => $assignment->patient_id]
        );

        ClinicalAccessService::notify(
            $assignment->patient_id,
            'specialist_assigned',
            'Specialist Doctor Assigned',
            "Your duty doctor referred your case to specialist Dr. {$specialist->name}.",
            'normal',
            '/patient/dashboard'
        );

        ClinicalAccessService::log($dutyDoctor, 'specialist.assigned', 'SpecialistAssignment', $assignment->id, [
            'patient_id' => $assignment->patient_id,
            'specialist_id' => $specialist->id,
        ], $request);

        return response()->json([
            'message' => 'Specialist assigned successfully.',
            'assignment' => $assignment->load(['specialistDoctor:id,name', 'department:id,name', 'patient:id,name']),
        ], 201);
    }

    public function updateSpecialistAssignment(Request $request, int $id)
    {
        $user = $request->user();
        $assignment = SpecialistAssignment::findOrFail($id);
        if ($user->role === 'specialist_doctor' && $assignment->specialist_doctor_id !== $user->id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:assigned,accepted,completed,cancelled'],
        ]);

        $assignment->update(['status' => $validated['status']]);
        return response()->json(['message' => 'Specialist assignment updated.', 'assignment' => $assignment]);
    }

    public function reminders(Request $request)
    {
        $user = $request->user();
        if ($request->filled('patient_id')) {
            $pid = (int) $request->input('patient_id');
            if (! ClinicalAccessService::canAccessPatient($user, $pid)) {
                return response()->json(['message' => 'Forbidden.'], 403);
            }
            $reminders = Reminder::with('creator:id,name')->where('patient_id', $pid)->orderBy('due_at')->get();
        } elseif ($user->role === 'patient') {
            $reminders = Reminder::with('creator:id,name')->where('patient_id', $user->id)->orderBy('due_at')->get();
        } else {
            $reminders = Reminder::with(['patient:id,name', 'creator:id,name'])->where('created_by', $user->id)->orderBy('due_at')->get();
        }

        return response()->json(['reminders' => $reminders]);
    }

    public function storeReminder(Request $request)
    {
        $doctor = $request->user();
        $validated = $request->validate([
            'patient_id' => ['required', 'exists:users,id'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:1000'],
            'reminder_type' => ['required', 'in:medication_check,vital_monitoring,follow_up,care_instruction,consultation'],
            'due_at' => ['required', 'date'],
        ]);

        if (! ClinicalAccessService::canAccessPatient($doctor, (int) $validated['patient_id'])) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $reminder = Reminder::create([
            'patient_id' => $validated['patient_id'],
            'created_by' => $doctor->id,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'reminder_type' => $validated['reminder_type'],
            'due_at' => $validated['due_at'],
            'status' => 'pending',
        ]);

        ClinicalAccessService::notify(
            $reminder->patient_id,
            'reminder_created',
            'New Follow-Up Reminder',
            "Dr. {$doctor->name} set a reminder: \"{$reminder->title}\".",
            'normal',
            '/patient/dashboard'
        );

        return response()->json(['message' => 'Reminder created.', 'reminder' => $reminder], 201);
    }

    public function updateReminder(Request $request, int $id)
    {
        $reminder = Reminder::findOrFail($id);
        if (! ClinicalAccessService::canAccessPatient($request->user(), $reminder->patient_id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'in:pending,completed,dismissed'],
        ]);

        $reminder->update([
            'status' => $validated['status'],
            'completed_at' => $validated['status'] === 'completed' ? now() : null,
        ]);

        return response()->json(['message' => 'Reminder updated.', 'reminder' => $reminder]);
    }
}
