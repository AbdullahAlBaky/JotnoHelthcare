<?php

namespace Database\Seeders;

use App\Models\Admission;
use App\Models\AdmissionPayment;
use App\Models\Allergy;
use App\Models\CaregiverRelationship;
use App\Models\CarePlan;
use App\Models\Consultation;
use App\Models\Department;
use App\Models\DoctorNote;
use App\Models\DoctorProfile;
use App\Models\HealthObservation;
use App\Models\MedicalHistory;
use App\Models\Notification;
use App\Models\PatientProfile;
use App\Models\Reminder;
use App\Models\Symptom;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed Hospital Departments (aligned with disease_department_map.pkl)
        $deptDefinitions = [
            ['name' => 'General Medicine', 'code' => 'GEN', 'description' => 'Primary home-care intake, general internal medicine, and upper respiratory care.'],
            ['name' => 'Internal Medicine', 'code' => 'INT', 'description' => 'Systemic infectious and febrile illnesses including dengue, typhoid, and malaria.'],
            ['name' => 'Cardiology', 'code' => 'CARD', 'description' => 'Heart, blood pressure, and circulatory disorders.'],
            ['name' => 'Neurology', 'code' => 'NEURO', 'description' => 'Brain, nerve, migraine, vertigo, and cerebrovascular conditions.'],
            ['name' => 'Dermatology', 'code' => 'DERM', 'description' => 'Skin, rash, fungal, and allergic dermatological conditions.'],
            ['name' => 'Orthopedics', 'code' => 'ORTHO', 'description' => 'Joints, spine, osteoarthritis, and musculoskeletal care.'],
            ['name' => 'Gastroenterology', 'code' => 'GASTRO', 'description' => 'Digestive tract, stomach, ulcer, and gastroenteritis care.'],
            ['name' => 'Hepatology', 'code' => 'HEPA', 'description' => 'Liver, jaundice, and viral hepatitis care.'],
            ['name' => 'Pulmonology', 'code' => 'PULM', 'description' => 'Respiratory tract, asthma, pneumonia, and lung care.'],
            ['name' => 'Endocrinology', 'code' => 'ENDO', 'description' => 'Diabetes, thyroid, and metabolic disorders.'],
            ['name' => 'Urology', 'code' => 'URO', 'description' => 'Urinary tract and renal conditions.'],
            ['name' => 'ENT', 'code' => 'ENT', 'description' => 'Ear, nose, throat, sinus, and allergic rhinitis care.'],
            ['name' => 'Hematology', 'code' => 'HEMA', 'description' => 'Blood disorders and anemia evaluation.'],
        ];

        $departments = [];
        foreach ($deptDefinitions as $d) {
            $departments[$d['name']] = Department::updateOrCreate(['name' => $d['name']], $d);
        }

        // 2. Seed Supported Symptoms strictly from models/symptom_features.json
        $catalogPath = base_path('../models/symptom_features.json');
        if (file_exists($catalogPath)) {
            $catalog = json_decode(file_get_contents($catalogPath), true);
            $validFeatureNames = [];
            foreach ($catalog['symptoms'] ?? [] as $sym) {
                $validFeatureNames[] = $sym['feature_name'];
                Symptom::updateOrCreate(
                    ['feature_name' => $sym['feature_name']],
                    [
                        'raw_column' => $sym['raw_column'] ?? $sym['feature_name'],
                        'label' => $sym['label'],
                        'category' => $sym['category'] ?? 'General & Systemic',
                        'feature_index' => $sym['index'],
                        'is_active' => true,
                    ]
                );
            }
            if (!empty($validFeatureNames)) {
                Symptom::whereNotIn('feature_name', $validFeatureNames)->delete();
            }
        }

        // 3. Seed Demo Users for all 5 roles
        $admin = User::updateOrCreate(
            ['email' => 'admin@jotnohealthcare.local'],
            [
                'name' => 'System Administrator',
                'role' => 'admin',
                'phone' => '+880-1700-000001',
                'is_active' => true,
                'is_verified' => true,
                'password' => Hash::make('Admin@1234'),
            ]
        );

        $dutyDoctor = User::updateOrCreate(
            ['email' => 'duty.doctor@jotnohealthcare.local'],
            [
                'name' => 'Dr. Farhana Rahman',
                'role' => 'duty_doctor',
                'phone' => '+880-1700-000002',
                'is_active' => true,
                'is_verified' => true,
                'password' => Hash::make('Doctor@1234'),
            ]
        );

        DoctorProfile::updateOrCreate(
            ['user_id' => $dutyDoctor->id],
            [
                'department_id' => $departments['General Medicine']->id,
                'doctor_type' => 'duty',
                'license_number' => 'BMDC-A-48219',
                'qualification' => 'MBBS, FCPS (Medicine - Part II)',
                'specialization' => 'Home Care & Internal Medicine',
                'years_experience' => 7,
                'bio' => 'Lead Duty Physician overseeing virtual admissions, preliminary AI reviews, and patient triage.',
                'verification_status' => 'verified',
                'verified_by' => $admin->id,
                'verified_at' => now(),
            ]
        );

        $pendingDoctor = User::updateOrCreate(
            ['email' => 'new.doctor@jotnohealthcare.local'],
            [
                'name' => 'Dr. Tanvir Hasan',
                'role' => 'duty_doctor',
                'phone' => '+880-1700-000012',
                'is_active' => true,
                'is_verified' => false,
                'password' => Hash::make('Doctor@1234'),
            ]
        );

        DoctorProfile::updateOrCreate(
            ['user_id' => $pendingDoctor->id],
            [
                'department_id' => $departments['General Medicine']->id,
                'doctor_type' => 'duty',
                'license_number' => 'BMDC-A-61904',
                'qualification' => 'MBBS',
                'specialization' => 'General Medicine',
                'years_experience' => 3,
                'bio' => 'Newly registered duty physician awaiting administrator credential verification.',
                'verification_status' => 'pending',
            ]
        );

        $specialistsSpec = [
            ['email' => 'specialist.cardio@jotnohealthcare.local', 'name' => 'Dr. Mahmudul Karim', 'dept' => 'Cardiology', 'license' => 'BMDC-S-21401', 'qual' => 'MBBS, MD (Cardiology)', 'spec' => 'Clinical Cardiology', 'exp' => 12],
            ['email' => 'specialist.pulmo@jotnohealthcare.local', 'name' => 'Dr. Nusrat Jahan', 'dept' => 'Pulmonology', 'license' => 'BMDC-S-31890', 'qual' => 'MBBS, MD (Chest Medicine)', 'spec' => 'Pulmonary & Respiratory Care', 'exp' => 10],
            ['email' => 'specialist.neuro@jotnohealthcare.local', 'name' => 'Dr. Rafiqul Islam', 'dept' => 'Neurology', 'license' => 'BMDC-S-19220', 'qual' => 'MBBS, FCPS (Neurology)', 'spec' => 'Neurology & Stroke Care', 'exp' => 14],
            ['email' => 'specialist.gastro@jotnohealthcare.local', 'name' => 'Dr. Sabrina Akter', 'dept' => 'Gastroenterology', 'license' => 'BMDC-S-40512', 'qual' => 'MBBS, MD (Gastroenterology)', 'spec' => 'Gastroenterology & Hepatology', 'exp' => 9],
        ];

        $specialistUsers = [];
        foreach ($specialistsSpec as $idx => $sp) {
            $u = User::updateOrCreate(
                ['email' => $sp['email']],
                [
                    'name' => $sp['name'],
                    'role' => 'specialist_doctor',
                    'phone' => '+880-1700-00002' . $idx,
                    'is_active' => true,
                    'is_verified' => true,
                    'password' => Hash::make('Specialist@1234'),
                ]
            );
            DoctorProfile::updateOrCreate(
                ['user_id' => $u->id],
                [
                    'department_id' => $departments[$sp['dept']]->id,
                    'doctor_type' => 'specialist',
                    'license_number' => $sp['license'],
                    'qualification' => $sp['qual'],
                    'specialization' => $sp['spec'],
                    'years_experience' => $sp['exp'],
                    'bio' => "Verified {$sp['dept']} specialist available for virtual consultations.",
                    'verification_status' => 'verified',
                    'verified_by' => $admin->id,
                    'verified_at' => now(),
                ]
            );
            $specialistUsers[$sp['dept']] = $u;
        }

        // Patients
        $patient1 = User::updateOrCreate(
            ['email' => 'patient@jotnohealthcare.local'],
            [
                'name' => 'Amina Chowdhury',
                'role' => 'patient',
                'phone' => '+880-1711-223344',
                'is_active' => true,
                'is_verified' => true,
                'password' => Hash::make('Patient@1234'),
            ]
        );

        PatientProfile::updateOrCreate(
            ['user_id' => $patient1->id],
            [
                'date_of_birth' => '1992-04-18',
                'age' => 34,
                'gender' => 'Female',
                'blood_group' => 'B+',
                'phone' => '+880-1711-223344',
                'address' => 'House 14, Road 7, Dhanmondi, Dhaka',
                'emergency_contact_name' => 'Sadia Chowdhury',
                'emergency_contact_phone' => '+880-1711-556677',
                'emergency_contact_relation' => 'Sister',
                'assigned_duty_doctor_id' => $dutyDoctor->id,
            ]
        );

        MedicalHistory::updateOrCreate(
            ['patient_id' => $patient1->id],
            [
                'existing_conditions' => 'Mild seasonal allergic rhinitis',
                'past_surgeries' => 'None',
                'current_medications' => 'Cetirizine 10mg PRN (as prescribed by physician)',
                'family_history' => 'Maternal Type 2 Diabetes',
                'lifestyle_notes' => 'Non-smoker, light walking 3x/week',
                'updated_by' => $patient1->id,
            ]
        );

        Allergy::firstOrCreate(
            ['patient_id' => $patient1->id, 'allergen' => 'Penicillin'],
            ['severity' => 'moderate', 'reaction' => 'Skin rash and itching', 'recorded_by' => $patient1->id]
        );

        $patient2 = User::updateOrCreate(
            ['email' => 'patient2@jotnohealthcare.local'],
            [
                'name' => 'Kamrul Hasan',
                'role' => 'patient',
                'phone' => '+880-1812-334455',
                'is_active' => true,
                'is_verified' => true,
                'password' => Hash::make('Patient@1234'),
            ]
        );

        PatientProfile::updateOrCreate(
            ['user_id' => $patient2->id],
            [
                'date_of_birth' => '1974-09-10',
                'age' => 52,
                'gender' => 'Male',
                'blood_group' => 'O+',
                'phone' => '+880-1812-334455',
                'address' => 'Sector 4, Uttara, Dhaka',
                'emergency_contact_name' => 'Nasrin Hasan',
                'emergency_contact_phone' => '+880-1812-998877',
                'emergency_contact_relation' => 'Spouse',
                'assigned_duty_doctor_id' => $dutyDoctor->id,
            ]
        );

        MedicalHistory::updateOrCreate(
            ['patient_id' => $patient2->id],
            [
                'existing_conditions' => 'Essential Hypertension (managed)',
                'past_surgeries' => 'Appendectomy (2011)',
                'current_medications' => 'Amlodipine 5mg once daily',
                'family_history' => 'Hypertension',
                'updated_by' => $patient2->id,
            ]
        );

        // Caregiver (explicitly authorized for patient1 ONLY)
        $caregiver = User::updateOrCreate(
            ['email' => 'caregiver@jotnohealthcare.local'],
            [
                'name' => 'Sadia Chowdhury',
                'role' => 'caregiver',
                'phone' => '+880-1711-556677',
                'is_active' => true,
                'is_verified' => true,
                'password' => Hash::make('Caregiver@1234'),
            ]
        );

        CaregiverRelationship::updateOrCreate(
            ['patient_id' => $patient1->id, 'caregiver_id' => $caregiver->id],
            [
                'relationship' => 'Sister',
                'consent_status' => 'approved',
                'authorized_at' => now()->subDays(5),
                'notes' => 'Authorized to view health monitoring logs, reminders, and doctor-approved care plans.',
            ]
        );

        // 4. Seed realistic clinical records for demo continuity
        if (Admission::where('patient_id', $patient1->id)->count() === 0) {
            $adm1 = Admission::create([
                'patient_id' => $patient1->id,
                'assigned_duty_doctor_id' => $dutyDoctor->id,
                'status' => 'admitted',
                'priority' => 'priority',
                'admission_fee' => 800.00,
                'payment_status' => 'paid',
                'chief_complaint' => 'Persistent low-grade fever, cough, and fatigue for 3 days',
                'complaint_duration' => '3 days',
                'current_medications' => 'Cetirizine 10mg as needed',
                'medical_history_summary' => 'Seasonal rhinitis; allergic to Penicillin.',
                'reviewed_at' => now()->subDay(),
                'review_notes' => 'Virtual home-care admission accepted. Monitor temperature and SpO2 twice daily.',
            ]);
            AdmissionPayment::create([
                'admission_id' => $adm1->id,
                'patient_id' => $patient1->id,
                'receipt_number' => 'JOTNO-PAY-DEMO-001',
                'payment_method' => 'bkash',
                'payment_mode' => 'local_sandbox',
                'amount' => 800.00,
                'currency' => 'BDT',
                'payer_account' => '01711223344',
                'transaction_id' => 'BKH261208DEMO1',
                'status' => 'paid',
                'paid_at' => now()->subDay(),
                'notes' => 'Demo bKash admission payment',
            ]);
        }

        if (Admission::where('patient_id', $patient2->id)->count() === 0) {
            $adm2 = Admission::create([
                'patient_id' => $patient2->id,
                'assigned_duty_doctor_id' => $dutyDoctor->id,
                'status' => 'pending',
                'priority' => 'priority',
                'admission_fee' => 800.00,
                'payment_status' => 'pending_verification',
                'chief_complaint' => 'Morning headaches, occasional dizziness, and elevated home blood pressure readings',
                'complaint_duration' => '5 days',
                'current_medications' => 'Amlodipine 5mg daily',
                'medical_history_summary' => 'History of hypertension.',
            ]);
            AdmissionPayment::create([
                'admission_id' => $adm2->id,
                'patient_id' => $patient2->id,
                'receipt_number' => 'JOTNO-PAY-DEMO-002',
                'payment_method' => 'nagad',
                'payment_mode' => 'manual_trx',
                'amount' => 800.00,
                'currency' => 'BDT',
                'payer_account' => '01812334455',
                'transaction_id' => 'NGD261208DEMO2',
                'status' => 'pending_verification',
                'notes' => 'Manual Nagad TrxID awaiting administrator verification',
            ]);
        }

        if (HealthObservation::where('patient_id', $patient1->id)->count() === 0) {
            $obsSamples = [
                ['type' => 'temperature', 'val' => '37.4', 'num' => 37.4, 'unit' => '°C', 'hrs' => 48, 'verified' => true, 'alert' => 'normal'],
                ['type' => 'temperature', 'val' => '38.1', 'num' => 38.1, 'unit' => '°C', 'hrs' => 24, 'verified' => false, 'alert' => 'moderate'],
                ['type' => 'temperature', 'val' => '37.6', 'num' => 37.6, 'unit' => '°C', 'hrs' => 4, 'verified' => false, 'alert' => 'normal'],
                ['type' => 'heart_rate', 'val' => '82', 'num' => 82, 'unit' => 'bpm', 'hrs' => 24, 'verified' => false, 'alert' => 'normal'],
                ['type' => 'heart_rate', 'val' => '78', 'num' => 78, 'unit' => 'bpm', 'hrs' => 4, 'verified' => false, 'alert' => 'normal'],
                ['type' => 'oxygen_saturation', 'val' => '97', 'num' => 97, 'unit' => '%', 'hrs' => 4, 'verified' => false, 'alert' => 'normal'],
                ['type' => 'blood_pressure', 'val' => '118/76', 'num' => 118, 'unit' => 'mmHg', 'hrs' => 4, 'verified' => true, 'alert' => 'normal'],
            ];
            foreach ($obsSamples as $o) {
                HealthObservation::create([
                    'patient_id' => $patient1->id,
                    'recorded_by' => $o['verified'] ? $dutyDoctor->id : $patient1->id,
                    'observation_type' => $o['type'],
                    'value' => $o['val'],
                    'value_numeric' => $o['num'],
                    'unit' => $o['unit'],
                    'recorded_at' => now()->subHours($o['hrs']),
                    'is_clinically_verified' => $o['verified'],
                    'verified_by' => $o['verified'] ? $dutyDoctor->id : null,
                    'verified_at' => $o['verified'] ? now()->subHours($o['hrs']) : null,
                    'alert_level' => $o['alert'],
                    'notes' => $o['verified'] ? 'Verified during intake check-in' : 'Home measurement logged by patient',
                ]);
            }
        }

        if (CarePlan::where('patient_id', $patient1->id)->count() === 0) {
            CarePlan::create([
                'patient_id' => $patient1->id,
                'doctor_id' => $dutyDoctor->id,
                'title' => 'Home Recovery & Vital Monitoring Plan',
                'instructions' => "Monitor temperature and SpO2 BID (morning and evening).\nMaintain adequate oral fluids and hydration throughout the day.\nRest adequately and report any dyspnea, persistent pyrexia above 39°C, or worsening cough immediately.",
                'follow_up_date' => now()->addDays(4)->toDateString(),
                'status' => 'active',
                'approved_for_caregiver' => true,
            ]);
        }

        if (DoctorNote::where('patient_id', $patient1->id)->count() === 0) {
            DoctorNote::create([
                'patient_id' => $patient1->id,
                'doctor_id' => $dutyDoctor->id,
                'note_type' => 'clinical_observation',
                'title' => 'Initial Virtual Admission Review',
                'content' => 'Patient stable for home monitoring. Vital trends within manageable limits. Advised hydration, twice-daily temperature & oxygen logging, and follow-up video check-in.',
                'is_visible_to_patient' => true,
            ]);
        }

        if (Reminder::where('patient_id', $patient1->id)->count() === 0) {
            Reminder::create([
                'patient_id' => $patient1->id,
                'created_by' => $dutyDoctor->id,
                'title' => 'Evening Temperature & SpO2 Check',
                'description' => 'Log your body temperature and pulse oximeter SpO2 reading in Health Monitoring.',
                'reminder_type' => 'vital_monitoring',
                'due_at' => now()->addHours(6),
                'status' => 'pending',
            ]);
        }

        if (Consultation::where('patient_id', $patient1->id)->count() === 0) {
            Consultation::create([
                'patient_id' => $patient1->id,
                'doctor_id' => $dutyDoctor->id,
                'scheduled_by' => $dutyDoctor->id,
                'department_id' => $departments['General Medicine']->id,
                'room_code' => 'JOTNO-DEMO-ROOM-01',
                'scheduled_at' => now()->addHours(2),
                'status' => 'scheduled',
            ]);
        }

        if (Notification::where('user_id', $patient1->id)->count() === 0) {
            Notification::create([
                'user_id' => $patient1->id,
                'type' => 'admission_update',
                'title' => 'Virtual Admission Approved',
                'message' => 'Dr. Farhana Rahman approved your virtual admission and created a home care plan.',
                'priority' => 'normal',
                'action_url' => '/patient/dashboard',
            ]);
        }

        if (Notification::where('user_id', $dutyDoctor->id)->count() === 0) {
            Notification::create([
                'user_id' => $dutyDoctor->id,
                'type' => 'new_admission',
                'title' => 'New Virtual Admission Request',
                'message' => 'Kamrul Hasan submitted a virtual admission request awaiting duty doctor review.',
                'priority' => 'high',
                'action_url' => '/doctor/dashboard',
            ]);
        }
    }
}
