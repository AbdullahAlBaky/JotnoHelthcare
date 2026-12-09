<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JotnoHealthcareApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_authentication_register_login_invalid_login_logout_and_local_reset(): void
    {
        // Register new patient
        $reg = $this->postJson('/api/auth/register', [
            'name' => 'Test Patient',
            'email' => 'testpatient@example.com',
            'password' => 'SecurePass@123',
            'password_confirmation' => 'SecurePass@123',
            'role' => 'patient',
            'age' => 29,
            'gender' => 'Female',
        ]);
        $reg->assertStatus(201)->assertJsonPath('user.role', 'patient');

        // Invalid login rejected
        $this->postJson('/api/auth/login', [
            'email' => 'testpatient@example.com',
            'password' => 'WrongPassword!',
        ])->assertStatus(401);

        // Valid login
        $login = $this->postJson('/api/auth/login', [
            'email' => 'testpatient@example.com',
            'password' => 'SecurePass@123',
        ]);
        $login->assertStatus(200)->assertJsonStructure(['token', 'user']);
        $token = $login->json('token');

        // Logout
        $this->withToken($token)->postJson('/api/auth/logout')->assertStatus(200);

        // Local password reset flow
        $resetReq = $this->postJson('/api/auth/password-reset/request', [
            'email' => 'testpatient@example.com',
        ]);
        $resetReq->assertStatus(200)->assertJsonStructure(['reset_code']);
        $code = $resetReq->json('reset_code');

        $this->postJson('/api/auth/password-reset/confirm', [
            'email' => 'testpatient@example.com',
            'reset_code' => $code,
            'password' => 'NewSecurePass@456',
            'password_confirmation' => 'NewSecurePass@456',
        ])->assertStatus(200);

        $this->postJson('/api/auth/login', [
            'email' => 'testpatient@example.com',
            'password' => 'NewSecurePass@456',
        ])->assertStatus(200);
    }

    public function test_role_based_access_control_restrictions(): void
    {
        $patient = User::where('email', 'patient@jotnohealthcare.local')->firstOrFail();
        $patient2 = User::where('email', 'patient2@jotnohealthcare.local')->firstOrFail();
        $caregiver = User::where('email', 'caregiver@jotnohealthcare.local')->firstOrFail();

        // Patient cannot access Admin or Duty Doctor endpoints
        $this->actingAs($patient)->getJson('/api/admin/dashboard')->assertStatus(403);
        $this->actingAs($patient)->getJson('/api/doctor/dashboard')->assertStatus(403);

        // Caregiver CAN access authorized patient1, but MUST be blocked (403) from unauthorized patient2
        $this->actingAs($caregiver)->getJson("/api/caregiver/patients/{$patient->id}")->assertStatus(200);
        $this->actingAs($caregiver)->getJson("/api/caregiver/patients/{$patient2->id}")->assertStatus(403);
    }

    public function test_symptom_validation_and_prediction_storage_with_mocked_flask(): void
    {
        $patient = User::where('email', 'patient@jotnohealthcare.local')->firstOrFail();

        // Empty symptom list rejected
        $this->actingAs($patient)->postJson('/api/predictions/analyze', [
            'symptoms' => [],
        ])->assertStatus(422);

        // Unsupported symptom rejected strictly
        $this->actingAs($patient)->postJson('/api/predictions/analyze', [
            'symptoms' => ['itching', 'fake_made_up_symptom'],
        ])->assertStatus(422)->assertJsonFragment(['fake_made_up_symptom']);

        // Valid supported symptoms sent to Flask & stored in SQLite
        Http::fake([
            '*/api/predict-disease' => Http::response([
                'predicted_disease' => 'Fungal Skin Infection',
                'confidence_score' => 0.94,
                'top_predictions' => [
                    ['disease' => 'Fungal Skin Infection', 'confidence_score' => 0.94, 'confidence_percent' => 94.0, 'recommended_department' => 'Dermatology'],
                ],
                'specialist_recommendation' => ['recommended_department' => 'Dermatology'],
                'emergency_flag' => false,
                'red_flag_symptoms' => [],
                'model_info' => ['model_name' => 'RandomForestClassifier (general_disease_model.pkl)', 'model_version' => '2.0.0'],
                'disclaimer' => 'Preliminary AI-assisted assessment — not a medical diagnosis.',
            ], 200),
        ]);

        $resp = $this->actingAs($patient)->postJson('/api/predictions/analyze', [
            'symptoms' => ['itching', 'skin_rash', 'red_scaly_patches'],
            'additional_description' => 'Started 2 days ago on forearms',
        ]);

        $resp->assertStatus(201)
            ->assertJsonPath('prediction.predicted_disease', 'Fungal Skin Infection')
            ->assertJsonPath('prediction.review_status', 'pending_review');

        $this->assertDatabaseHas('disease_predictions', [
            'patient_id' => $patient->id,
            'predicted_disease' => 'Fungal Skin Infection',
        ]);
        $this->assertDatabaseHas('symptom_submissions', [
            'patient_id' => $patient->id,
            'additional_description' => 'Started 2 days ago on forearms',
        ]);
    }

    public function test_patient_admission_observation_report_and_doctor_workflows(): void
    {
        Storage::fake('local');

        $patient = User::where('email', 'patient@jotnohealthcare.local')->firstOrFail();
        $dutyDoc = User::where('email', 'duty.doctor@jotnohealthcare.local')->firstOrFail();
        $specDoc = User::where('email', 'specialist.cardio@jotnohealthcare.local')->firstOrFail();

        // Patient submits virtual admission
        $adm = $this->actingAs($patient)->postJson('/api/admissions', [
            'chief_complaint' => 'Persistent dizziness and mild chest discomfort',
            'complaint_duration' => '2 days',
            'priority' => 'priority',
        ]);
        $adm->assertStatus(201);
        $admId = $adm->json('admission.id');

        // Patient logs health observation
        $obs = $this->actingAs($patient)->postJson('/api/observations', [
            'observation_type' => 'temperature',
            'value' => '38.9',
            'unit' => '°C',
        ]);
        $obs->assertStatus(201)
            ->assertJsonPath('observation.is_clinically_verified', false)
            ->assertJsonPath('observation.alert_level', 'high');
        $obsId = $obs->json('observation.id');

        // Patient uploads medical report
        $rep = $this->actingAs($patient)->post('/api/reports', [
            'title' => 'Lab Blood Panel',
            'report_type' => 'lab_report',
            'file' => UploadedFile::fake()->create('blood_panel.pdf', 100, 'application/pdf'),
        ]);
        $rep->assertStatus(201);

        // Duty doctor reviews admission, verifies observation, creates note, care plan, specialist assignment, reminder
        $this->actingAs($dutyDoc)->patchJson("/api/admissions/{$admId}/review", [
            'status' => 'admitted',
            'review_notes' => 'Admitted for home telemetry monitoring.',
        ])->assertStatus(200);

        $this->actingAs($dutyDoc)->patchJson("/api/observations/{$obsId}/verify", [])
            ->assertStatus(200)
            ->assertJsonPath('observation.is_clinically_verified', true);

        $this->actingAs($dutyDoc)->postJson('/api/doctor-notes', [
            'patient_id' => $patient->id,
            'note_type' => 'clinical_observation',
            'title' => 'Home Triage Assessment',
            'content' => 'Patient monitored remotely; cardiology review requested.',
        ])->assertStatus(201);

        $this->actingAs($dutyDoc)->postJson('/api/specialist-assignments', [
            'patient_id' => $patient->id,
            'specialist_doctor_id' => $specDoc->id,
            'reason' => 'Cardiology evaluation for mild chest discomfort.',
            'priority' => 'priority',
        ])->assertStatus(201);

        $this->actingAs($dutyDoc)->postJson('/api/reminders', [
            'patient_id' => $patient->id,
            'title' => 'Morning BP Check',
            'reminder_type' => 'vital_monitoring',
            'due_at' => now()->addDay()->toIso8601String(),
        ])->assertStatus(201);
    }

    public function test_admin_doctor_verification_and_analytics(): void
    {
        $admin = User::where('email', 'admin@jotnohealthcare.local')->firstOrFail();
        $pendingDoc = User::where('email', 'new.doctor@jotnohealthcare.local')->firstOrFail();

        Http::fake([
            '*/api/health' => Http::response(['status' => 'ok', 'model_name' => 'Bernoulli Naive Bayes'], 200),
        ]);

        $this->actingAs($admin)->getJson('/api/admin/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('stats.pending_doctor_verifications', 1);

        $this->actingAs($admin)->patchJson("/api/admin/doctors/{$pendingDoc->id}/verify", [
            'verification_status' => 'verified',
        ])->assertStatus(200)->assertJsonPath('doctor.is_verified', true);

        $this->actingAs($admin)->postJson('/api/admin/departments', [
            'name' => 'Pediatrics',
            'code' => 'PED',
        ])->assertStatus(201);
    }

    public function test_admission_payments_bkash_nagad_card_masking_and_admin_verification(): void
    {
        $patient = User::where('email', 'patient@jotnohealthcare.local')->firstOrFail();
        $admin = User::where('email', 'admin@jotnohealthcare.local')->firstOrFail();

        // 1. Fetch payment config
        $this->actingAs($patient)->getJson('/api/payments/config')
            ->assertStatus(200)
            ->assertJsonPath('currency', 'BDT')
            ->assertJsonPath('fee_schedule.urgent', 1200);

        // 2. Create urgent admission (৳1,200) and pay via bKash instant local sandbox
        $adm1 = $this->actingAs($patient)->postJson('/api/admissions', [
            'chief_complaint' => 'Severe dehydration and persistent fever',
            'priority' => 'urgent',
        ])->assertStatus(201)->assertJsonPath('admission.admission_fee', 1200);
        $adm1Id = $adm1->json('admission.id');

        // Reject invalid BD mobile number for bKash
        $this->actingAs($patient)->postJson("/api/admissions/{$adm1Id}/pay", [
            'payment_method' => 'bkash',
            'payment_mode' => 'local_sandbox',
            'payer_account' => '12345',
        ])->assertStatus(422);

        // Valid bKash instant payment
        $this->actingAs($patient)->postJson("/api/admissions/{$adm1Id}/pay", [
            'payment_method' => 'bkash',
            'payment_mode' => 'local_sandbox',
            'payer_account' => '01711223344',
        ])->assertStatus(201)
            ->assertJsonPath('payment.status', 'paid')
            ->assertJsonPath('payment.amount', 1200)
            ->assertJsonPath('admission.payment_status', 'paid');

        // 3. Create normal admission (৳500) and pay via Nagad manual TrxID -> Admin verifies
        $adm2 = $this->actingAs($patient)->postJson('/api/admissions', [
            'chief_complaint' => 'Mild persistent cough and fatigue',
            'priority' => 'normal',
        ])->assertStatus(201);
        $adm2Id = $adm2->json('admission.id');

        $nagadPay = $this->actingAs($patient)->postJson("/api/admissions/{$adm2Id}/pay", [
            'payment_method' => 'nagad',
            'payment_mode' => 'manual_trx',
            'payer_account' => '01811998877',
            'transaction_id' => 'NGD99887766',
        ])->assertStatus(201)
            ->assertJsonPath('payment.status', 'pending_verification')
            ->assertJsonPath('admission.payment_status', 'pending_verification');
        $payId = $nagadPay->json('payment.id');

        // Patient cannot verify own payment (RBAC 403)
        $this->actingAs($patient)->patchJson("/api/admin/payments/{$payId}/verify", [
            'status' => 'paid',
        ])->assertStatus(403);

        // Admin verifies Nagad payment -> status becomes paid
        $this->actingAs($admin)->patchJson("/api/admin/payments/{$payId}/verify", [
            'status' => 'paid',
        ])->assertStatus(200)
            ->assertJsonPath('payment.status', 'paid')
            ->assertJsonPath('payment.admission.payment_status', 'paid');

        // 4. Card payment stores ONLY masked last-4 digits
        $adm3 = $this->actingAs($patient)->postJson('/api/admissions', [
            'chief_complaint' => 'Follow-up home check admission',
            'priority' => 'normal',
        ])->assertStatus(201);
        $this->actingAs($patient)->postJson("/api/admissions/{$adm3->json('admission.id')}/pay", [
            'payment_method' => 'card',
            'payment_mode' => 'local_sandbox',
            'payer_account' => '4242 4242 4242 9876',
        ])->assertStatus(201)
            ->assertJsonPath('payment.payer_account', 'Card **** 9876');
    }
}
