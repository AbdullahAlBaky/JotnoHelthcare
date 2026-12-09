# Dataset Source & License Information

## Selected Dataset: Symptom-Based Disease Prediction Dataset

- **Dataset Name:** Disease Prediction Using Machine Learning (Symptom–Prognosis Dataset)
- **Public Mirror Used:** `https://github.com/parthsompura/Disease-prediction-using-Machine-Learning`
  - `Training.csv`: `https://raw.githubusercontent.com/parthsompura/Disease-prediction-using-Machine-Learning/master/Training.csv`
  - `Testing.csv`: `https://raw.githubusercontent.com/parthsompura/Disease-prediction-using-Machine-Learning/master/Testing.csv`
- **Original Academic / Public Origin:** Derived from the Kaggle public dataset *Disease Prediction Using Machine Learning* (originally compiled from Columbia University New York-Presbyterian Hospital disease-symptom knowledge database research).
- **Files Included in `datasets/`:**
  - `Training.csv` (4,920 raw rows, 132 binary symptom columns + 1 `prognosis` column across 41 disease classes; 304 unique rows after deduplication)
  - `Testing.csv` (41 rows, 132 binary symptom columns + 1 `prognosis` column)
- **Usage & Licensing Note:** Publicly shared educational/research dataset widely used in academic machine learning benchmarks. Used strictly for academic capstone prototyping (SE333, Daffodil International University) and **not** for clinical diagnosis.

## Important Data Quality Findings (Documented for Transparency)

1. **Duplicate Rows in `Training.csv`:** Out of 4,920 raw rows, 4,616 are exact duplicates, leaving **304 unique symptom profiles** (5 to 10 unique profiles per disease across 41 diseases).
2. **Overlap with `Testing.csv`:** All 41 rows in `Testing.csv` appear in `Training.csv`. Therefore, evaluating a model trained on raw `Training.csv` against `Testing.csv` (or splitting before deduplication) causes severe **data leakage** and artificially inflated 100% accuracy.
3. **Anti-Leakage Mitigation in JotnoHealthcare:** All duplicates are removed *before* train/test splitting and stratified 5-fold cross-validation. Performance metrics reported in this project come strictly from leak-free stratified evaluation on the 304 unique profiles, supplemented by a partial-symptom robustness benchmark.
4. **Optional Second ML Model Decision (Health Risk Analysis):** Because no single publicly licensed longitudinal vital-signs-to-clinical-deterioration dataset aligns with JotnoHealthcare's home-monitoring schema without synthetic label fabrication, **Health Risk & Trend Analysis** is intentionally implemented as a **transparent, documented rule-based clinical early-warning scoring engine** (inspired by NEWS2 vital-sign thresholds and trend detection) rather than a fabricated ML model. It is explicitly labeled as rule-based statistical analysis throughout the UI and API.
