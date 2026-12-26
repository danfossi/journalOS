# JournalOS — ML Implementation Plan (Phases 0–10)

Adapted to the verified Laravel 12 / PHP 8.4 / SQLite FTS5 monolith on CPU-only hardware (see ADR-005).

| Phase | Title | Scope | Verification Gate |
|---|---|---|---|
| **0** | Audit & Planning | Live VM/DB audit, `ML_*` docs, ADR-005, baseline checkpoint | Docs committed |
| **1** | ML Foundation | `config/ml.php`, `ml_*` migration (7 tables + `journals.ml_enabled`), 7 Eloquent models, `MlConfiguration`, `MlArtifactStore` (HMAC-SHA256 JSON), `FeatureRegistry`, `FeatureStore` (PHP decryption, null-preserving, zero leakage), `ModelRegistry`, `EvaluationEngine`, `TrainMlModelJob` | `MlFoundationTest`, Pint, PHPStan `0 errors` |
| **2** | Classical ML Algorithms | Pure PHP 8.4 `LogisticRegressionClassifier`, `NaiveBayesTextClassifier`, `RidgeRegressor`, `KMeansClusterer`, `IsolationForestDetector`, `TemporalLaggedForecaster`, `SemanticSimilarityService`, unified `MlEngine` orchestrator | `MlAlgorithmsTest`, Pint, PHPStan `0 errors` |
| **3** | Journal & Knowledge Integration | Event categorization, semantic duplicate detection, entity alias matching, knowledge quality anomaly enrichment (preserving provenance & LLM pipeline) | Integration tests |
| **4** | Analytics Integration | Non-linear feature importance, multivariate clustering, Isolation Forest anomaly overlay, trend-change signals | Integration tests |
| **5** | Owner Intelligence & Self-Analysis | Behavioral clustering, learned personal baselines, ML-supported hypotheses feeding 20-section **Self-Analysis** (never `"The Mirror"`) | Integration tests |
| **6** | Domain-Specific Intelligence | Sleep/activity/work/cognitive/social ML models with strict insufficient-data abstention (substances, health_metrics, nutrition, finance, goals, decisions abstain until thresholds met) | Integration tests |
| **7** | Predictive & Simulation | Walk-forward forecasts integrated with `intelligence_prediction_records` and ML-assisted `LifeSimulationService` projections | Integration tests |
| **8** | Continuous Learning | Feedback eligibility gate, outcome tracking, MAE drift detection, scheduled retraining eligibility, controlled promotion & rollback | Integration tests |
| **9** | LLM, MCP, API, Frontend & Android | `/api/ml/*` Sanctum routes, `/llm/{key}/ml/*` REST, MCP ML tools, Owner Intelligence/ML Web UI, EN/IT/FR translations, docs sync | Feature + Docs consistency tests |
| **10** | Final Validation & Optimization | Full regression test suite, ML-disabled graceful-degradation test, security/privacy review, live VM smoke tests, final reports & GitHub push | All suites green + pushed |
