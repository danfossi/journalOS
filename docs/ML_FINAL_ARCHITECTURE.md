# JournalOS — Unified ML Final Architecture

## 1. Guiding Architecture (ADR-005)
JournalOS implements a **local-first, CPU-only, pure PHP 8.4 Unified ML Engine** integrated directly inside the Laravel 12 + SQLite FTS5 monolith — zero Python microservice, zero new Composer/pip dependencies, zero mandatory GPU or cloud API.

```text
Journal Data (22 Encrypted Module* + LifeEvent + JournalEntity + RawEvidence)
        │
        ├──▶ Authoritative Analytics (GetJournalAnalytics / AdvancedAnalyticsEngine — unchanged)
        │
        └──▶ FeatureStore (PHP decryption, null-preserving, strictly past lags < t)
                    │
                    ▼
             Unified MlEngine (app/Services/Ml/MlEngine.php)
               • MlConfiguration (global + per-journal kill switches, privacy flags)
               • FeatureRegistry (25 versioned features)
               • ModelRegistry (7 default models, gated promotion, safe rollback)
               • EvaluationEngine (temporal holdout, leakage check, baselines)
               • MlArtifactStore (HMAC-SHA256 signed JSON under storage/app/private/ml_artifacts/)
               • ContinuousLearningService (matured eval, >25% MAE drift, eligibility)
                    │
     ┌──────────────┼──────────────┬──────────────┬──────────────┐
     ▼              ▼              ▼              ▼              ▼
KnowledgeMl   AnalyticsMl   OwnerMlIntegr.  DomainMl      SimulationMl
(Phase 3)     (Phase 4)     (Phase 5)       (Phase 6)     (Phase 7)
suggest-only  read-only     Self-Analysis   abstention    counterfactual
no auto-merge overlays      20 sections     gates         non-causal
```

## 2. Persistence & Security
- **Migration:** `2026_12_27_200001_create_ml_engine_tables.php` (`journals.ml_enabled`, `journals.ml_settings` + 7 `ml_*` tables).
- **Artifact Security:** Strict JSON files verified via SHA-256 + `hash_hmac('sha256', ..., app.key)`. Never uses PHP `unserialize()` or Python `pickle`.
- **Privacy:** Raw diary notes never stored in `ml_feature_snapshots`; sensitive features (`alcohol_level`, `caffeine_cups`) disabled by default.
- **Graceful Degradation:** Setting `ML_ENABLED=false` or `journals.ml_enabled=false` cleanly disables all ML operations without affecting journaling, Analytics, Owner Intelligence, Self-Analysis, or LLM/MCP endpoints.
