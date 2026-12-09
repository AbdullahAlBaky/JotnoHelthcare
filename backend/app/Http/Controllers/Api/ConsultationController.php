<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CaregiverRelationship;
use App\Models\Consultation;
use App\Models\ConsultationRequest;
use App\Models\PatientProfile;
use App\Models\User;
use App\Services\ClinicalAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ConsultationController extends Controller
{
    public function listRequests(Request $request)
    {
        $user = $request->user();
        $query = ConsultationRequest::with(['patient:id,name,email', 'requester:id,name,role', 'doctor:id,name,role', 'department:id,name', 'consultation']);

        if ($user->role === 'patient') {
            $query->where('patient_id', $user->id);
        } elseif ($user->role === 'duty_doctor') {
            $query->where(fn ($q) => $q->where('doctor_id', $user->id)->orWhere('requested_by', $user->id)->orWhere('consultation_type', 'duty_doctor'));
        } elseif ($user->role === 'specialist_doctor') {
            $query->where('doctor_id', $user->id);
        } elseif ($user->role === 'caregiver') {
            $ids = CaregiverRelationship::where('caregiver_id', $user->id)->where('consent_status', 'approved')->pluck('patient_id');
            $query->whereIn('patient_id', $ids);
        }

        return response()->json(['requests' => $query->latest()->get()]);
    }

    public function createRequest(Request $request)
    {
        $actor = $request->user();
        $validated = $request->validate([
            'patient_id' => ['nullable', 'exists:users,id'],
            'doctor_id' => ['nullable', 'exists:users,id'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'consultation_type' => ['required', 'in:duty_doctor,specialist'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'preferred_time' => ['nullable', 'date'],
        ]);

        $patientId = $actor->role === 'patient' ? $actor->id : (int) ($validated['patient_id'] ?? 0);
        if (! $patientId || ! ClinicalAccessService::canAccessPatient($actor, $patientId)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $doctorId = $validated['doctor_id'] ?? null;
        if (! $doctorId && $validated['consultation_type'] === 'duty_doctor') {
            $doctorId = PatientProfile::where('user_id', $patientId)->value('assigned_duty_doctor_id')
                ?? User::where('role', 'duty_doctor')->value('id');
        }

        $req = ConsultationRequest::create([
            'patient_id' => $patientId,
            'requested_by' => $actor->id,
            'doctor_id' => $doctorId,
            'department_id' => $validated['department_id'] ?? null,
            'consultation_type' => $validated['consultation_type'],
            'reason' => $validated['reason'],
            'preferred_time' => $validated['preferred_time'] ?? now()->addHours(2),
            'status' => 'pending',
        ]);

        if ($doctorId) {
            ClinicalAccessService::notify(
                $doctorId,
                'consultation_request',
                'New Video Consultation Request',
                "Consultation requested for {$req->patient->name}: \"{$req->reason}\".",
                'high',
                $validated['consultation_type'] === 'specialist' ? '/specialist/dashboard' : '/doctor/dashboard',
                ['consultation_request_id' => $req->id]
            );
        }

        return response()->json([
            'message' => 'Consultation request submitted.',
            'request' => $req->load(['doctor:id,name', 'department:id,name']),
        ], 201);
    }

    public function respondRequest(Request $request, int $id)
    {
        $doctor = $request->user();
        $req = ConsultationRequest::with('patient')->findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', 'in:accepted,scheduled,declined'],
            'scheduled_at' => ['nullable', 'date'],
            'response_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $req->update([
            'doctor_id' => $req->doctor_id ?? $doctor->id,
            'status' => $validated['status'],
            'response_notes' => $validated['response_notes'] ?? null,
        ]);

        $consultation = null;
        if (in_array($validated['status'], ['accepted', 'scheduled'], true)) {
            $consultation = Consultation::create([
                'consultation_request_id' => $req->id,
                'patient_id' => $req->patient_id,
                'doctor_id' => $doctor->id,
                'scheduled_by' => $doctor->id,
                'department_id' => $req->department_id ?? $doctor->doctorProfile?->department_id,
                'room_code' => 'JOTNO-' . strtoupper(Str::random(10)),
                'scheduled_at' => $validated['scheduled_at'] ?? $req->preferred_time ?? now()->addHour(),
                'status' => 'scheduled',
            ]);
            $req->update(['status' => 'scheduled']);

            ClinicalAccessService::notify(
                $req->patient_id,
                'consultation_scheduled',
                'Video Consultation Scheduled',
                "Dr. {$doctor->name} scheduled your video consultation for " . $consultation->scheduled_at->format('M d, Y H:i') . ".",
                'high',
                "/consultations/{$consultation->id}",
                ['consultation_id' => $consultation->id]
            );
        }

        return response()->json([
            'message' => 'Consultation request updated.',
            'request' => $req->fresh(),
            'consultation' => $consultation,
        ]);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Consultation::with(['patient:id,name,email', 'doctor:id,name,role', 'department:id,name']);

        if ($user->role === 'patient') {
            $query->where('patient_id', $user->id);
        } elseif (in_array($user->role, ['duty_doctor', 'specialist_doctor'], true)) {
            $query->where('doctor_id', $user->id);
        } elseif ($user->role === 'caregiver') {
            $ids = CaregiverRelationship::where('caregiver_id', $user->id)->where('consent_status', 'approved')->pluck('patient_id');
            $query->whereIn('patient_id', $ids);
        }

        return response()->json([
            'consultations' => $query->orderByDesc('scheduled_at')->get(),
            'signaling_ws_url' => config('services.signaling.ws_url'),
        ]);
    }

    public function scheduleDirect(Request $request)
    {
        $doctor = $request->user();
        $validated = $request->validate([
            'patient_id' => ['required', 'exists:users,id'],
            'doctor_id' => ['nullable', 'exists:users,id'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'scheduled_at' => ['required', 'date'],
        ]);

        $targetDoctorId = $validated['doctor_id'] ?? $doctor->id;
        $targetDoctor = User::with('doctorProfile')->findOrFail($targetDoctorId);

        $consultation = Consultation::create([
            'patient_id' => $validated['patient_id'],
            'doctor_id' => $targetDoctor->id,
            'scheduled_by' => $doctor->id,
            'department_id' => $validated['department_id'] ?? $targetDoctor->doctorProfile?->department_id,
            'room_code' => 'JOTNO-' . strtoupper(Str::random(10)),
            'scheduled_at' => $validated['scheduled_at'],
            'status' => 'scheduled',
        ]);

        ClinicalAccessService::notify(
            $consultation->patient_id,
            'consultation_scheduled',
            'Video Consultation Scheduled',
            "A video consultation with Dr. {$targetDoctor->name} has been scheduled.",
            'high',
            "/consultations/{$consultation->id}"
        );

        return response()->json([
            'message' => 'Video consultation scheduled.',
            'consultation' => $consultation->load(['patient:id,name', 'doctor:id,name', 'department:id,name']),
        ], 201);
    }

    public function show(Request $request, int $id)
    {
        $consultation = Consultation::with(['patient:id,name,email', 'patient.patientProfile', 'doctor:id,name,role', 'department:id,name'])
            ->findOrFail($id);

        if (! ClinicalAccessService::canAccessPatient($request->user(), $consultation->patient_id)
            && $request->user()->id !== $consultation->doctor_id) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return response()->json([
            'consultation' => $consultation,
            'signaling_ws_url' => config('services.signaling.ws_url'),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $user = $request->user();
        $consultation = Consultation::findOrFail($id);

        if ($user->id !== $consultation->doctor_id && $user->id !== $consultation->patient_id && $user->role !== 'admin') {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'status' => ['sometimes', 'in:scheduled,in_progress,completed,cancelled'],
            'specialist_notes' => ['nullable', 'string', 'max:4000'],
            'follow_up_recommendations' => ['nullable', 'string', 'max:3000'],
        ]);

        $updates = [];
        if (isset($validated['status'])) {
            $updates['status'] = $validated['status'];
            if ($validated['status'] === 'in_progress' && ! $consultation->started_at) {
                $updates['started_at'] = now();
            }
            if ($validated['status'] === 'completed' && ! $consultation->ended_at) {
                $updates['ended_at'] = now();
            }
        }
        if (in_array($user->role, ['duty_doctor', 'specialist_doctor', 'admin'], true)) {
            if (array_key_exists('specialist_notes', $validated)) {
                $updates['specialist_notes'] = $validated['specialist_notes'];
            }
            if (array_key_exists('follow_up_recommendations', $validated)) {
                $updates['follow_up_recommendations'] = $validated['follow_up_recommendations'];
            }
        }

        $consultation->update($updates);

        if (($updates['status'] ?? null) === 'completed') {
            ClinicalAccessService::notify(
                $consultation->patient_id,
                'consultation_completed',
                'Consultation Completed',
                'Your video consultation has concluded. Review any doctor notes and follow-up recommendations in your dashboard.',
                'normal',
                "/consultations/{$consultation->id}"
            );
        }

        return response()->json([
            'message' => 'Consultation updated.',
            'consultation' => $consultation->fresh(['patient:id,name', 'doctor:id,name', 'department:id,name']),
        ]);
    }
}
