"""
JotnoHealthcare Local Python Flask ML & Clinical Decision-Support Microservice.
Loads trained scikit-learn artifacts from ../models/ once at startup.
Zero external API dependencies.
"""
import json
import os
import warnings
from datetime import datetime, timezone
from typing import Any, Dict, List

import joblib
import numpy as np
from flask import Flask, jsonify, request
from flask_cors import CORS
from sklearn.exceptions import InconsistentVersionWarning

warnings.filterwarnings("ignore", category=InconsistentVersionWarning)

from clinical_rules import (
    EMERGENCY_DISEASES,
    EMERGENCY_SYMPTOMS,
    MEDICAL_DISCLAIMER,
    analyze_health_risk,
    explain_medical_instructions,
    generate_patient_summary,
    recommend_specialist,
)

BASE_DIR = os.path.dirname(os.path.abspath(__file__))
MODELS_DIR = os.environ.get(
    "JOTNO_MODELS_DIR",
    os.path.abspath(os.path.join(BASE_DIR, "..", "models")),
)

app = Flask(__name__)
CORS(app)


class ModelRegistry:
    def __init__(self, models_dir: str):
        self.models_dir = models_dir
        self.model = None
        self.binarizer = None
        self.dept_map: Dict[str, str] = {}
        self.feature_names: List[str] = []
        self.feature_to_idx: Dict[str, int] = {}
        self.feature_catalog: List[Dict[str, Any]] = []
        self.disease_classes: List[str] = []
        self.metadata: Dict[str, Any] = {}
        self.loaded = False
        self.load_error = None
        self.load()

    def load(self):
        try:
            model_path = os.path.join(self.models_dir, "general_disease_model.pkl")
            binarizer_path = os.path.join(self.models_dir, "symptom_binarizer.pkl")
            dept_map_path = os.path.join(self.models_dir, "disease_department_map.pkl")
            catalog_path = os.path.join(self.models_dir, "symptom_features.json")
            metadata_path = os.path.join(self.models_dir, "model_metadata.json")

            self.model = joblib.load(model_path)
            self.binarizer = joblib.load(binarizer_path)
            self.feature_names = [str(c) for c in self.binarizer.classes_]
            self.feature_to_idx = {name: i for i, name in enumerate(self.feature_names)}
            self.disease_classes = [str(c) for c in self.model.classes_]

            if os.path.exists(dept_map_path):
                loaded_map = joblib.load(dept_map_path)
                if isinstance(loaded_map, dict):
                    self.dept_map = {str(k): str(v) for k, v in loaded_map.items()}

            if os.path.exists(catalog_path):
                with open(catalog_path, "r", encoding="utf-8") as f:
                    cat_data = json.load(f)
                    self.feature_catalog = cat_data.get("symptoms", [])
            else:
                self.feature_catalog = [
                    {
                        "index": i,
                        "feature_name": fn,
                        "raw_column": fn,
                        "label": fn.replace("_", " ").title(),
                        "category": "General & Systemic",
                    }
                    for i, fn in enumerate(self.feature_names)
                ]

            if os.path.exists(metadata_path):
                with open(metadata_path, "r", encoding="utf-8") as f:
                    self.metadata = json.load(f)

            self.loaded = True
            self.load_error = None
        except Exception as exc:
            self.loaded = False
            self.load_error = str(exc)


registry = ModelRegistry(MODELS_DIR)


@app.route("/api/health", methods=["GET"])
def health():
    status_code = 200 if registry.loaded else 503
    return jsonify({
        "status": "ok" if registry.loaded else "error",
        "service": "JotnoHealthcare Local Flask ML Service",
        "model_loaded": registry.loaded,
        "load_error": registry.load_error,
        "model_name": registry.metadata.get("model_name", "RandomForestClassifier (general_disease_model.pkl)"),
        "model_version": registry.metadata.get("model_version", "2.0.0"),
        "supported_symptom_count": len(registry.feature_names),
        "disease_class_count": len(registry.disease_classes),
        "timestamp_utc": datetime.now(timezone.utc).isoformat(),
        "disclaimer": MEDICAL_DISCLAIMER,
    }), status_code


@app.route("/api/symptoms", methods=["GET"])
def list_symptoms():
    if not registry.loaded:
        return jsonify({"error": "Model artifacts are not loaded."}), 503
    return jsonify({
        "count": len(registry.feature_catalog),
        "feature_order": registry.feature_names,
        "symptoms": registry.feature_catalog,
        "model_name": registry.metadata.get("model_name"),
        "model_version": registry.metadata.get("model_version"),
    })


@app.route("/api/predict-disease", methods=["POST"])
def predict_disease():
    if not registry.loaded:
        return jsonify({"error": "Disease prediction model is not loaded."}), 503

    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"error": "Invalid JSON request body."}), 400

    raw_symptoms = payload.get("symptoms")
    if not isinstance(raw_symptoms, list) or len(raw_symptoms) == 0:
        return jsonify({
            "error": "At least one supported symptom must be provided in 'symptoms'.",
        }), 422

    # Validate strictly against trained model feature names
    cleaned_symptoms: List[str] = []
    unsupported: List[Any] = []
    seen = set()

    for item in raw_symptoms:
        if not isinstance(item, str) or not item.strip():
            unsupported.append(item)
            continue
        norm = item.strip().lower()
        if norm not in registry.feature_to_idx:
            unsupported.append(item)
        elif norm not in seen:
            seen.add(norm)
            cleaned_symptoms.append(norm)

    if unsupported:
        return jsonify({
            "error": "One or more submitted symptoms are not supported by the trained model.",
            "unsupported_symptoms": unsupported,
        }), 422

    if not cleaned_symptoms:
        return jsonify({"error": "No valid symptoms provided."}), 422

    # Transform validated symptoms via the trained MultiLabelBinarizer in exact feature order
    X_input = registry.binarizer.transform([cleaned_symptoms])
    probs = registry.model.predict_proba(X_input)[0]
    top_indices = np.argsort(probs)[::-1][:3]

    label_lookup = {s["feature_name"]: s["label"] for s in registry.feature_catalog}
    top_predictions = []
    for idx in top_indices:
        disease_name = str(registry.model.classes_[int(idx)])
        score = round(float(probs[int(idx)]), 4)
        spec_rec = recommend_specialist(
            disease_name,
            cleaned_symptoms,
            dept_map_override=registry.dept_map,
        )
        top_predictions.append({
            "disease": disease_name,
            "confidence_score": score,
            "confidence_percent": round(score * 100.0, 1),
            "recommended_department": spec_rec["recommended_department"],
            "urgency_level": spec_rec["urgency_level"],
            "matched_typical_symptoms": cleaned_symptoms,
        })

    primary = top_predictions[0]
    red_flag_symptoms = sorted(set(cleaned_symptoms).intersection(EMERGENCY_SYMPTOMS))
    emergency_flag = bool(red_flag_symptoms) or (primary["disease"] in EMERGENCY_DISEASES and primary["confidence_score"] >= 0.35)

    low_symptom_warning = None
    if len(cleaned_symptoms) < 2:
        low_symptom_warning = (
            "Only 1 symptom was selected. Preliminary model alignment is more reliable when multiple relevant symptoms are provided; "
            "please select all applicable symptoms and consult your duty doctor."
        )

    emergency_guidance = None
    if emergency_flag:
        emergency_guidance = (
            "Urgent attention notice: One or more reported symptoms or preliminary categories may be associated with an urgent condition. "
            "If you are experiencing severe or worsening symptoms, contact emergency medical services immediately."
        )

    specialist_suggestion = recommend_specialist(
        primary["disease"],
        cleaned_symptoms,
        payload.get("medical_history"),
        dept_map_override=registry.dept_map,
    )

    return jsonify({
        "predicted_disease": primary["disease"],
        "confidence_score": primary["confidence_score"],
        "confidence_percent": primary["confidence_percent"],
        "confidence_interpretation": (
            f"Relative model alignment score across the {len(registry.disease_classes)} supported disease categories — "
            "NOT a clinical probability or confirmed medical diagnosis."
        ),
        "top_predictions": top_predictions,
        "selected_symptoms": [
            {"feature_name": s, "label": label_lookup.get(s, s.replace("_", " ").title())}
            for s in cleaned_symptoms
        ],
        "symptom_count": len(cleaned_symptoms),
        "low_symptom_warning": low_symptom_warning,
        "emergency_flag": emergency_flag,
        "red_flag_symptoms": red_flag_symptoms,
        "emergency_guidance": emergency_guidance,
        "specialist_recommendation": specialist_suggestion,
        "model_info": {
            "model_name": registry.metadata.get("model_name", "RandomForestClassifier (general_disease_model.pkl)"),
            "model_version": registry.metadata.get("model_version", "2.0.0"),
            "feature_count": len(registry.feature_names),
            "disease_class_count": len(registry.disease_classes),
        },
        "predicted_at_utc": datetime.now(timezone.utc).isoformat(),
        "disclaimer": MEDICAL_DISCLAIMER,
    })


@app.route("/api/analyze-risk", methods=["POST"])
def analyze_risk():
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"error": "Invalid JSON request body."}), 400

    result = analyze_health_risk(
        observations=payload.get("observations") or [],
        recent_symptoms=payload.get("recent_symptoms") or [],
        recent_predictions=payload.get("recent_predictions") or [],
        medical_history=payload.get("medical_history"),
    )
    return jsonify(result)


@app.route("/api/recommend-specialist", methods=["POST"])
def recommend_specialist_endpoint():
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"error": "Invalid JSON request body."}), 400

    result = recommend_specialist(
        predicted_disease=payload.get("predicted_disease"),
        symptoms=payload.get("symptoms") or [],
        medical_history=payload.get("medical_history"),
        dept_map_override=registry.dept_map,
    )
    return jsonify(result)


@app.route("/api/generate-summary", methods=["POST"])
def generate_summary_endpoint():
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"error": "Invalid JSON request body."}), 400

    result = generate_patient_summary(payload)
    return jsonify(result)


@app.route("/api/explain-instructions", methods=["POST"])
def explain_instructions_endpoint():
    payload = request.get_json(silent=True)
    if not isinstance(payload, dict):
        return jsonify({"error": "Invalid JSON request body."}), 400

    instructions = payload.get("instructions")
    if not isinstance(instructions, str) or not instructions.strip():
        return jsonify({"error": "Field 'instructions' is required and must be non-empty text."}), 422

    result = explain_medical_instructions(
        instructions=instructions,
        title=payload.get("title"),
        follow_up_date=payload.get("follow_up_date"),
    )
    return jsonify(result)


@app.route("/api/extract-report-text", methods=["POST"])
def extract_report_text():
    """Optional local PDF text extraction (NOT medical interpretation)."""
    if "file" not in request.files:
        return jsonify({"error": "No file uploaded."}), 400
    f = request.files["file"]
    filename = (f.filename or "").lower()
    if not filename.endswith(".pdf"):
        return jsonify({
            "extracted_text": None,
            "notice": "Automated text preview is supported locally for text-based PDFs only. Image reports are stored for direct physician viewing.",
        }), 200
    try:
        from pypdf import PdfReader
        reader = PdfReader(f.stream)
        chunks = []
        for page in reader.pages[:5]:
            txt = page.extract_text() or ""
            if txt.strip():
                chunks.append(txt.strip())
        extracted = "\n\n".join(chunks)[:4000]
        return jsonify({
            "extracted_text": extracted or None,
            "page_count": len(reader.pages),
            "notice": "Automated local PDF text extraction only — NOT clinical interpretation.",
        })
    except Exception as exc:
        return jsonify({
            "extracted_text": None,
            "notice": f"Could not extract text from PDF: {exc}",
        }), 200


if __name__ == "__main__":
    port = int(os.environ.get("FLASK_PORT", "5005"))
    app.run(host="127.0.0.1", port=port, debug=False)
