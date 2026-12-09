<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MedicalReport;
use App\Models\PatientProfile;
use App\Services\ClinicalAccessService;
use App\Services\MlServiceClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MedicalReportController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $patientId = $request->filled('patient_id') ? (int) $request->input('patient_id') : ($user->role === 'patient' ? $user->id : null);

        if ($patientId) {
            if (! ClinicalAccessService::canAccessPatient($user, $patientId)) {
                return response()->json(['message' => 'Forbidden.'], 403);
            }
            $reports = MedicalReport::with(['uploader:id,name,role', 'reviewer:id,name'])
                ->where('patient_id', $patientId)
                ->latest()
                ->get();
        } else {
            if (! in_array($user->role, ['duty_doctor', 'specialist_doctor', 'admin'], true)) {
                return response()->json(['message' => 'Forbidden.'], 403);
            }
            $reports = MedicalReport::with(['patient:id,name', 'uploader:id,name,role', 'reviewer:id,name'])
                ->latest()
                ->take(100)
                ->get();
        }

        return response()->json(['reports' => $reports]);
    }

    public function store(Request $request, MlServiceClient $ml)
    {
        $user = $request->user();
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'report_type' => ['nullable', 'string', 'max:60'],
            'admission_id' => ['nullable', 'exists:admissions,id'],
            'patient_id' => ['nullable', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $patientId = $user->role === 'patient' ? $user->id : (int) ($validated['patient_id'] ?? 0);
        if (! $patientId || ! ClinicalAccessService::canAccessPatient($user, $patientId)) {
            return response()->json(['message' => 'Forbidden: cannot upload medical report for this patient.'], 403);
        }

        $file = $request->file('file');
        // Store strictly in private local storage (not public webroot)
        $storedPath = $file->store("private_reports/patient_{$patientId}", 'local');
        $fullPath = Storage::disk('local')->path($storedPath);

        $extractedText = null;
        if (strtolower($file->getClientOriginalExtension()) === 'pdf') {
            $extractedText = $ml->extractPdfText($fullPath, $file->getClientOriginalName());
        }

        $report = MedicalReport::create([
            'patient_id' => $patientId,
            'uploaded_by' => $user->id,
            'admission_id' => $validated['admission_id'] ?? null,
            'title' => $validated['title'],
            'report_type' => $validated['report_type'] ?? 'lab_report',
            'file_path' => $storedPath,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'file_size' => $file->getSize(),
            'extracted_text' => $extractedText,
            'notes' => $validated['notes'] ?? null,
        ]);

        $dutyDoctorId = PatientProfile::where('user_id', $patientId)->value('assigned_duty_doctor_id');
        if ($dutyDoctorId && $dutyDoctorId !== $user->id) {
            ClinicalAccessService::notify(
                $dutyDoctorId,
                'report_uploaded',
                'New Medical Report Uploaded',
                "{$report->patient->name} uploaded report \"{$report->title}\" for review.",
                'normal',
                "/doctor/patients/{$patientId}",
                ['report_id' => $report->id]
            );
        }

        ClinicalAccessService::log($user, 'report.uploaded', 'MedicalReport', $report->id, [
            'patient_id' => $patientId,
            'mime_type' => $report->mime_type,
        ], $request);

        return response()->json([
            'message' => 'Medical report uploaded securely.',
            'report' => $report->load(['uploader:id,name,role']),
        ], 201);
    }

    public function download(Request $request, int $id)
    {
        $report = MedicalReport::findOrFail($id);
        if (! ClinicalAccessService::canAccessPatient($request->user(), $report->patient_id)) {
            return response()->json(['message' => 'Forbidden: unauthorized report access.'], 403);
        }

        if (! Storage::disk('local')->exists($report->file_path)) {
            return response()->json(['message' => 'Report file not found on storage.'], 404);
        }

        ClinicalAccessService::log($request->user(), 'report.downloaded', 'MedicalReport', $report->id, [], $request);

        return Storage::disk('local')->download($report->file_path, $report->original_filename);
    }

    public function review(Request $request, int $id)
    {
        $doctor = $request->user();
        $report = MedicalReport::findOrFail($id);

        if (! ClinicalAccessService::canAccessPatient($doctor, $report->patient_id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1500'],
        ]);

        $report->update([
            'doctor_reviewed' => true,
            'reviewed_by' => $doctor->id,
            'notes' => $validated['notes'] ?? $report->notes,
        ]);

        return response()->json([
            'message' => 'Medical report marked as reviewed.',
            'report' => $report->fresh(['reviewer:id,name']),
        ]);
    }
}
