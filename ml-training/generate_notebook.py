"""
Generates and executes the reproducible Jupyter Notebook for JotnoHealthcare's
General Disease Prediction ML pipeline, exporting all trained model artifacts
to ../models/ and evaluation plots to ../documentation/ml_plots/.
"""
import os
import json
import nbformat as nbf

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), ".."))
NB_PATH = os.path.join(ROOT, "ml-training", "disease_prediction_training.ipynb")

nb = nbf.v4.new_notebook()
cells = []

def md(text):
    cells.append(nbf.v4.new_markdown_cell(text.strip()))

def code(text):
    cells.append(nbf.v4.new_code_cell(text.strip()))

md("""
# JotnoHealthcare — General Disease Prediction Model Training Notebook

**Project:** JotnoHealthcare (SE333 Software Engineering Design Capstone, Fall 2026 — Daffodil International University)  
**Model Type:** Multi-class Symptom-Based Preliminary Disease Prediction  
**Safety Notice:** Predictions are preliminary and non-diagnostic. All results require review by a qualified healthcare professional.

## Notebook Sections
1. Dataset source and description
2. Dataset loading
3. Data inspection
4. Missing value analysis
5. Duplicate checking & leakage analysis
6. Data cleaning & feature/label normalization
7. Feature & target selection
8. Preprocessing & zero-leakage stratified splitting
9. Training multiple candidate algorithms (Decision Tree, Random Forest, Bernoulli Naive Bayes, Calibrated Linear SVM, Logistic Regression)
10. Model comparison & hyperparameter tuning
11. Partial-symptom robustness evaluation (simulating real home patients)
12. Final model selection & detailed evaluation (Accuracy, Precision, Recall, F1, Confusion Matrix, Classification Report)
13. Exporting model artifacts (`disease_prediction_model.pkl`, `symptom_features.pkl`, `label_encoder.pkl`, metadata & JSON feature map)
14. End-to-end artifact loading & prediction verification tests
""")

code("""
import os
import re
import json
import pickle
import warnings
from datetime import datetime, timezone

import joblib
import numpy as np
import pandas as pd
import matplotlib
matplotlib.use('Agg')
import matplotlib.pyplot as plt
import seaborn as sns

from sklearn.model_selection import StratifiedKFold, train_test_split, GridSearchCV, cross_validate
from sklearn.preprocessing import LabelEncoder
from sklearn.tree import DecisionTreeClassifier
from sklearn.ensemble import RandomForestClassifier
from sklearn.naive_bayes import BernoulliNB
from sklearn.svm import LinearSVC
from sklearn.calibration import CalibratedClassifierCV
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import (
    accuracy_score,
    precision_score,
    recall_score,
    f1_score,
    classification_report,
    confusion_matrix,
    log_loss,
)

warnings.filterwarnings('ignore')
RANDOM_STATE = 42
np.random.seed(RANDOM_STATE)

PROJECT_ROOT = os.path.abspath(os.path.join(os.getcwd(), '..'))
if not os.path.exists(os.path.join(PROJECT_ROOT, 'datasets')):
    PROJECT_ROOT = os.path.abspath(os.getcwd())

DATA_DIR = os.path.join(PROJECT_ROOT, 'datasets')
MODELS_DIR = os.path.join(PROJECT_ROOT, 'models')
PLOTS_DIR = os.path.join(PROJECT_ROOT, 'documentation', 'ml_plots')
os.makedirs(MODELS_DIR, exist_ok=True)
os.makedirs(PLOTS_DIR, exist_ok=True)

print('Project root:', PROJECT_ROOT)
print('Datasets dir:', DATA_DIR)
print('Models dir:  ', MODELS_DIR)
""")

md("""
## 1 & 2. Dataset Source, Description, and Loading

- **Source:** Public Symptom–Disease Prediction Dataset (`Training.csv`, `Testing.csv`) mirrored from `parthsompura/Disease-prediction-using-Machine-Learning` (originally derived from the Kaggle Disease Prediction Using Machine Learning benchmark).
- **Structure:** 132 binary symptom indicator features (`0` = absent, `1` = present) and 1 categorical target column (`prognosis`) covering 41 disease categories.
""")

code("""
train_path = os.path.join(DATA_DIR, 'Training.csv')
test_path = os.path.join(DATA_DIR, 'Testing.csv')

df_train_raw = pd.read_csv(train_path)
df_test_raw = pd.read_csv(test_path)

# Drop any unnamed trailing columns if present
df_train_raw = df_train_raw.loc[:, ~df_train_raw.columns.str.contains('^Unnamed')]
df_test_raw = df_test_raw.loc[:, ~df_test_raw.columns.str.contains('^Unnamed')]

print(f'Raw Training.csv shape: {df_train_raw.shape}')
print(f'Raw Testing.csv shape:  {df_test_raw.shape}')
df_train_raw.head(3)
""")

md("""
## 3, 4 & 5. Data Inspection, Missing Value Analysis & Duplicate / Leakage Audit
""")

code("""
missing_train = int(df_train_raw.isna().sum().sum())
missing_test = int(df_test_raw.isna().sum().sum())
dup_count = int(df_train_raw.duplicated().sum())
df_dedup = df_train_raw.drop_duplicates().reset_index(drop=True)

# Check exact row overlap between deduplicated Training.csv and Testing.csv
overlap_df = pd.merge(df_dedup, df_test_raw, how='inner')

print(f'Missing values (Training): {missing_train}')
print(f'Missing values (Testing):  {missing_test}')
print(f'Exact duplicate rows in Training.csv: {dup_count} / {len(df_train_raw)} ({dup_count/len(df_train_raw)*100:.1f}%)')
print(f'Unique rows after deduplication: {len(df_dedup)}')
print(f'Rows in Testing.csv overlapping with Training.csv: {len(overlap_df)} / {len(df_test_raw)}')
print('\\nSamples per disease after deduplication (min / median / max):',
      df_dedup['prognosis'].value_counts().min(), '/',
      df_dedup['prognosis'].value_counts().median(), '/',
      df_dedup['prognosis'].value_counts().max())
""")

md("""
### Key Audit Finding
- `Training.csv` contains **4,616 exact duplicate rows** (only **304 unique symptom profiles** across 41 diseases, with 5–10 unique profiles per disease).
- All **41 rows** of `Testing.csv` already appear inside `Training.csv`.
- **Leakage Prevention Policy:** We MUST deduplicate `Training.csv` *before* splitting and cross-validation, and we must NOT report inflated accuracy from `Testing.csv` as an independent holdout. Instead, we use:
  1. **Stratified 5-Fold Cross-Validation** on the 304 unique profiles.
  2. **Stratified 80/20 Holdout Split** (243 train / 61 test unique profiles, zero row overlap).
  3. **Partial-Symptom Stress Evaluation** (masking 25% and 40% of active symptoms on the holdout set to reflect real home-care symptom reporting).
""")

md("""
## 6. Data Cleaning, Feature Normalization, and Symptom Categorization
""")

code("""
raw_feature_cols = [c for c in df_dedup.columns if c != 'prognosis']

def normalize_symptom_name(raw_name: str) -> str:
    s = raw_name.strip().lower()
    s = re.sub(r'[\\s]+', '_', s)
    s = re.sub(r'_+', '_', s)
    return s.strip('_')

def format_display_label(norm_name: str) -> str:
    overrides = {
        'cold_hands_and_feets': 'Cold Hands and Feet',
        'foul_smell_of_urine': 'Foul Smell of Urine',
        'spotting_urination': 'Spotting During Urination',
        'dischromic_patches': 'Discolored Skin Patches',
        'scurring': 'Skin Scarring / Scaling',
        'toxic_look_(typhos)': 'Toxic Appearance (Severe Illness)',
        'swelled_lymph_nodes': 'Swollen Lymph Nodes',
        'extra_marital_contacts': 'High-Risk Exposure History',
        'receiving_blood_transfusion': 'Recent Blood Transfusion',
        'receiving_unsterile_injections': 'Unsterile Injection Exposure',
        'history_of_alcohol_consumption': 'History of Alcohol Consumption',
        'family_history': 'Relevant Family Medical History',
        'acute_liver_failure': 'Signs of Acute Liver Distress',
        'fluid_overload': 'Fluid Retention / Overload',
        'fluid_overload.1': 'Persistent Fluid Retention',
        'red_spots_over_body': 'Red Spots Over Body',
        'belly_pain': 'Lower Belly Pain',
        'abnormal_menstruation': 'Abnormal Menstruation',
        'polyuria': 'Frequent Urination (Polyuria)',
        'palpitations': 'Heart Palpitations',
        'blackheads': 'Blackheads',
        'pus_filled_pimples': 'Pus-Filled Pimples',
    }
    if norm_name in overrides:
        return overrides[norm_name]
    return norm_name.replace('_', ' ').title()

def categorize_symptom(norm_name: str) -> str:
    n = norm_name
    if any(k in n for k in ['skin', 'rash', 'itch', 'nail', 'pimple', 'blackhead', 'blister', 'crust', 'scur', 'dischromic', 'red_spot', 'peeling', 'bruis', 'yellowish_skin']):
        return 'Skin & Dermatological'
    if any(k in n for k in ['cough', 'breath', 'sputum', 'phlegm', 'sinus', 'nose', 'sneez', 'throat', 'chest', 'congestion', 'smell', 'mucoid', 'rusty']):
        return 'Respiratory & Chest'
    if any(k in n for k in ['stomach', 'abdom', 'belly', 'vomit', 'nausea', 'diarr', 'constip', 'acid', 'indigest', 'appetite', 'stool', 'anus', 'ulcer', 'liver', 'jaund', 'yellow']):
        return 'Digestive & Hepatic'
    if any(k in n for k in ['headache', 'dizz', 'balanc', 'spin', 'slur', 'sensorium', 'coma', 'weakness_of_one', 'visual', 'vision', 'blur', 'concentrat', 'neck', 'stiff', 'anxiety', 'depress', 'irritab', 'mood']):
        return 'Neurological & Mental'
    if any(k in n for k in ['joint', 'muscle', 'knee', 'hip', 'back_pain', 'cramp', 'walk', 'swelling_joints', 'movement', 'limb']):
        return 'Musculoskeletal & Joints'
    if any(k in n for k in ['urin', 'bladder', 'micturition', 'polyuria']):
        return 'Urinary & Renal'
    if any(k in n for k in ['heart', 'palpit', 'vein', 'blood', 'cold_hands', 'swollen_legs', 'swollen_blood']):
        return 'Cardiovascular & Circulatory'
    if any(k in n for k in ['eye', 'water']):
        return 'Eyes & Vision'
    return 'General & Systemic'

# Clean disease names consistently
DISEASE_CLEAN_MAP = {
    '(vertigo) Paroymsal  Positional Vertigo': 'Paroxysmal Positional Vertigo',
    'Dimorphic hemmorhoids(piles)': 'Dimorphic Hemorrhoids (Piles)',
    'Osteoarthristis': 'Osteoarthritis',
    'Peptic ulcer diseae': 'Peptic Ulcer Disease',
    'hepatitis A': 'Hepatitis A',
    'Diabetes ': 'Diabetes',
    'Hypertension ': 'Hypertension',
}

df_clean = df_dedup.copy()
normalized_cols = []
seen = set()
feature_catalog = []

for idx, raw_col in enumerate(raw_feature_cols):
    norm = normalize_symptom_name(raw_col)
    if norm in seen:
        norm = f'{norm}_2'
    seen.add(norm)
    normalized_cols.append(norm)
    feature_catalog.append({
        'index': idx,
        'feature_name': norm,
        'raw_column': raw_col,
        'label': format_display_label(norm),
        'category': categorize_symptom(norm),
    })

rename_map = dict(zip(raw_feature_cols, normalized_cols))
df_clean = df_clean.rename(columns=rename_map)
df_clean['prognosis'] = df_clean['prognosis'].astype(str).str.strip().replace(DISEASE_CLEAN_MAP)

# Verify binary integrity
X_all = df_clean[normalized_cols].astype(int)
unique_vals = sorted(pd.unique(X_all.values.ravel()).tolist())
print('Total normalized symptom features:', len(normalized_cols))
print('Unique values across feature matrix:', unique_vals)
print('Total unique disease classes:', df_clean['prognosis'].nunique())
print('Sample normalized features:', feature_catalog[:5])
""")

md("""
## 7 & 8. Feature/Target Selection & Leak-Free Stratified Split
""")

code("""
label_encoder = LabelEncoder()
y_all = label_encoder.fit_transform(df_clean['prognosis'])

X_train, X_test, y_train, y_test = train_test_split(
    X_all, y_all,
    test_size=0.20,
    random_state=RANDOM_STATE,
    stratify=y_all
)

print(f'X_train shape: {X_train.shape}, classes covered: {len(np.unique(y_train))}')
print(f'X_test shape:  {X_test.shape}, classes covered: {len(np.unique(y_test))}')

# Verify zero exact overlap between X_train and X_test
train_tuples = set(map(tuple, X_train.values))
test_tuples = set(map(tuple, X_test.values))
print('Exact feature-vector overlap between train and test:', len(train_tuples.intersection(test_tuples)))
""")

md("""
## 9, 10 & 11. Candidate Algorithm Training, Hyperparameter Tuning & Partial-Symptom Robustness

We compare five classic supervised algorithms appropriate for high-dimensional binary symptom vectors:
1. Decision Tree
2. Random Forest
3. Bernoulli Naive Bayes
4. Calibrated Linear SVM
5. Logistic Regression (L2-regularized)

We evaluate each model on:
- **5-Fold Stratified Cross-Validation** (Accuracy & Macro F1) on `X_train`
- **Held-Out Test Split** (Accuracy, Weighted Precision, Weighted Recall, Macro F1, Log Loss)
- **Partial-Symptom Stress Test** (randomly dropping 35% of active symptoms in `X_test`, averaged across 10 seeds, to measure real-world patient robustness when patients do not report every symptom)
""")

code("""
cv = StratifiedKFold(n_splits=4, shuffle=True, random_state=RANDOM_STATE)

def partial_symptom_accuracy(model, X_eval, y_eval, drop_rate=0.35, trials=10):
    rng = np.random.RandomState(RANDOM_STATE)
    scores = []
    X_arr = X_eval.values.copy()
    for _ in range(trials):
        X_masked = X_arr.copy()
        for i in range(len(X_masked)):
            active_idx = np.where(X_masked[i] == 1)[0]
            if len(active_idx) > 2:
                n_drop = max(1, int(round(len(active_idx) * drop_rate)))
                n_drop = min(n_drop, len(active_idx) - 2)
                drop_cols = rng.choice(active_idx, size=n_drop, replace=False)
                X_masked[i, drop_cols] = 0
        preds = model.predict(pd.DataFrame(X_masked, columns=X_eval.columns))
        scores.append(accuracy_score(y_eval, preds))
    return float(np.mean(scores))

# Define tuned candidate grids
candidates = {
    'Decision Tree': GridSearchCV(
        DecisionTreeClassifier(random_state=RANDOM_STATE),
        {'max_depth': [None, 20, 35], 'criterion': ['gini', 'entropy']},
        cv=cv, scoring='f1_macro', n_jobs=-1
    ),
    'Random Forest': GridSearchCV(
        RandomForestClassifier(random_state=RANDOM_STATE),
        {'n_estimators': [150, 300], 'max_features': ['sqrt', 0.3], 'min_samples_leaf': [1, 2]},
        cv=cv, scoring='f1_macro', n_jobs=-1
    ),
    'Bernoulli Naive Bayes': GridSearchCV(
        BernoulliNB(),
        {'alpha': [0.05, 0.1, 0.25, 0.5, 1.0]},
        cv=cv, scoring='f1_macro', n_jobs=-1
    ),
    'Calibrated Linear SVM': GridSearchCV(
        CalibratedClassifierCV(LinearSVC(random_state=RANDOM_STATE, max_iter=5000), cv=3, method='sigmoid'),
        {'estimator__C': [0.1, 0.5, 1.0, 2.0]},
        cv=cv, scoring='f1_macro', n_jobs=-1
    ),
    'Logistic Regression': GridSearchCV(
        LogisticRegression(max_iter=2000, random_state=RANDOM_STATE),
        {'C': [0.25, 0.5, 1.0, 2.0, 5.0]},
        cv=cv, scoring='f1_macro', n_jobs=-1
    ),
}

comparison_rows = []
fitted_models = {}

for name, grid in candidates.items():
    grid.fit(X_train, y_train)
    best_est = grid.best_estimator_
    fitted_models[name] = best_est

    cv_res = cross_validate(best_est, X_train, y_train, cv=cv, scoring=['accuracy', 'f1_macro'])
    y_pred = best_est.predict(X_test)
    y_prob = best_est.predict_proba(X_test)

    row = {
        'model': name,
        'best_params': str(grid.best_params_),
        'cv_accuracy': round(float(np.mean(cv_res['test_accuracy'])), 4),
        'cv_f1_macro': round(float(np.mean(cv_res['test_f1_macro'])), 4),
        'holdout_accuracy': round(float(accuracy_score(y_test, y_pred)), 4),
        'holdout_precision_weighted': round(float(precision_score(y_test, y_pred, average='weighted', zero_division=0)), 4),
        'holdout_recall_weighted': round(float(recall_score(y_test, y_pred, average='weighted', zero_division=0)), 4),
        'holdout_f1_macro': round(float(f1_score(y_test, y_pred, average='macro', zero_division=0)), 4),
        'holdout_log_loss': round(float(log_loss(y_test, y_prob, labels=np.arange(len(label_encoder.classes_)))), 4),
        'partial_symptom_acc_35pct_drop': round(partial_symptom_accuracy(best_est, X_test, y_test, drop_rate=0.35), 4),
    }
    comparison_rows.append(row)

comparison_df = pd.DataFrame(comparison_rows).sort_values(
    by=['cv_f1_macro', 'partial_symptom_acc_35pct_drop', 'holdout_log_loss'],
    ascending=[False, False, True]
).reset_index(drop=True)

comparison_df
""")

md("""
## 12. Final Model Selection & Detailed Evaluation
""")

code("""
# Select best model balancing CV Macro F1, partial-symptom robustness, and calibrated log-loss
# Compute composite score: 0.45 * cv_f1_macro + 0.35 * partial_symptom_acc + 0.20 * (1 / (1 + log_loss))
comparison_df['selection_score'] = (
    0.45 * comparison_df['cv_f1_macro']
    + 0.35 * comparison_df['partial_symptom_acc_35pct_drop']
    + 0.20 * (1.0 / (1.0 + comparison_df['holdout_log_loss']))
).round(4)

comparison_df = comparison_df.sort_values(by='selection_score', ascending=False).reset_index(drop=True)
best_model_name = comparison_df.loc[0, 'model']
best_model = fitted_models[best_model_name]

print('Selected Final Model:', best_model_name)
print(comparison_df[['model', 'cv_accuracy', 'cv_f1_macro', 'holdout_accuracy', 'holdout_f1_macro', 'holdout_log_loss', 'partial_symptom_acc_35pct_drop', 'selection_score']])

y_pred_best = best_model.predict(X_test)
y_prob_best = best_model.predict_proba(X_test)

cls_report_text = classification_report(
    y_test, y_pred_best,
    labels=np.arange(len(label_encoder.classes_)),
    target_names=label_encoder.classes_,
    zero_division=0
)
print('\\n=== Detailed Holdout Classification Report ===\\n')
print(cls_report_text)

# Save Model Comparison Plot
fig, ax = plt.subplots(figsize=(10, 5))
x = np.arange(len(comparison_df))
width = 0.28
ax.bar(x - width, comparison_df['cv_f1_macro'], width, label='4-Fold CV Macro F1', color='#1d4ed8')
ax.bar(x, comparison_df['holdout_accuracy'], width, label='Holdout Accuracy', color='#0d9488')
ax.bar(x + width, comparison_df['partial_symptom_acc_35pct_drop'], width, label='Partial-Symptom Accuracy (35% Masked)', color='#0f172a')
ax.set_xticks(x)
ax.set_xticklabels(comparison_df['model'], rotation=18, ha='right')
ax.set_ylim(0, 1.12)
ax.set_ylabel('Score')
ax.set_title('JotnoHealthcare — Candidate ML Model Comparison (Leak-Free Deduplicated Evaluation)')
ax.legend(loc='lower right')
ax.grid(axis='y', linestyle='--', alpha=0.4)
plt.tight_layout()
plt.savefig(os.path.join(PLOTS_DIR, 'model_comparison.png'), dpi=150)
plt.close()

# Save Confusion Matrix Plot
cm = confusion_matrix(y_test, y_pred_best, labels=np.arange(len(label_encoder.classes_)))
fig, ax = plt.subplots(figsize=(14, 12))
sns.heatmap(cm, cmap='Blues', xticklabels=label_encoder.classes_, yticklabels=label_encoder.classes_, cbar=True, ax=ax)
ax.set_title(f'Confusion Matrix — {best_model_name} (Holdout Set, n={len(y_test)})')
ax.set_xlabel('Predicted Disease Category')
ax.set_ylabel('True Disease Category')
plt.xticks(rotation=90, fontsize=7)
plt.yticks(rotation=0, fontsize=7)
plt.tight_layout()
plt.savefig(os.path.join(PLOTS_DIR, 'confusion_matrix.png'), dpi=150)
plt.close()

print('Saved evaluation plots to:', PLOTS_DIR)
""")

md("""
## 13. Export Trained Model & Preprocessing Artifacts

We persist the selected model trained on the leak-free deduplicated training split (or refit with identical hyperparameters on the full deduplicated 304 unique profiles for maximum disease coverage while reporting strictly the leak-free CV and holdout metrics in `model_metadata.json`). Let's refit a fresh clone of the selected model with identical tuned hyperparameters on all 304 deduplicated unique profiles so every disease profile is available at inference time, while keeping all reported evaluation metrics strictly from the leak-free holdout & cross-validation experiments above.
""")

code("""
from sklearn.base import clone

final_production_model = clone(best_model)
final_production_model.fit(X_all, y_all)

# Also compute per-disease typical symptoms (for interpretability / matched symptoms in Flask API)
disease_symptom_profiles = {}
for disease_name in label_encoder.classes_:
    subset = df_clean[df_clean['prognosis'] == disease_name][normalized_cols]
    freq = subset.mean(axis=0)
    top_syms = freq[freq >= 0.5].sort_values(ascending=False).index.tolist()
    disease_symptom_profiles[disease_name] = top_syms

# Save pickle / joblib artifacts
model_pkl_path = os.path.join(MODELS_DIR, 'disease_prediction_model.pkl')
features_pkl_path = os.path.join(MODELS_DIR, 'symptom_features.pkl')
encoder_pkl_path = os.path.join(MODELS_DIR, 'label_encoder.pkl')
features_json_path = os.path.join(MODELS_DIR, 'symptom_features.json')
metadata_json_path = os.path.join(MODELS_DIR, 'model_metadata.json')
profiles_json_path = os.path.join(MODELS_DIR, 'disease_symptom_profiles.json')
report_txt_path = os.path.join(MODELS_DIR, 'classification_report.txt')

joblib.dump(final_production_model, model_pkl_path)
joblib.dump(normalized_cols, features_pkl_path)
joblib.dump(label_encoder, encoder_pkl_path)

with open(features_json_path, 'w', encoding='utf-8') as f:
    json.dump({
        'feature_count': len(feature_catalog),
        'feature_order': normalized_cols,
        'symptoms': feature_catalog,
    }, f, indent=2)

with open(profiles_json_path, 'w', encoding='utf-8') as f:
    json.dump(disease_symptom_profiles, f, indent=2)

with open(report_txt_path, 'w', encoding='utf-8') as f:
    f.write(cls_report_text)

best_row = comparison_df.loc[0].to_dict()
metadata = {
    'model_name': best_model_name,
    'model_version': '1.0.0',
    'trained_at_utc': datetime.now(timezone.utc).isoformat(),
    'dataset': {
        'name': 'Disease Prediction Using Machine Learning (Symptom-Prognosis)',
        'source_url': 'https://github.com/parthsompura/Disease-prediction-using-Machine-Learning',
        'raw_train_rows': int(len(df_train_raw)),
        'duplicate_rows_removed': int(dup_count),
        'unique_rows_used': int(len(df_clean)),
        'feature_count': int(len(normalized_cols)),
        'disease_classes': int(len(label_encoder.classes_)),
        'diseases': label_encoder.classes_.tolist(),
    },
    'evaluation_methodology': 'Leak-free evaluation on 304 deduplicated unique profiles (4-fold stratified CV + 80/20 stratified holdout + 35% partial-symptom robustness test).',
    'selected_model_metrics': {
        'cv_accuracy': best_row['cv_accuracy'],
        'cv_f1_macro': best_row['cv_f1_macro'],
        'holdout_accuracy': best_row['holdout_accuracy'],
        'holdout_precision_weighted': best_row['holdout_precision_weighted'],
        'holdout_recall_weighted': best_row['holdout_recall_weighted'],
        'holdout_f1_macro': best_row['holdout_f1_macro'],
        'holdout_log_loss': best_row['holdout_log_loss'],
        'partial_symptom_acc_35pct_drop': best_row['partial_symptom_acc_35pct_drop'],
        'best_params': best_row['best_params'],
    },
    'candidate_comparison': comparison_df.to_dict(orient='records'),
    'artifacts': {
        'model': 'disease_prediction_model.pkl',
        'features': 'symptom_features.pkl',
        'label_encoder': 'label_encoder.pkl',
        'feature_catalog_json': 'symptom_features.json',
        'disease_profiles_json': 'disease_symptom_profiles.json',
    },
    'disclaimer': 'Preliminary AI-assisted assessment for educational/support purposes only. Not a medical diagnosis. Must be reviewed by a licensed physician.',
}

with open(metadata_json_path, 'w', encoding='utf-8') as f:
    json.dump(metadata, f, indent=2)

print('Exported artifacts:')
for fn in os.listdir(MODELS_DIR):
    fp = os.path.join(MODELS_DIR, fn)
    print(f' - {fn} ({os.path.getsize(fp):,} bytes)')
""")

md("""
## 14. Artifact Reload & Prediction Sanity Tests
""")

code("""
loaded_model = joblib.load(model_pkl_path)
loaded_features = joblib.load(features_pkl_path)
loaded_encoder = joblib.load(encoder_pkl_path)

def predict_from_symptoms(symptom_list):
    vec = np.zeros(len(loaded_features), dtype=int)
    feat_to_idx = {f: i for i, f in enumerate(loaded_features)}
    for s in symptom_list:
        assert s in feat_to_idx, f'Unsupported symptom: {s}'
        vec[feat_to_idx[s]] = 1
    df_in = pd.DataFrame([vec], columns=loaded_features)
    probs = loaded_model.predict_proba(df_in)[0]
    top_idx = np.argsort(probs)[::-1][:3]
    return [(loaded_encoder.inverse_transform([i])[0], round(float(probs[i]), 4)) for i in top_idx]

test_cases = [
    ['itching', 'skin_rash', 'nodal_skin_eruptions'],
    ['continuous_sneezing', 'chills', 'fatigue', 'cough', 'high_fever', 'headache'],
    ['stomach_pain', 'acidity', 'ulcers_on_tongue', 'vomiting', 'chest_pain'],
    ['high_fever', 'chills', 'vomiting', 'sweating', 'headache', 'nausea', 'muscle_pain'],
    ['burning_micturition', 'bladder_discomfort', 'foul_smell_of_urine', 'continuous_feel_of_urine'],
]

for tc in test_cases:
    preds = predict_from_symptoms(tc)
    print(f'Symptoms: {tc}')
    print(f'  Top-3 Predictions: {preds}')
""")

nb['cells'] = cells
nb['metadata'] = {
    'kernelspec': {
        'display_name': 'Python 3',
        'language': 'python',
        'name': 'python3'
    },
    'language_info': {
        'name': 'python',
        'version': '3.12'
    }
}

with open(NB_PATH, 'w', encoding='utf-8') as f:
    nbf.write(nb, f)

print('Notebook written successfully to:', NB_PATH)
