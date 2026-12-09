# API Documentation — JotnoHealthcare

## Part A: Laravel Primary REST API (`http://127.0.0.1:8000/api`)

All protected routes require `Authorization: Bearer <sanctum-token>` and `Accept: application/json`.

### 1. Authentication & Account
| Method | Endpoint | Access | Description |
|---|---|---|---|
| `GET` | `/api/health` | Public | API and SQLite health status |
| `GET` | `/api/departments` | Public | List active hospital departments |
| `POST` | `/api/auth/register` | Public | Register `patient`, `caregiver`, `duty_doctor`, or `specialist_doctor` |
| `POST` | `/api/auth/login` | Public | Authenticate user and return Sanctum bearer token |
| `POST` | `/api/auth/logout` | Auth | Revoke current access token |
| `GET` | `/api/auth/me` | Auth | Return authenticated user profile & unread notification count |
| `PUT` | `/api/auth/account` | Auth | Update account name, phone, or password |
| `POST` | `/api/auth/password-reset/request` | Public | Generate local 6-digit password reset code (15-min TTL) |
| `POST` | `/api/auth/password-reset/confirm` | Public | Confirm local reset code and set new hashed password |

### 2. Patient Profile, Admission & Symptoms
| Method | Endpoint | Roles | Description |
|---|---|---|---|
| `GET` | `/api/symptoms` | Auth | List all 132 validated ML model symptoms (supports `?search=` & `?category=`) |
| `GET` | `/api/patient/dashboard` | Patient | Aggregated patient home-care dashboard |
| `GET` / `PUT` | `/api/patient/profile` | Patient | Read or update demographics, emergency contact & medical history |
| `POST` / `DELETE` | `/api/patient/allergies` (`/{id}`) | Patient | Add or remove recorded allergies |
| `POST` / `PATCH` | `/api/patient/caregivers/authorize` (`/{id}/revoke`) | Patient | Explicitly authorize or revoke caregiver access |
| `GET` / `POST` | `/api/admissions` | Patient / Doctor / Admin | List admissions or submit new virtual admission |
| `PATCH` | `/api/admissions/{id}/review` | Duty Doctor, Admin | Review admission (`under_review`, `admitted`, `discharged`, `rejected`) |
| `POST` | `/api/predictions/analyze` | Patient | Validate symptoms → call local Flask ML → store submission & prediction in SQLite |
| `GET` | `/api/predictions` (`/{id}`) | Auth (RBAC) | View preliminary disease predictions |
| `PATCH` | `/api/predictions/{id}/review` | Doctor, Admin | Record clinical review (`reviewed`, `needs_followup`, `overridden`) & notes |
| `POST` | `/api/predictions/{id}/recommend-specialist` | Auth (RBAC) | Run rule-based specialist department suggestion |
| `GET` | `/api/patients/{patientId}/summary` | Auth (RBAC) | Generate structured patient health summary from SQLite records |
| `GET` | `/api/patients/{patientId}/risk-analysis` | Auth (RBAC) | Run transparent rule-based vital risk & trend analysis |

### 3. Health Monitoring & Medical Reports
| Method | Endpoint | Roles | Description |
|---|---|---|---|
| `GET` / `POST` | `/api/observations` | Patient, Caregiver (consented), Doctor | View or submit vital signs (auto-flags Patient-Entered vs Clinically Verified) |
| `PATCH` | `/api/observations/{id}/verify` | Doctor | Clinically verify a patient-entered observation |
| `GET` / `POST` | `/api/reports` | Patient, Doctor | List or upload PDF/image medical reports (private storage, max 10 MB) |
| `GET` | `/api/reports/{id}/download` | Auth (RBAC) | Securely stream private medical report file |
| `PATCH` | `/api/reports/{id}/review` | Doctor | Mark report reviewed by physician |

### 4. Doctor, Specialist, Caregiver, Consultation & Admin Routes
| Method | Endpoint | Roles | Description |
|---|---|---|---|
| `GET` | `/api/doctor/dashboard` | Duty Doctor, Admin | Admissions queue, priority alerts, pending AI reviews, assigned patients |
| `GET` | `/api/specialist/dashboard` | Specialist, Admin | Referred cases, consultation requests, scheduled/completed consultations |
| `GET` | `/api/doctor/patients/{patientId}` | Doctor, Admin (RBAC) | Full unified clinical patient chart |
| `POST` | `/api/doctor-notes` | Doctor | Add clinical note |
| `POST` | `/api/care-plans` | Doctor | Publish doctor-authored care plan (auto-generates local explanation) |
| `POST` | `/api/care-plans/{id}/explain` | Auth (RBAC) | Generate/refresh plain-language patient explanation of doctor instructions |
| `POST` / `PATCH` | `/api/specialist-assignments` (`/{id}`) | Duty Doctor / Specialist | Refer patient to verified specialist or update referral status |
| `GET` / `POST` / `PATCH` | `/api/reminders` (`/{id}`) | Auth (RBAC) | Create or complete patient reminders |
| `GET` / `POST` / `PATCH` | `/api/consultation-requests` (`/{id}`) | Auth | Request or accept/schedule video consultation |
| `GET` / `POST` / `PATCH` | `/api/consultations` (`/{id}`) | Auth | List, schedule, start/complete consultations & save specialist notes |
| `GET` | `/api/caregiver/dashboard` & `/patients/{id}` | Caregiver | Access explicitly consented patients only (403 otherwise) |
| `GET` / `PATCH` / `POST` | `/api/notifications` | Auth | View, mark read, mark all read, or send internal notifications |
| `GET` / `PATCH` / `POST` / `DELETE` | `/api/admin/*` | Admin | Analytics dashboard, user management, doctor verification, departments CRUD, broadcast, audit logs |

---

## Part B: Local Flask ML Microservice (`http://127.0.0.1:5001`)

| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/api/health` | Model load status, model name/version, feature & disease counts |
| `GET` | `/api/symptoms` | Exact 132 feature catalog & feature ordering from trained artifacts |
| `POST` | `/api/predict-disease` | Strict feature validation & trained `.pkl` model multi-class inference |
| `POST` | `/api/analyze-risk` | Rule-based / statistical vital-sign threshold & trend analysis (explicitly non-ML) |
| `POST` | `/api/recommend-specialist` | Rule-based specialist department mapping from prediction, symptoms & history |
| `POST` | `/api/generate-summary` | Grounded structured patient summary compiled strictly from stored DB records |
| `POST` | `/api/explain-instructions` | Local plain-language & medical-glossary breakdown of doctor care instructions |
| `POST` | `/api/extract-report-text` | Local `pypdf` plain-text preview extraction (not medical interpretation) |
