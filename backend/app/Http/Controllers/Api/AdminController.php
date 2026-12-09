<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\AdmissionPayment;
use App\Models\AuditLog;
use App\Models\Consultation;
use App\Models\Department;
use App\Models\DiseasePrediction;
use App\Models\DoctorProfile;
use App\Models\HealthObservation;
use App\Models\MedicalReport;
use App\Models\User;
use App\Services\ClinicalAccessService;
use App\Services\MlServiceClient;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function dashboard(MlServiceClient $ml)
    {
        $roleCounts = User::selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');
        $admissionStatuses = Admission::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $consultationStatuses = Consultation::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $predictionStatuses = DiseasePrediction::selectRaw('review_status, count(*) as total')->groupBy('review_status')->pluck('total', 'review_status');

        $pendingDoctors = User::whereIn('role', ['duty_doctor', 'specialist_doctor'])
            ->whereHas('doctorProfile', fn ($q) => $q->where('verification_status', 'pending'))
            ->with('doctorProfile.department')
            ->get();

        $mlHealth = ['status' => 'unreachable'];
        try {
            $mlHealth = $ml->health();
        } catch (\Throwable $e) {
            $mlHealth = ['status' => 'unreachable', 'error' => $e->getMessage()];
        }

        return response()->json([
            'stats' => [
                'total_users' => User::count(),
                'total_patients' => (int) ($roleCounts['patient'] ?? 0),
                'total_caregivers' => (int) ($roleCounts['caregiver'] ?? 0),
                'total_duty_doctors' => (int) ($roleCounts['duty_doctor'] ?? 0),
                'total_specialist_doctors' => (int) ($roleCounts['specialist_doctor'] ?? 0),
                'pending_doctor_verifications' => $pendingDoctors->count(),
                'total_admissions' => Admission::count(),
                'total_predictions' => DiseasePrediction::count(),
                'total_consultations' => Consultation::count(),
                'total_observations' => HealthObservation::count(),
                'total_reports' => MedicalReport::count(),
                'total_departments' => Department::count(),
                'total_revenue_bdt' => (float) AdmissionPayment::where('status', 'paid')->sum('amount'),
                'pending_payment_verifications' => AdmissionPayment::where('status', 'pending_verification')->count(),
            ],
            'charts' => [
                'users_by_role' => $roleCounts,
                'admissions_by_status' => $admissionStatuses,
                'consultations_by_status' => $consultationStatuses,
                'predictions_by_review_status' => $predictionStatuses,
            ],
            'pending_doctors' => $pendingDoctors,
            'recent_payments' => AdmissionPayment::with(['patient:id,name,email', 'admission:id,priority,status'])
                ->latest()->take(25)->get(),
            'recent_audit_logs' => AuditLog::with('user:id,name,role')->latest()->take(20)->get(),
            'ml_service_health' => $mlHealth,
        ]);
    }

    public function users(Request $request)
    {
        $query = User::with(['doctorProfile.department', 'patientProfile']);
        if ($request->filled('role')) {
            $query->where('role', $request->string('role'));
        }
        if ($request->filled('search')) {
            $term = strtolower(trim((string) $request->string('search')));
            $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ["%{$term}%"])->orWhereRaw('LOWER(email) LIKE ?', ["%{$term}%"]));
        }

        return response()->json([
            'users' => $query->latest()->get(),
        ]);
    }

    public function updateUser(Request $request, int $id)
    {
        $target = User::findOrFail($id);
        $validated = $request->validate([
            'role' => ['sometimes', Rule::in(['patient', 'caregiver', 'duty_doctor', 'specialist_doctor', 'admin'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($target->id === $request->user()->id && isset($validated['is_active']) && ! $validated['is_active']) {
            return response()->json(['message' => 'You cannot deactivate your own admin account.'], 422);
        }

        $target->update($validated);
        ClinicalAccessService::log($request->user(), 'admin.user_updated', 'User', $target->id, $validated, $request);

        return response()->json(['message' => 'User updated.', 'user' => $target->fresh(['doctorProfile', 'patientProfile'])]);
    }

    public function verifyDoctor(Request $request, int $userId)
    {
        $validated = $request->validate([
            'verification_status' => ['required', 'in:verified,rejected,pending'],
        ]);

        $doctor = User::whereIn('role', ['duty_doctor', 'specialist_doctor'])->findOrFail($userId);
        $profile = DoctorProfile::firstOrCreate(['user_id' => $doctor->id]);

        $profile->update([
            'verification_status' => $validated['verification_status'],
            'verified_by' => $request->user()->id,
            'verified_at' => $validated['verification_status'] === 'verified' ? now() : null,
        ]);

        $doctor->update(['is_verified' => $validated['verification_status'] === 'verified']);

        ClinicalAccessService::notify(
            $doctor->id,
            'doctor_verification',
            'Doctor Verification Status Updated',
            "Administrator updated your verification status to \"{$validated['verification_status']}\".",
            'high'
        );

        ClinicalAccessService::log($request->user(), 'admin.doctor_verified', 'DoctorProfile', $profile->id, [
            'doctor_user_id' => $doctor->id,
            'status' => $validated['verification_status'],
        ], $request);

        return response()->json([
            'message' => 'Doctor verification status updated.',
            'doctor' => $doctor->fresh('doctorProfile.department'),
        ]);
    }

    public function departments()
    {
        return response()->json([
            'departments' => Department::withCount('doctors')->orderBy('name')->get(),
        ]);
    }

    public function storeDepartment(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:departments,name'],
            'code' => ['required', 'string', 'max:20', 'unique:departments,code'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $dept = Department::create([
            'name' => $validated['name'],
            'code' => strtoupper($validated['code']),
            'description' => $validated['description'] ?? null,
            'is_active' => true,
        ]);

        return response()->json(['message' => 'Department created.', 'department' => $dept], 201);
    }

    public function updateDepartment(Request $request, int $id)
    {
        $dept = Department::findOrFail($id);
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120', Rule::unique('departments', 'name')->ignore($dept->id)],
            'code' => ['sometimes', 'string', 'max:20', Rule::unique('departments', 'code')->ignore($dept->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $dept->update($validated);
        return response()->json(['message' => 'Department updated.', 'department' => $dept]);
    }

    public function deleteDepartment(int $id)
    {
        $dept = Department::findOrFail($id);
        $dept->delete();
        return response()->json(['message' => 'Department deleted.']);
    }

    public function auditLogs()
    {
        return response()->json([
            'audit_logs' => AuditLog::with('user:id,name,email,role')->latest()->take(100)->get(),
        ]);
    }

    public function broadcastNotification(Request $request)
    {
        $validated = $request->validate([
            'target_role' => ['required', 'in:all,patient,caregiver,duty_doctor,specialist_doctor'],
            'title' => ['required', 'string', 'max:180'],
            'message' => ['required', 'string', 'max:2000'],
            'priority' => ['nullable', 'in:normal,high,urgent'],
        ]);

        $query = User::where('is_active', true);
        if ($validated['target_role'] !== 'all') {
            $query->where('role', $validated['target_role']);
        }
        $ids = $query->pluck('id');
        foreach ($ids as $uid) {
            ClinicalAccessService::notify(
                $uid,
                'system_broadcast',
                $validated['title'],
                $validated['message'],
                $validated['priority'] ?? 'normal'
            );
        }

        ClinicalAccessService::log($request->user(), 'admin.broadcast_sent', null, null, [
            'target_role' => $validated['target_role'],
            'recipient_count' => $ids->count(),
        ], $request);

        return response()->json([
            'message' => "Notification sent to {$ids->count()} user(s).",
            'recipient_count' => $ids->count(),
        ]);
    }
}
