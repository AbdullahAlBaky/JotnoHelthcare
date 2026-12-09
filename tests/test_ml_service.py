"""
Unit and API tests for JotnoHealthcare Flask ML Service.
Tests model loading, feature mapping, feature ordering, valid/invalid predictions,
risk analysis, specialist recommendation, summary generation, and instruction explanation.
"""
import os
import sys
import pytest

ML_DIR = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "ml-service"))
if ML_DIR not in sys.path:
    sys.path.insert(0, ML_DIR)

from app import app, registry  # noqa: E402


@pytest.fixture
def client():
    app.config["TESTING"] = True
    with app.test_client() as c:
        yield c


def test_model_artifacts_loaded():
    assert registry.loaded is True
    assert registry.model is not None
    assert registry.binarizer is not None
    assert len(registry.feature_names) == 92
    assert len(registry.disease_classes) == 18


def test_health_endpoint(client):
    resp = client.get("/api/health")
    assert resp.status_code == 200
    data = resp.get_json()
    assert data["status"] == "ok"
    assert data["model_loaded"] is True
    assert data["supported_symptom_count"] == 92
    assert data["disease_class_count"] == 18


def test_symptoms_catalog_matches_feature_order(client):
    resp = client.get("/api/symptoms")
    assert resp.status_code == 200
    data = resp.get_json()
    assert data["count"] == 92
    catalog_names = [s["feature_name"] for s in data["symptoms"]]
    assert catalog_names == registry.feature_names


def test_predict_disease_valid_multi_symptom(client):
    payload = {
        "symptoms": ["burning_urination", "cloudy_urine", "frequent_urination", "pelvic_pain"]
    }
    resp = client.post("/api/predict-disease", json=payload)
    assert resp.status_code == 200
    data = resp.get_json()
    assert data["predicted_disease"] == "Urinary Tract Infection"
    assert data["specialist_recommendation"]["recommended_department"] == "Urology"
    assert 0.0 < data["confidence_score"] <= 1.0
    assert len(data["top_predictions"]) == 3
    assert data["symptom_count"] == 4
    assert "NOT A MEDICAL DIAGNOSIS" in data["disclaimer"]


def test_predict_disease_empty_symptoms_rejected(client):
    resp = client.post("/api/predict-disease", json={"symptoms": []})
    assert resp.status_code == 422


def test_predict_disease_unsupported_symptom_rejected(client):
    resp = client.post("/api/predict-disease", json={"symptoms": ["itching", "invented_fake_symptom_xyz"]})
    assert resp.status_code == 422
    data = resp.get_json()
    assert "invented_fake_symptom_xyz" in data["unsupported_symptoms"]


def test_predict_disease_emergency_flag(client):
    resp = client.post("/api/predict-disease", json={"symptoms": ["chest_pain", "shortness_of_breath", "high_fever", "cough_with_phlegm"]})
    assert resp.status_code == 200
    data = resp.get_json()
    assert data["emergency_flag"] is True
    assert "chest_pain" in data["red_flag_symptoms"]


def test_analyze_risk_rule_based(client):
    payload = {
        "observations": [
            {"observation_type": "temperature", "value": "37.2", "value_numeric": 37.2, "recorded_at": "2026-12-06T08:00:00Z"},
            {"observation_type": "temperature", "value": "39.3", "value_numeric": 39.3, "recorded_at": "2026-12-07T08:00:00Z"},
            {"observation_type": "oxygen_saturation", "value": "91", "value_numeric": 91, "recorded_at": "2026-12-07T08:00:00Z"},
        ],
        "recent_symptoms": ["shortness_of_breath"],
    }
    resp = client.post("/api/analyze-risk", json=payload)
    assert resp.status_code == 200
    data = resp.get_json()
    assert data["is_ml_prediction"] is False
    assert data["risk_level"] == "High"
    assert data["risk_score"] >= 55
    assert len(data["alerts"]) >= 2


def test_recommend_specialist(client):
    resp = client.post("/api/recommend-specialist", json={
        "predicted_disease": "Bronchial Asthma",
        "symptoms": ["cough", "shortness_of_breath", "wheezing"],
        "medical_history": {"existing_conditions": "Hypertension"},
    })
    assert resp.status_code == 200
    data = resp.get_json()
    assert data["recommended_department"] == "Pulmonology"
    assert "Cardiology" in data["secondary_departments"]
    assert data["requires_doctor_approval"] is True


def test_generate_summary(client):
    resp = client.post("/api/generate-summary", json={
        "profile": {"name": "Amina Rahman", "age": 34, "gender": "Female"},
        "medical_history": {"existing_conditions": "Mild asthma"},
        "allergies": [{"allergen": "Penicillin"}],
        "observations": [{"observation_type": "temperature", "value": "38.2", "unit": "°C", "is_clinically_verified": False}],
        "predictions": [],
        "admissions": [],
        "reports": [],
        "doctor_notes": [],
    })
    assert resp.status_code == 200
    data = resp.get_json()
    assert "Amina Rahman" in data["summary"]["patient_overview"]
    assert "Penicillin" in data["summary"]["medical_history"]["allergies"]


def test_explain_instructions(client):
    resp = client.post("/api/explain-instructions", json={
        "title": "Fever & Hydration Care",
        "instructions": "Monitor temperature BID. Maintain oral fluids and hydration. Watch for dyspnea or pyrexia.",
        "follow_up_date": "2026-12-15",
    })
    assert resp.status_code == 200
    data = resp.get_json()
    assert len(data["key_action_steps"]) == 3
    terms = [g["term"] for g in data["plain_language_glossary"]]
    assert "dyspnea" in terms
    assert "pyrexia" in terms
    assert "Never start, change, or stop" in data["safety_reminder"]
