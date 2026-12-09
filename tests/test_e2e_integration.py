"""
Live Full-Stack End-to-End Integration Test for JotnoHealthcare.
Exercises the REAL running Flask ML service (5001), Laravel + SQLite API (8000),
and Local WebRTC Signaling Server (8081) across the complete clinical journey:
Patient Registration -> Login -> Virtual Admission -> Symptom Selection ->
Laravel Validation -> Flask Prediction -> SQLite Storage -> Patient Result ->
Duty Doctor Review -> Specialist Assignment -> Consultation -> Doctor Notes ->
Care Plan + Explanation -> Follow-up Reminder -> Caregiver Consent -> Admin Verification.
"""
import io
import os
import time
import requests

API = os.environ.get("E2E_API_URL", "http://127.0.0.1:8000/api")
ML = os.environ.get("E2E_ML_URL", "http://127.0.0.1:5005/api")
SIG = os.environ.get("E2E_SIG_URL", "http://127.0.0.1:8081")


def auth_headers(token: str) -> dict:
    return {"Authorization": f"Bearer {token}", "Accept": "application/json"}


def run_e2e():
    print("=== 1. Service Health Checks ===")
    r_ml = requests.get(f"{ML}/health", timeout=10)
    assert r_ml.status_code == 200 and r_ml.json()["model_loaded"] is True, r_ml.text
    print("  [OK] Flask ML Service:", r_ml.json()["model_name"], "features:", r_ml.json()["supported_symptom_count"])

    r_api = requests.get(f"{API}/health", timeout=10)
    assert r_api.status_code == 200 and r_api.json()["database"] == "sqlite", r_api.text
    print("  [OK] Laravel API Service (SQLite)")

    r_sig = requests.get(f"{SIG}/health", timeout=10)
    assert r_sig.status_code == 200 and r_sig.json()["status"] == "ok", r_sig.text
    print("  [OK] Local WebRTC Signaling Server")

    print("\n=== 2. Patient Registration & Login ===")
    unique_email = f"e2e.patient.{int(time.time())}@jotnohealthcare.local"
    r_reg = requests.post(f"{API}/auth/register", json={
        "name": "Nadia Rahman",
        "email": unique_email,
        "password": "PatientPass@123",
        "password_confirmation": "PatientPass@123",
        "role": "patient",
        "age": 31,
        "gender": "Female",
        "phone": "+880-1711-009988",
    }, timeout=10)
    assert r_reg.status_code == 201, r_reg.text
    patient_id = r_reg.json()["user"]["id"]

    r_login = requests.post(f"{API}/auth/login", json={
        "email": unique_email,
        "password": "PatientPass@123",
    }, timeout=10)
    assert r_login.status_code == 200, r_login.text
    p_token = r_login.json()["token"]
    print(f"  [OK] Registered & logged in Patient #{patient_id} ({unique_email})")

    print("\n=== 3. Patient Virtual Admission ===")
    r_adm = requests.post(f"{API}/admissions", headers=auth_headers(p_token), json={
        "chief_complaint": "High fever, chills, sweating, headache, and vomiting for 2 days",
        "complaint_duration": "2 days",
        "priority": "priority",
        "medical_history_summary": "No chronic conditions",
    }, timeout=10)
    assert r_adm.status_code == 201, r_adm.text
    adm_id = r_adm.json()["admission"]["id"]
    print(f"  [OK] Virtual Admission #{adm_id} submitted")

    print("\n=== 4. Symptom Selection -> Laravel Validation -> Live Flask ML -> SQLite ===")
    r_syms = requests.get(f"{API}/symptoms", headers=auth_headers(p_token), timeout=10)
    assert r_syms.status_code == 200 and r_syms.json()["count"] == 92
    print(f"  [OK] Fetched {r_syms.json()['count']} exact trained model symptom features")

    # Unsupported symptom must be rejected (422)
    r_bad = requests.post(f"{API}/predictions/analyze", headers=auth_headers(p_token), json={
        "symptoms": ["chills", "nonexistent_made_up_symptom"],
    }, timeout=10)
    assert r_bad.status_code == 422, r_bad.text
    print("  [OK] Unsupported symptom rejected with HTTP 422")

    # Real multi-symptom prediction
    r_pred = requests.post(f"{API}/predictions/analyze", headers=auth_headers(p_token), json={
        "symptoms": ["chills", "vomiting", "high_fever", "sweating", "headache", "nausea", "muscle_pain"],
        "additional_description": "Fever spikes every evening with shivering.",
    }, timeout=15)
    assert r_pred.status_code == 201, r_pred.text
    pred = r_pred.json()["prediction"]
    pred_id = pred["id"]
    print(f"  [OK] Prediction #{pred_id} stored in SQLite: '{pred['predicted_disease']}' (score={pred['confidence_score']}, dept={pred['recommended_department']})")

    # Verify stored prediction is visible on patient dashboard
    r_pdash = requests.get(f"{API}/patient/dashboard", headers=auth_headers(p_token), timeout=10)
    assert r_pdash.status_code == 200
    assert any(p["id"] == pred_id for p in r_pdash.json()["recent_predictions"])
    print("  [OK] Prediction displayed on Patient Dashboard")

    print("\n=== 5. Health Observation, Risk Analysis & Medical Report Upload ===")
    r_obs = requests.post(f"{API}/observations", headers=auth_headers(p_token), json={
        "observation_type": "temperature",
        "value": "39.1",
        "unit": "°C",
        "notes": "Evening spike",
    }, timeout=10)
    assert r_obs.status_code == 201 and r_obs.json()["observation"]["alert_level"] == "high"

    r_risk = requests.get(f"{API}/patients/{patient_id}/risk-analysis", headers=auth_headers(p_token), timeout=10)
    assert r_risk.status_code == 200 and r_risk.json()["is_ml_prediction"] is False
    print(f"  [OK] Rule-based risk analysis: {r_risk.json()['risk_level']} ({r_risk.json()['risk_score']}/100)")

    # Upload a genuine valid PNG image report (verified by PHP fileinfo MIME check)
    from PIL import Image
    buf = io.BytesIO()
    Image.new("RGB", (64, 64), color=(29, 78, 216)).save(buf, format="PNG")
    buf.seek(0)
    r_rep = requests.post(
        f"{API}/reports",
        headers={"Authorization": f"Bearer {p_token}", "Accept": "application/json"},
        data={"title": "Lab Temp Chart", "report_type": "lab_report"},
        files={"file": ("temp_chart.png", buf, "image/png")},
        timeout=10,
    )
    assert r_rep.status_code == 201, r_rep.text
    print(f"  [OK] Medical report #{r_rep.json()['report']['id']} uploaded securely")

    print("\n=== 6. Duty Doctor Review -> Specialist Assignment -> Care Plan -> Reminder ===")
    r_doc_login = requests.post(f"{API}/auth/login", json={
        "email": "duty.doctor@jotnohealthcare.local",
        "password": "Doctor@1234",
    }, timeout=10)
    assert r_doc_login.status_code == 200
    d_token = r_doc_login.json()["token"]

    r_rev_adm = requests.patch(f"{API}/admissions/{adm_id}/review", headers=auth_headers(d_token), json={
        "status": "admitted",
        "review_notes": "Accepted for virtual fever monitoring.",
    }, timeout=10)
    assert r_rev_adm.status_code == 200

    r_rev_pred = requests.patch(f"{API}/predictions/{pred_id}/review", headers=auth_headers(d_token), json={
        "review_status": "reviewed",
        "doctor_assessment_notes": "Preliminary assessment reviewed; ordering blood smear & specialist consult.",
    }, timeout=10)
    assert r_rev_pred.status_code == 200

    # Fetch verified specialist ID
    r_ddash = requests.get(f"{API}/doctor/dashboard", headers=auth_headers(d_token), timeout=10)
    spec_id = r_ddash.json()["specialists"][0]["id"]

    r_assign = requests.post(f"{API}/specialist-assignments", headers=auth_headers(d_token), json={
        "patient_id": patient_id,
        "specialist_doctor_id": spec_id,
        "disease_prediction_id": pred_id,
        "reason": "Specialist evaluation for persistent febrile symptoms.",
        "priority": "priority",
    }, timeout=10)
    assert r_assign.status_code == 201, r_assign.text

    r_plan = requests.post(f"{API}/care-plans", headers=auth_headers(d_token), json={
        "patient_id": patient_id,
        "title": "Fever & Hydration Home Care",
        "instructions": "Monitor temperature BID.\nMaintain oral fluids and hydration.\nReport any dyspnea immediately.",
        "follow_up_date": "2026-12-15",
    }, timeout=15)
    assert r_plan.status_code == 201 and r_plan.json()["care_plan"]["simplified_explanation"] is not None

    r_rem = requests.post(f"{API}/reminders", headers=auth_headers(d_token), json={
        "patient_id": patient_id,
        "title": "Morning Temperature Log",
        "reminder_type": "vital_monitoring",
        "due_at": "2026-12-10T09:00:00Z",
    }, timeout=10)
    assert r_rem.status_code == 201
    print("  [OK] Duty doctor reviewed admission & AI prediction, assigned specialist, published care plan with plain-language explanation, and set reminder")

    print("\n=== 7. Specialist Consultation & Clinical Notes ===")
    r_spec_login = requests.post(f"{API}/auth/login", json={
        "email": "specialist.cardio@jotnohealthcare.local",
        "password": "Specialist@1234",
    }, timeout=10)
    assert r_spec_login.status_code == 200
    s_token = r_spec_login.json()["token"]

    r_con = requests.post(f"{API}/consultations", headers=auth_headers(s_token), json={
        "patient_id": patient_id,
        "scheduled_at": "2026-12-09T14:00:00Z",
    }, timeout=10)
    assert r_con.status_code == 201
    con_id = r_con.json()["consultation"]["id"]

    r_con_done = requests.patch(f"{API}/consultations/{con_id}", headers=auth_headers(s_token), json={
        "status": "completed",
        "specialist_notes": "Video consultation completed; patient stable for home follow-up.",
        "follow_up_recommendations": "Repeat lab panel in 48 hours and log vitals twice daily.",
    }, timeout=10)
    assert r_con_done.status_code == 200
    print(f"  [OK] Specialist video consultation #{con_id} scheduled & completed with clinical notes")

    print("\n=== 8. Caregiver Consent Enforcement & Admin Analytics ===")
    r_cg_login = requests.post(f"{API}/auth/login", json={
        "email": "caregiver@jotnohealthcare.local",
        "password": "Caregiver@1234",
    }, timeout=10)
    cg_token = r_cg_login.json()["token"]
    # Before consent -> MUST be 403
    assert requests.get(f"{API}/caregiver/patients/{patient_id}", headers=auth_headers(cg_token), timeout=10).status_code == 403
    # Patient explicitly grants consent
    r_grant = requests.post(f"{API}/patient/caregivers/authorize", headers=auth_headers(p_token), json={
        "caregiver_email": "caregiver@jotnohealthcare.local",
        "relationship": "Family Member",
    }, timeout=10)
    assert r_grant.status_code == 201
    # After consent -> MUST be 200
    assert requests.get(f"{API}/caregiver/patients/{patient_id}", headers=auth_headers(cg_token), timeout=10).status_code == 200
    print("  [OK] Caregiver consent isolation verified (403 before consent -> 200 after consent)")

    r_adm_login = requests.post(f"{API}/auth/login", json={
        "email": "admin@jotnohealthcare.local",
        "password": "Admin@1234",
    }, timeout=10)
    a_token = r_adm_login.json()["token"]
    r_adash = requests.get(f"{API}/admin/dashboard", headers=auth_headers(a_token), timeout=10)
    assert r_adash.status_code == 200 and r_adash.json()["ml_service_health"]["status"] == "ok"
    print("  [OK] Admin analytics & live ML health check passed")

    print("\nALL END-TO-END INTEGRATION CHECKS PASSED SUCCESSFULLY!")


if __name__ == "__main__":
    run_e2e()
