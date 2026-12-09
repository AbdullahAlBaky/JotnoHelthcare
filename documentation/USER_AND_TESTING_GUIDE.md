# User Guide & Testing Documentation — JotnoHealthcare

---

## 1. Demo Accounts (Pre-Seeded in SQLite)

| Role | Name | Email | Password |
|---|---|---|---|
| **Patient** | Amina Chowdhury | `patient@jotnohealthcare.local` | `Patient@1234` |
| **Patient 2** | Kamrul Hasan | `patient2@jotnohealthcare.local` | `Patient@1234` |
| **Caregiver** | Sadia Chowdhury *(Authorized for Amina only)* | `caregiver@jotnohealthcare.local` | `Caregiver@1234` |
| **Duty Doctor (Verified)** | Dr. Farhana Rahman | `duty.doctor@jotnohealthcare.local` | `Doctor@1234` |
| **Duty Doctor (Pending)** | Dr. Tanvir Hasan *(For Admin Verification demo)* | `new.doctor@jotnohealthcare.local` | `Doctor@1234` |
| **Specialist (Cardiology)** | Dr. Mahmudul Karim | `specialist.cardio@jotnohealthcare.local` | `Specialist@1234` |
| **Specialist (Pulmonology)** | Dr. Nusrat Jahan | `specialist.pulmo@jotnohealthcare.local` | `Specialist@1234` |
| **Specialist (Neurology)** | Dr. Rafiqul Islam | `specialist.neuro@jotnohealthcare.local` | `Specialist@1234` |
| **Specialist (Gastro)** | Dr. Sabrina Akter | `specialist.gastro@jotnohealthcare.local` | `Specialist@1234` |
| **Administrator** | System Administrator | `admin@jotnohealthcare.local` | `Admin@1234` |

---

## 2. Quick User Walkthrough by Role

### Patient Workflow
1. Sign in at `/login` (or click a demo role card).
2. Complete or update personal info, medical history, allergies, and authorized caregivers under **My Profile & Caregivers**.
3. Submit an online admission request under **Virtual Admission** (with optional PDF/image report attachment).
4. Open **Symptom Assessment**, search or filter by body system, check multiple symptoms from the 132 validated model features, review them in the **Selected Symptoms Panel**, optionally add free-text notes for your doctor, and click **Analyze Symptoms**.
5. Inspect preliminary predictions in **Prediction Results**, log vitals and view trend charts in **Health Monitoring**, upload documents in **Medical Reports**, read simplified explanations of doctor care plans on your **Dashboard**, and join scheduled video calls in **Consultations**.

### Duty Doctor Workflow
1. Sign in as `duty.doctor@jotnohealthcare.local`.
2. Review incoming virtual admissions and accept patients to home care.
3. Review high/critical vital alerts and pending AI predictions in the **Priority Attention Queue**.
4. Click **Open Clinical Chart** on any patient to inspect full history, run the structured Health Summary & Rule-Based Risk Analysis, review/override AI predictions with notes, verify patient-entered vitals, publish care plans, refer to a verified specialist, set follow-up reminders, and schedule WebRTC video rooms.

### Specialist Doctor Workflow
1. Sign in as `specialist.cardio@jotnohealthcare.local` (or another specialist).
2. View referred cases, open the patient's full clinical chart, accept consultation requests, enter the WebRTC video room, document specialist notes and follow-up recommendations, and mark consultations completed.

### Caregiver Workflow
1. Sign in as `caregiver@jotnohealthcare.local`.
2. View ONLY explicitly consented linked patients (e.g., Amina Chowdhury). Log home vitals on their behalf, read doctor-approved care plans, and track reminders & consultations.

### Administrator Workflow
1. Sign in as `admin@jotnohealthcare.local`.
2. View live Chart.js platform analytics and local Flask ML health status.
3. Verify or reject pending doctors (e.g., Dr. Tanvir Hasan), manage users/roles, add/remove hospital departments, broadcast internal notifications, and audit security logs.

---

## 3. Automated Testing Suite & Execution Instructions

### A. Flask ML Service Unit & API Tests (`pytest`)
```powershell
cd JotnoHealthcare
.\ml-service\venv\Scripts\pytest.exe tests\test_ml_service.py -v
```
Tests covered (11 tests):
- Model `.pkl`, feature list, and label encoder loading
- `GET /api/health` and `GET /api/symptoms` exact 132-feature ordering
- Valid multi-symptom prediction (`Urinary tract infection`)
- Empty symptom rejection (`HTTP 422`)
- Unsupported symptom rejection (`HTTP 422`)
- Red-flag emergency escalation
- Non-ML rule-based risk & trend analysis (`is_ml_prediction == False`)
- Specialist department recommendation with comorbidity context
- Grounded patient summary generation
- Local plain-language medical instruction explainer & glossary

### B. Laravel Backend Feature & RBAC Tests (`PHPUnit`)
```powershell
cd JotnoHealthcare\backend
php artisan test
```
Tests covered (7 tests, 41 assertions):
- Registration, login, invalid login rejection, logout, local 6-digit password reset
- Strict RBAC isolation (patient blocked from admin/doctor; caregiver allowed for consented patient, `403` for non-consented patient)
- Symptom validation (`422` for empty & unsupported symptoms) + prediction persistence in SQLite
- Virtual admission, health observation alert rules, doctor clinical verification, secure report upload, doctor notes, specialist referral, reminders
- Admin dashboard stats, doctor verification, department CRUD

### C. Live Full-Stack End-to-End Integration Test
Starts Flask (`5001`), Laravel (`8000`), and Signaling Server (`8081`) and runs:
```powershell
.\ml-service\venv\Scripts\python.exe tests\test_e2e_integration.py
```
Verifies the complete live chain: Registration → Login → Virtual Admission → 132 Supported Symptoms → Unsupported Rejection → Real Flask ML Inference → SQLite Storage → Patient Dashboard → Vital Alert & Risk Engine → Genuine PNG Report Upload → Duty Doctor Review → Specialist Assignment → Specialist Video Consultation & Notes → Care Plan + Plain-Language Explanation → Reminder → Caregiver Consent Isolation (`403` → `200`) → Admin Live ML Health & Analytics.

### D. Frontend Production Build Verification
```powershell
cd JotnoHealthcare\frontend
npm run build
```
