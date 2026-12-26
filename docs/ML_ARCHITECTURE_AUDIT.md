# JournalOS — ML Architecture Audit (Phase 0)

- **Audit Date:** 2026-12-26
- **Baseline Commit:** `1f1960d` (`danfossi/main`)
- **Live VM Inspected:** `srv-deb13-ccc` (`192.168.33.170`) — Debian 13, 4 vCPUs, 7.8 GiB RAM, **no GPU**, PHP 8.4, Laravel 12, SQLite + FTS5, Python 3.13.5 (**no `sklearn`/`numpy`/`scipy` installed**).

## 1. Repository State Classification

| Capability | Status | Location / Notes |
|---|---|---|
| 23 daily journal modules (22 encrypted at rest) | **Fully implemented** | `app/Models/Module*.php`, `app/Helpers/ModuleCatalog.php` |
| LLM-driven source ingestion & raw evidence | **Fully implemented** | `routes/llm.php`, `raw_evidence`, `source_records`, `data_assertions` |
| Android Mobile Agent v1 API & synthesis | **Fully implemented** | `app/Services/MobileAgent/*`, `routes/mobile_agent.php` |
| SQLite FTS5 full-text search | **Fully implemented** | `life_events_fts`, `ai_memory_items_fts`, `SearchJournalEntries` |
| Quantitative Analytics Engine | **Fully implemented** | `GetJournalAnalytics`, `AdvancedAnalyticsEngine` (correlations, z-score anomalies, rolling baselines) |
| Owner Intelligence (12 domains) & Personal DNA | **Fully implemented** | `app/Services/OwnerIntelligence/*` |
| 20-Section Self-Analysis Reports | **Fully implemented** | `TheMirrorService` (`report_type = 'the_mirror'`, alias `/self-analysis`) |
| Knowledge Validation & Quality Scoring | **Fully implemented** | `KnowledgeValidationService`, `knowledge_validation_issues`, `knowledge_quality_snapshots` |
| Autonomous Life Patterns Discovery | **Fully implemented** | `LifePatternDiscoveryService`, extended `owner_intelligence_patterns` |
| Personal Evolution & Declared Beliefs | **Fully implemented** | `PersonalEvolutionService`, `evolution_snapshot`, Timeline integration |
| Predictive Intelligence (EWMA statistical forecasts) | **Fully implemented** | `PredictiveIntelligenceService`, `intelligence_prediction_records`, `intelligence_model_evaluations` |
| Behavioral Loops & Decision Bias Flags | **Fully implemented** | `BehavioralIntelligenceService`, `DecisionIntelligenceService::analyzeQualityAndBiases()` |
| Life Simulation & What-If Engine | **Fully implemented** | `LifeSimulationService`, `intelligence_scenarios` (8 scenarios, seeded Monte Carlo) |
| Sparse TF-IDF / Cosine Similarity Memory | **Partially implemented** | `PersonalAiMemoryService` (reusable tokenization/cosine logic, no shared ML engine interface) |
| Unified ML Engine (registry, versioning, artifacts) | **Missing** | To be built in Phase 1 (`app/Services/Ml/*`, `ml_*` tables) |
| Classical ML algorithms (LogReg, NB, Ridge, KMeans, IForest) | **Missing** | To be built in Phase 2 (`app/Services/Ml/Algorithms/*`) |
| Continuous learning loop (feedback → drift → retrain → rollback) | **Missing** | Planned for Phase 8 (tables foundation in Phase 1) |
| ML UI Dashboard, REST `/api/ml/*` & MCP ML tools | **Missing** | Planned for Phase 9 |

## 2. Reusable Infrastructure & Boundaries
- **Authoritative Analytics:** Keep `GetJournalAnalytics` and `AdvancedAnalyticsEngine` unchanged as the quantitative source of truth.
- **Ingestion Preservation:** Never build a parallel ingestion pipeline; ML enriches existing extraction/resolution workflows (`LifeEvent`, `JournalEntity`, `DataAssertion`).
- **Sparse Embeddings:** Reuse `PersonalAiMemoryService`'s TF-IDF tokenization/cosine math instead of adding a redundant vector DB.
- **Background Queue:** Reuse Laravel `low` queue (matches `RecalculateOwnerIntelligenceJob`, `GenerateHistoricalReportJob`).
- **Scheduling:** Reuse `routes/console.php` (`journalos:run-predictive-intelligence` at `04:30`).

## 3. Runtime & Security Considerations
- **Pure PHP 8.4 Native Engine (ADR-005):** Zero new Composer or pip dependencies; runs on CPU-only modest hardware (`4 vCPU / 7.8 GiB RAM`).
- **Signed JSON Artifacts:** Stored under `storage/app/private/ml_artifacts/{journal_id}/` with SHA-256 + HMAC-SHA256 verification. Never uses PHP `unserialize()` or Python `pickle`.
- **Encrypted Columns:** 22 daily `Module*` tables encrypt attributes at rest (`'encrypted'` cast); `FeatureStore` MUST eager-load and decrypt strictly in PHP without SQL `WHERE` filters on encrypted columns.
- **Privacy & Sensitivity:** Raw diary notes are never duplicated inside `ml_feature_snapshots`; sensitive features (`substances_habits`, `sexual_activity`) are excluded by default unless explicitly opted in.
- **Graceful Degradation:** Global `config('ml.enabled')` and per-journal `journals.ml_enabled` kill switches allow disabling ML with zero impact on classic JournalOS functionality.
