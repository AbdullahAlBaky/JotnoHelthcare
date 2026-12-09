<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AdmissionController;
use App\Http\Controllers\Api\AdmissionPaymentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CaregiverController;
use App\Http\Controllers\Api\ClinicalCareController;
use App\Http\Controllers\Api\ConsultationController;
use App\Http\Controllers\Api\HealthObservationController;
use App\Http\Controllers\Api\MedicalReportController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\SymptomPredictionController;
use Illuminate\Support\Facades\Route;

// Public health & auth endpoints
Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'service' => 'JotnoHealthcare Laravel REST API',
    'database' => config('database.default'),
    'timestamp' => now()->toIso8601String(),
]));

Route::get('/departments', [AdminController::class, 'departments']);

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/password-reset/request', [AuthController::class, 'requestPasswordReset']);
    Route::post('/password-reset/confirm', [AuthController::class, 'confirmPasswordReset']);
});

// Authenticated API routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::put('/auth/account', [AuthController::class, 'updateAccount']);

    // Supported ML symptom catalog
    Route::get('/symptoms', [SymptomPredictionController::class, 'supportedSymptoms']);

    // Patient routes
    Route::middleware('role:patient')->prefix('patient')->group(function () {
        Route::get('/dashboard', [PatientController::class, 'dashboard']);
        Route::get('/profile', [PatientController::class, 'getProfile']);
        Route::put('/profile', [PatientController::class, 'updateProfile']);
        Route::post('/allergies', [PatientController::class, 'addAllergy']);
        Route::delete('/allergies/{id}', [PatientController::class, 'deleteAllergy']);
        Route::post('/caregivers/authorize', [PatientController::class, 'authorizeCaregiver']);
        Route::patch('/caregivers/{id}/revoke', [PatientController::class, 'revokeCaregiver']);
    });

    // Shared patient clinical analytics (RBAC checked inside controller)
    Route::get('/patients/{patientId}/summary', [PatientController::class, 'healthSummary']);
    Route::get('/patients/{patientId}/risk-analysis', [PatientController::class, 'riskAnalysis']);

    // Admissions & Admission Payments (bKash, Nagad, Rocket, Upay, Card, Bank Transfer)
    Route::get('/admissions', [AdmissionController::class, 'index']);
    Route::post('/admissions', [AdmissionController::class, 'store'])->middleware('role:patient');
    Route::patch('/admissions/{id}/review', [AdmissionController::class, 'review'])->middleware('role:duty_doctor,admin');

    Route::get('/payments/config', [AdmissionPaymentController::class, 'config']);
    Route::get('/payments', [AdmissionPaymentController::class, 'index']);
    Route::post('/admissions/{admissionId}/pay', [AdmissionPaymentController::class, 'pay'])->middleware('role:patient');
    Route::patch('/admin/payments/{id}/verify', [AdmissionPaymentController::class, 'verify'])->middleware('role:admin');

    // Symptom submissions & Disease predictions
    Route::post('/predictions/analyze', [SymptomPredictionController::class, 'analyze'])->middleware('role:patient');
    Route::get('/predictions', [SymptomPredictionController::class, 'index']);
    Route::get('/predictions/{id}', [SymptomPredictionController::class, 'show']);
    Route::patch('/predictions/{id}/review', [SymptomPredictionController::class, 'review'])->middleware('role:duty_doctor,specialist_doctor,admin');
    Route::post('/predictions/{id}/recommend-specialist', [SymptomPredictionController::class, 'recommendSpecialist']);

    // Health observations
    Route::get('/observations', [HealthObservationController::class, 'index']);
    Route::post('/observations', [HealthObservationController::class, 'store'])->middleware('role:patient,caregiver,duty_doctor,specialist_doctor');
    Route::patch('/observations/{id}/verify', [HealthObservationController::class, 'verify'])->middleware('role:duty_doctor,specialist_doctor');

    // Medical reports
    Route::get('/reports', [MedicalReportController::class, 'index']);
    Route::post('/reports', [MedicalReportController::class, 'store'])->middleware('role:patient,duty_doctor,specialist_doctor');
    Route::get('/reports/{id}/download', [MedicalReportController::class, 'download']);
    Route::patch('/reports/{id}/review', [MedicalReportController::class, 'review'])->middleware('role:duty_doctor,specialist_doctor');

    // Duty Doctor & Specialist Doctor clinical workflows
    Route::get('/doctor/dashboard', [ClinicalCareController::class, 'dutyDoctorDashboard'])->middleware('role:duty_doctor,admin');
    Route::get('/specialist/dashboard', [ClinicalCareController::class, 'specialistDashboard'])->middleware('role:specialist_doctor,admin');
    Route::get('/doctor/patients/{patientId}', [ClinicalCareController::class, 'patientChart'])->middleware('role:duty_doctor,specialist_doctor,admin');

    Route::post('/doctor-notes', [ClinicalCareController::class, 'storeNote'])->middleware('role:duty_doctor,specialist_doctor');
    Route::post('/care-plans', [ClinicalCareController::class, 'storeCarePlan'])->middleware('role:duty_doctor,specialist_doctor');
    Route::post('/care-plans/{id}/explain', [ClinicalCareController::class, 'explainCarePlan']);

    Route::post('/specialist-assignments', [ClinicalCareController::class, 'assignSpecialist'])->middleware('role:duty_doctor,admin');
    Route::patch('/specialist-assignments/{id}', [ClinicalCareController::class, 'updateSpecialistAssignment'])->middleware('role:duty_doctor,specialist_doctor,admin');

    // Reminders
    Route::get('/reminders', [ClinicalCareController::class, 'reminders']);
    Route::post('/reminders', [ClinicalCareController::class, 'storeReminder'])->middleware('role:duty_doctor,specialist_doctor');
    Route::patch('/reminders/{id}', [ClinicalCareController::class, 'updateReminder']);

    // Consultations & Video Rooms
    Route::get('/consultation-requests', [ConsultationController::class, 'listRequests']);
    Route::post('/consultation-requests', [ConsultationController::class, 'createRequest'])->middleware('role:patient,duty_doctor');
    Route::patch('/consultation-requests/{id}', [ConsultationController::class, 'respondRequest'])->middleware('role:duty_doctor,specialist_doctor,admin');

    Route::get('/consultations', [ConsultationController::class, 'index']);
    Route::post('/consultations', [ConsultationController::class, 'scheduleDirect'])->middleware('role:duty_doctor,specialist_doctor,admin');
    Route::get('/consultations/{id}', [ConsultationController::class, 'show']);
    Route::patch('/consultations/{id}', [ConsultationController::class, 'update']);

    // Caregiver routes
    Route::middleware('role:caregiver')->prefix('caregiver')->group(function () {
        Route::get('/dashboard', [CaregiverController::class, 'dashboard']);
        Route::get('/patients/{patientId}', [CaregiverController::class, 'patientOverview']);
    });

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/send', [NotificationController::class, 'send'])->middleware('role:duty_doctor,specialist_doctor,admin');

    // Administrator routes
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::patch('/users/{id}', [AdminController::class, 'updateUser']);
        Route::patch('/doctors/{userId}/verify', [AdminController::class, 'verifyDoctor']);
        Route::post('/departments', [AdminController::class, 'storeDepartment']);
        Route::put('/departments/{id}', [AdminController::class, 'updateDepartment']);
        Route::delete('/departments/{id}', [AdminController::class, 'deleteDepartment']);
        Route::get('/audit-logs', [AdminController::class, 'auditLogs']);
        Route::post('/broadcast', [AdminController::class, 'broadcastNotification']);
    });
});
