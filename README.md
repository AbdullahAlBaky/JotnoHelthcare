# JotnoHealthcare — AI-Assisted Virtual Healthcare Platform

> **Tagline:** *Healthcare, When You Need It.*  
> **Academic Context:** SE333 Software Engineering Design Capstone Project — Fall 2026  
> **Department:** Software Engineering, Daffodil International University  

---

## 1. Project Introduction & Objectives

**JotnoHealthcare** is a locally runnable, full-stack, doctor-supervised virtual healthcare platform built from scratch using **Vue.js 3**, **Laravel (PHP)**, **SQLite**, **Python Flask + Scikit-learn**, and **WebRTC with local WebSocket signaling**.

### Key Objectives
- Enable patients to register, complete online virtual admission, track home vitals, upload medical reports, and submit structured symptoms for preliminary AI-assisted assessment.
- Enforce a **doctor-supervised healthcare model** where duty doctors review every preliminary prediction, verify home vital measurements, author care plans, and refer patients to verified specialist doctors.
- Operate **100% locally** with **zero paid or external cloud APIs** (no OpenAI, Gemini, Claude, Firebase, Supabase, or paid video/email APIs).
- Enforce healthcare privacy through role-based access control (5 user roles), explicit patient-controlled caregiver consent, private medical report storage, and security audit logging.

> **Healthcare Safety Disclaimer:** JotnoHealthcare is an academic capstone software prototype, **not** a clinically validated medical device. All ML disease predictions are preliminary and non-diagnostic. The platform never independently diagnoses, prescribes medication, or alters physician care instructions.

---

## 2. Technology Stack (Strict Compliance)

| Layer | Technologies |
|---|---|
| **Frontend** | Vue.js 3, JavaScript, Tailwind CSS 3, Vue Router 4, Axios, Chart.js (`vue-chartjs`), Vite |
| **Main Backend** | Laravel 12 (PHP 8.2+), Laravel Sanctum REST API, RBAC Middleware |
| **Database** | **SQLite ONLY** (`backend/database/database.sqlite`), 23 tables via migrations & seeders (including local Admission Payments) |
| **ML Service** | Python 3.12, Flask, Scikit-learn, Pandas, NumPy, Joblib, PyPDF |
| **ML Training** | Reproducible Jupyter Notebook (`ml-training/disease_prediction_training.ipynb`) |
| **Video Consultation** | Browser WebRTC (`RTCPeerConnection`) + Local Node.js WebSocket Signaling Server (`signaling-server/`) |

---

## 3. System Architecture

```text
Vue.js 3 Frontend (:5173)
        |  Axios REST API (Bearer Token)        \ WebSocket SDP/ICE (:8081)
        v                                        v
Laravel 12 Backend (:8000)                Local Signaling Server
   |                 |
   | SQLite          | Local HTTP JSON
   v                 v
database.sqlite   Python Flask ML Service (:5005)
                     | Loads Saved .pkl Artifacts Once
                     v
                  models/general_disease_model.pkl + symptom_binarizer.pkl + disease_department_map.pkl
```

---

## 4. Machine Learning Model Summary

- **Active Production Model (`v2.0.0`):** **RandomForestClassifier** (`models/general_disease_model.pkl`, 200 trees, `max_depth=20`, `min_samples_leaf=2`) paired with `MultiLabelBinarizer` (`models/symptom_binarizer.pkl`) and `models/disease_department_map.pkl` trained on `datasets/jotno_synthetic_disease_dataset.csv`.
  - **Supported Symptoms:** **92 validated clinical symptom features** mapped in exact training order.
  - **Supported Diseases:** **18 disease categories** mapped directly to **13 hospital departments** (`General Medicine`, `Internal Medicine`, `Cardiology`, `Neurology`, `Dermatology`, `Orthopedics`, `Gastroenterology`, `Hepatology`, `Pulmonology`, `Endocrinology`, `Urology`, `ENT`, `Hematology`).
- **Strict Feature Mapping:** All 92 normalized training features are exported to `models/symptom_features.pkl` and `models/symptom_features.json`, seeded into SQLite `symptoms`, rendered dynamically in Vue's searchable multi-symptom checkbox selector, and validated strictly in both Laravel and Flask (`HTTP 422` for empty or unsupported symptoms).
- **Non-ML Health Risk Analysis:** Implemented transparently as a documented rule-based physiological threshold and trend engine (`"is_ml_prediction": false`), never disguised as an ML model.
- **Baseline Benchmark Archive:** The earlier leak-free 5-algorithm benchmark notebook (`ml-training/disease_prediction_training.ipynb`) on the public 41-disease Kaggle dataset is also preserved for academic comparison.

Full evaluation details and methodology: [`documentation/ML_MODEL_REPORT.md`](documentation/ML_MODEL_REPORT.md).

---

## 5. Project Directory Structure

```text
JotnoHealthcare/
├── frontend/               # Vue 3 + Tailwind CSS + Vue Router + Axios + Chart.js
├── backend/                # Laravel 12 REST API + SQLite migrations, seeders & PHPUnit tests
├── ml-service/             # Python Flask inference & clinical rules microservice
├── ml-training/            # Reproducible executed Jupyter Notebook (.ipynb)
├── signaling-server/       # Local Node.js WebSocket signaling server for WebRTC
├── datasets/               # Public Training.csv, Testing.csv & DATASET_SOURCE.md
├── models/                 # Trained .pkl model, symptom_features, label_encoder & metadata
├── documentation/          # SRS, Architecture & DB Schema, API Docs, ML Report, User Guide, plots
├── tests/                  # Flask pytest suite & Live Full-Stack E2E integration test
├── start_local.ps1         # Convenience script to launch all 4 local services on Windows
├── .env.example            # Root environment configuration template
└── README.md               # This file
```

---

## 6. Installation & Local Setup Guide

### Prerequisites
- PHP 8.2+ (with `pdo_sqlite`, `fileinfo`, `mbstring`, `openssl`, `curl`) & Composer
- Node.js 18+ & npm
- Python 3.10+ & pip

### Step 1: Python ML Service Setup
```powershell
cd ml-service
python -m venv venv
.\venv\Scripts\pip.exe install -r requirements.txt
```

### Step 2: Laravel Backend & SQLite Setup
```powershell
cd ..\backend
composer install
copy .env.example .env   # (Already configured if running directly from package)
php artisan key:generate
php artisan migrate:fresh --seed
```

### Step 3: Vue 3 Frontend Setup
```powershell
cd ..\frontend
npm install
```

### Step 4: Local WebRTC Signaling Server Setup
```powershell
cd ..\signaling-server
npm install
```

---

## 7. Running All Services Locally

### Option A: One-Command Windows Launch
```powershell
.\start_local.ps1
```

### Option B: Run Each Service Individually (4 Terminals)

1. **Flask ML Service (Port 5001):**
   ```powershell
   cd ml-service
   .\venv\Scripts\python.exe app.py
   ```
2. **Laravel API Backend (Port 8000):**
   ```powershell
   cd backend
   php artisan serve --host=127.0.0.1 --port=8000
   ```
3. **Local WebRTC Signaling Server (Port 8081):**
   ```powershell
   cd signaling-server
   node server.js
   ```
4. **Vue 3 Frontend (Port 5173):**
   ```powershell
   cd frontend
   npm run dev
   ```

Open **http://localhost:5173** in your browser.

### Retraining the ML Model Notebook
```powershell
cd ml-training
..\ml-service\venv\Scripts\jupyter.exe notebook disease_prediction_training.ipynb
```

---

## 8. Demo Login Credentials (All 5 Roles)

| Role | Email | Password |
|---|---|---|
| **Patient** | `patient@jotnohealthcare.local` | `Patient@1234` |
| **Caregiver** | `caregiver@jotnohealthcare.local` | `Caregiver@1234` |
| **Duty Doctor** | `duty.doctor@jotnohealthcare.local` | `Doctor@1234` |
| **Specialist Doctor** | `specialist.cardio@jotnohealthcare.local` | `Specialist@1234` |
| **Administrator** | `admin@jotnohealthcare.local` | `Admin@1234` |

*(The `/login` page also provides one-click buttons to autofill each demo role.)*

---

## 9. Testing Instructions

```powershell
# 1. Flask ML Service & Clinical Rules Tests (11 tests)
.\ml-service\venv\Scripts\pytest.exe tests\test_ml_service.py -v

# 2. Laravel API, SQLite & RBAC Feature Tests (7 tests, 41 assertions)
cd backend && php artisan test && cd ..

# 3. Live Full-Stack Integration Test (with Flask :5001, Laravel :8000 & Signaling :8081 running)
.\ml-service\venv\Scripts\python.exe tests\test_e2e_integration.py

# 4. Frontend Production Build Check
cd frontend && npm run build
```

---

## 10. Known Limitations & Engineering Disclosures

1. **WebRTC NAT Traversal:** The local signaling server connects peers directly over localhost/LAN using host ICE candidates without paid video APIs. Cross-network internet deployments require self-hosted STUN/TURN infrastructure (e.g., `coturn`).
2. **Dataset Scope:** The trained ML model covers 132 binary symptoms across 41 benchmark disease categories from a public academic dataset (304 deduplicated unique symptom profiles). It is unsuitable for clinical diagnosis and must always operate under licensed physician oversight.
3. **Local Password Reset:** Because external SMTP/email APIs are intentionally prohibited, password reset generates a 15-minute time-limited 6-digit verification code stored in SQLite (`local_password_resets`) and displayed locally.
4. **PDF Report Preview:** Local PDF text extraction (`pypdf`) works on text-embedded PDFs only (not scanned image OCR) and is explicitly labeled as plain-text preview, never medical interpretation.

---

## 11. Additional Documentation

- [`documentation/SRS.md`](documentation/SRS.md) — Software Requirements Specification
- [`documentation/ARCHITECTURE_AND_DATABASE.md`](documentation/ARCHITECTURE_AND_DATABASE.md) — System Architecture & 22-Table SQLite Schema
- [`documentation/API_DOCUMENTATION.md`](documentation/API_DOCUMENTATION.md) — Complete Laravel & Flask REST API Reference
- [`documentation/ML_MODEL_REPORT.md`](documentation/ML_MODEL_REPORT.md) — ML Training, Anti-Leakage Audit & Evaluation Report
- [`documentation/USER_AND_TESTING_GUIDE.md`](documentation/USER_AND_TESTING_GUIDE.md) — Role Guides & Test Evidence
- [`datasets/DATASET_SOURCE.md`](datasets/DATASET_SOURCE.md) — Dataset Provenance & License Notes
