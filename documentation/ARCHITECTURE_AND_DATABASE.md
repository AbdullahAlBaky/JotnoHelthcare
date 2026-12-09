# System Architecture & SQLite Database Schema Documentation

## 1. High-Level System Architecture

```text
+-------------------------------------------------------------------+
|                     Vue.js 3 Frontend (Vite :5173)                |
|  Tailwind CSS | Vue Router 4 | Axios | Chart.js | WebRTC Client   |
+---------------------+----------------------------+----------------+
                      | REST JSON (Sanctum Bearer) | WebSocket SDP/ICE
                      v                            v
+----------------------------------------+  +---------------------------+
|      Laravel 12 REST API (:8000)       |  | Local Signaling Server    |
|  Auth / RBAC / Validation / Audit Logs |  | Node.js `ws` (:8081)      |
+-----------+--------------------+-------+  +---------------------------+
            | Eloquent ORM       | Local HTTP JSON
            v                    v
+-------------------+   +-------------------------------------------+
|  SQLite Database  |   |     Python Flask ML Microservice (:5001)  |
|  (database.sqlite)|   |  Scikit-learn | Pandas | NumPy | Joblib   |
+-------------------+   +---------------------+---------------------+
                                              | Loaded Once at Startup
                                              v
                        +-------------------------------------------+
                        |   Trained Model Artifacts (`models/`)     |
                        | disease_prediction_model.pkl              |
                        | symptom_features.pkl / .json              |
                        | label_encoder.pkl / model_metadata.json   |
                        +-------------------------------------------+
```

### Architectural Responsibilities
1. **Vue.js 3 Frontend (`frontend/`):** Role-specific dashboards, 132-feature searchable symptom checklist, Chart.js analytics/vital trends, and browser WebRTC consultation room.
2. **Laravel 12 Backend (`backend/`):** Primary API, authentication authority (Laravel Sanctum), strict RBAC enforcement, caregiver consent checks, private medical file storage, SQLite persistence, audit logging, and orchestration with Flask.
3. **Python Flask ML Service (`ml-service/`):** Loads trained `.pkl` artifacts once into memory, validates exact feature order, runs multi-class disease inference, and provides local rule-based specialist mapping, non-ML health risk analysis, record summarization, plain-language instruction explanation, and local PDF text extraction.
4. **Local WebRTC Signaling Server (`signaling-server/`):** Lightweight local Node.js WebSocket server relaying room join/leave, SDP offer/answer, ICE candidates, and live consultation chat with zero paid video APIs.

---

## 2. SQLite Database Schema (22 Domain & System Tables)

JotnoHealthcare uses **SQLite exclusively** (`backend/database/database.sqlite`), defined via reproducible Laravel migrations (`backend/database/migrations/`).

| # | Table Name | Primary Key & Key Foreign Keys | Purpose |
|---|---|---|---|
| 1 | `users` | `id` | All accounts across 5 roles (`patient`, `caregiver`, `duty_doctor`, `specialist_doctor`, `admin`), active & verification flags |
| 2 | `departments` | `id` | Medical departments (`General Medicine`, `Cardiology`, `Neurology`, `Dermatology`, `Orthopedics`, `Gastroenterology`, `Pulmonology`, `Endocrinology`, `Urology`) |
| 3 | `patient_profiles` | `id`, `user_id` (unique FK), `assigned_duty_doctor_id` (FK) | Demographics, age, DOB, blood group, contact, address, emergency contact, assigned duty doctor |
| 4 | `doctor_profiles` | `id`, `user_id` (unique FK), `department_id` (FK), `verified_by` (FK) | Doctor type (`duty`/`specialist`), license number, qualification, specialization, admin verification status |
| 5 | `caregiver_relationships` | `id`, `patient_id` (FK), `caregiver_id` (FK), unique pair | Explicit patient-controlled consent (`pending`, `approved`, `revoked`) |
| 6 | `medical_histories` | `id`, `patient_id` (unique FK) | Existing conditions, past surgeries, current medications, family history, lifestyle notes |
| 7 | `allergies` | `id`, `patient_id` (FK) | Allergen name, severity (`mild`/`moderate`/`severe`), clinical reaction |
| 8 | `admissions` | `id`, `patient_id` (FK), `assigned_duty_doctor_id` (FK) | Virtual admission requests, priority, chief complaint, review status & doctor review notes |
| 9 | `symptoms` | `id`, `feature_name` (unique) | Exact 132 supported model symptom features seeded from `models/symptom_features.json` |
| 10 | `symptom_submissions` | `id`, `patient_id` (FK), `submitted_by` (FK) | Normalized selected symptom array + separately stored optional free-text patient description |
| 11 | `disease_predictions` | `id`, `symptom_submission_id` (FK), `patient_id` (FK), `reviewed_by` (FK) | Preliminary predicted disease, relative score, top-3 categories, emergency flags, disclaimer, doctor review status & clinical notes |
| 12 | `health_observations` | `id`, `patient_id` (FK), `recorded_by` (FK), `verified_by` (FK) | Vital readings, units, timestamps, `is_clinically_verified` flag, threshold alert level |
| 13 | `medical_reports` | `id`, `patient_id` (FK), `uploaded_by` (FK), `admission_id` (FK) | Secure private disk path, original filename, MIME, size, local extracted PDF text preview, doctor review flag |
| 14 | `doctor_notes` | `id`, `patient_id` (FK), `doctor_id` (FK), `admission_id` (FK), `consultation_id` (FK) | Physician observations, prediction review notes, specialist opinions |
| 15 | `care_plans` | `id`, `patient_id` (FK), `doctor_id` (FK) | Doctor-authored instructions, cached local plain-language explanation JSON, follow-up date, caregiver sharing toggle |
| 16 | `specialist_assignments` | `id`, `patient_id` (FK), `duty_doctor_id` (FK), `specialist_doctor_id` (FK), `department_id` (FK), `disease_prediction_id` (FK) | Formal duty-doctor-to-specialist referrals |
| 17 | `consultation_requests` | `id`, `patient_id` (FK), `requested_by` (FK), `doctor_id` (FK), `department_id` (FK) | Patient/doctor video consultation requests and doctor acceptance |
| 18 | `consultations` | `id`, `consultation_request_id` (FK), `patient_id` (FK), `doctor_id` (FK), `room_code` (unique) | Scheduled/live/completed video consultation sessions, specialist notes, follow-up recommendations |
| 19 | `reminders` | `id`, `patient_id` (FK), `created_by` (FK) | Doctor-created monitoring and follow-up reminders for patients |
| 20 | `notifications` | `id`, `user_id` (FK) | Internal alerts for admissions, predictions, vitals, consultations, care plans, broadcasts |
| 21 | `audit_logs` | `id`, `user_id` (FK) | Security & clinical action trail (auth, profile changes, predictions, reports, doctor verification) |
| 22 | `local_password_resets` | `id` | Time-limited local 6-digit password reset codes (no external email dependency) |
