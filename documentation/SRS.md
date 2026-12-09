# Software Requirements Specification (SRS)
## JotnoHealthcare — AI-Assisted Virtual Healthcare Platform

- **Course:** SE333 — Software Engineering Design Capstone Project (Fall 2026)
- **Department:** Department of Software Engineering
- **Institution:** Daffodil International University
- **Tagline:** *Healthcare, When You Need It.*

---

## 1. Purpose & Scope

JotnoHealthcare is a locally hosted, doctor-supervised virtual healthcare platform enabling patients to receive structured home healthcare assistance without reliance on external or paid third-party cloud APIs.

### Core Clinical Safety Principle
All machine-learning predictions and rule-based suggestions are **preliminary and non-diagnostic**. AI assists licensed physicians by organizing symptoms, prioritizing review queues, and flagging physiological threshold deviations — it never independently diagnoses, prescribes medication, or alters physician care instructions.

---

## 2. User Roles & Permissions Matrix

| Role | Primary Capabilities | Strict Access Boundaries |
|---|---|---|
| **Patient** | Register/login, profile & medical history, allergies, explicit caregiver authorization/revocation, virtual admission, structured 132-symptom ML assessment, vital monitoring, medical report upload, care plans & plain-language explainer, video consultation, reminders & notifications | Accesses ONLY own records; cannot access doctor/admin endpoints |
| **Caregiver** | View linked patient overview, submit home vital measurements, view doctor-approved care plans, reminders, consultations | Strictly restricted to patients with `consent_status = 'approved'`; HTTP 403 for all unauthorized patients |
| **Duty Doctor** | View assigned patients & incoming admissions queue, review & verify AI predictions, verify patient-entered vitals, inspect uploaded reports, author clinical notes & care plans, assign verified specialists, schedule video consultations, set reminders | Must be verified for full clinical queue access; cannot perform admin actions |
| **Specialist Doctor** | View assigned specialist referrals, open full clinical chart for referred patients, accept/schedule consultations, conduct WebRTC video rooms, write specialist notes & follow-up recommendations | Strictly restricted to patients explicitly referred or scheduled with that specialist |
| **Administrator** | Platform analytics (Chart.js), user & role management, doctor credential verification, department CRUD, internal system broadcasts, security audit log inspection, Flask ML health monitoring | Administrative oversight across system |

---

## 3. Functional Requirements

- **FR-01 Authentication & Security:** Registration, login, logout, Sanctum bearer token authentication, bcrypt password hashing, RBAC route middleware, audit logging, and local 6-digit password reset without external SMTP/email APIs.
- **FR-02 Virtual Admission:** Online admission submission with chief complaint, duration, medications, history, priority, and optional medical report upload; duty doctor review lifecycle (`pending` → `under_review` → `admitted` / `discharged` / `rejected`).
- **FR-03 Structured Symptom Assessment & ML Prediction:** Searchable, categorized multi-symptom checkbox selector dynamically loaded from the 132 exact trained model features; auto-populated patient name & age; selected symptoms panel with remove buttons; separate free-text doctor notes; strict Laravel & Flask validation rejecting empty or unsupported symptoms (`HTTP 422`); SQLite persistence; duty doctor review workflow.
- **FR-04 Health Monitoring & Rule-Based Risk Analysis:** Logging of temperature, blood pressure, heart rate, SpO2, blood glucose, and weight; Chart.js trend graphs; clear separation of **Patient-Entered** vs. **Clinically Verified** readings; automatic internal alerts for high/critical vitals; transparent non-ML rule-based risk & trend engine.
- **FR-05 Medical Report Management:** Secure PDF/image upload (max 10 MB) stored in private disk outside public webroot; RBAC-protected downloads; local PDF plain-text preview extraction (`pypdf`, explicitly non-diagnostic); physician review status.
- **FR-06 Specialist Referral & Video Consultation:** Rule-based preliminary specialist department recommendation; duty doctor referral to verified specialist; consultation request/approval/scheduling; local WebRTC video consultation room with local WebSocket signaling (`ws://127.0.0.1:8081`), media controls, and in-room chat.
- **FR-07 Care Plans, Reminders & Notifications:** Doctor-authored care plans with local plain-language patient explanations; follow-up reminders; internal role-targeted notifications with read tracking.

---

## 4. Non-Functional Requirements

- **NFR-01 Zero External API Dependency:** Core operation runs 100% locally (Vue 3, Laravel, SQLite, Python Flask, local `.pkl` model, local WebSocket signaling).
- **NFR-02 Privacy & Data Integrity:** Private file storage, explicit caregiver consent gating, role middleware, parameterized Eloquent/SQLite queries, and audit trail logging.
- **NFR-03 Clinical Transparency:** Prominent non-diagnostic disclaimers, explicit distinction between trained ML predictions and rule-based analyses, and emergency red-flag escalation notices.
