# JournalOS — ML Model Catalog

All models run locally on CPU (`native_php`), store HMAC-SHA256 signed JSON artifacts, and enforce minimum sample thresholds plus baseline acceptance gates before promotion.

| `model_key` | Domain | Task | Algorithm | Min Samples | Acceptance Gate | Output / Explanation |
|---|---|---|---|---:|---|---|
| `mood_forecaster` | `emotional` | `forecasting` | `temporal_lagged_ridge` | 30 | `MAE <= 1.02 × best_baseline_mae` | Next-day mood + `[p10, p90]` interval + linear SHAP weights |
| `energy_forecaster` | `emotional` | `forecasting` | `temporal_lagged_ridge` | 30 | `MAE <= 1.02 × best_baseline_mae` | Next-day energy + `[p10, p90]` interval + linear SHAP weights |
| `sleep_regressor` | `health` | `regression` | `ridge_regression` | 30 | `MAE <= 1.02 × best_baseline_mae` | Sleep duration estimate (hours) + linear contributions |
| `low_energy_risk_classifier` | `productivity` | `classification` | `logistic_regression` | 30 | `accuracy >= majority_baseline` | Probability of low energy (`<= 2/5`) + log-odds contributions |
| `event_category_classifier` | `knowledge` | `classification` | `multinomial_naive_bayes` | 15 | `accuracy >= majority_baseline` | Suggested `LifeEvent` category + top contributing tokens |
| `behavioral_day_clusters` | `owner_intelligence` | `clustering` | `kmeans_pp` | 30 | `silhouette_score >= 0.10` | Observational day cluster (`cluster_id`), centroid profile, distance |
| `multivariate_anomaly_detector` | `analytics` | `anomaly_detection` | `isolation_forest` | 30 | `anomaly_rate <= 0.35` | Path-length score `s(x,n) ∈ [0,1]` + top feature deviations |

## Domains Explicitly Abstaining by Default
- `nutrition` (0 live rows), `finance` (4), `goals` (6), `decisions` (11), `health_biometrics` (18): return `insufficient_data`.
- `habits_substances` (28 rows, sensitive): returns `restricted_privacy` unless opted in via `ml_settings.allow_sensitive_features`.
