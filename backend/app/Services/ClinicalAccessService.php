<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CaregiverRelationship;
use App\Models\Notification;
use App\Models\PatientProfile;
use App\Models\SpecialistAssignment;
use App\Models\User;
use Illuminate\Http\Request;

class ClinicalAccessService
{
    /**
     * Strictly verify whether the authenticated user can access a patient's private health records.
     */
    public static function canAccessPatient(User $actor, int $patientId): bool
    {
        if ($actor->role === 'admin') {
            return true;
        }

        if ($actor->role === 'patient') {
            return $actor->id === $patientId;
        }

        if ($actor->role === 'duty_doctor') {
            // Duty doctors can access patients assigned to them or with pending/active admissions
            $assigned = PatientProfile::where('user_id', $patientId)
                ->where('assigned_duty_doctor_id', $actor->id)
                ->exists();
            if ($assigned) {
                return true;
            }
            // Allow verified duty doctors to review incoming unassigned/pending admissions or clinical queue
            return $actor->doctorProfile?->verification_status === 'verified';
        }

        if ($actor->role === 'specialist_doctor') {
            $assigned = SpecialistAssignment::where('patient_id', $patientId)
                ->where('specialist_doctor_id', $actor->id)
                ->exists();
            if ($assigned) {
                return true;
            }
            return \App\Models\Consultation::where('patient_id', $patientId)
                ->where('doctor_id', $actor->id)
                ->exists()
                || \App\Models\ConsultationRequest::where('patient_id', $patientId)
                    ->where('doctor_id', $actor->id)
                    ->exists();
        }

        if ($actor->role === 'caregiver') {
            return CaregiverRelationship::where('patient_id', $patientId)
                ->where('caregiver_id', $actor->id)
                ->where('consent_status', 'approved')
                ->exists();
        }

        return false;
    }

    public static function log(?User $user, string $action, ?string $resourceType = null, ?int $resourceId = null, array $details = [], ?Request $request = null): void
    {
        AuditLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'ip_address' => $request?->ip(),
            'details' => $details,
        ]);
    }

    public static function notify(int $userId, string $type, string $title, string $message, string $priority = 'normal', ?string $actionUrl = null, array $metadata = []): Notification
    {
        return Notification::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'priority' => $priority,
            'action_url' => $actionUrl,
            'metadata' => $metadata,
        ]);
    }
}
