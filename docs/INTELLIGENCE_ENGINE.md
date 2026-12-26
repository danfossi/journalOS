# JournalOS — Personal Life Intelligence Engine

## 1. Quantitative & Temporal Engine (`GetJournalAnalytics` + `AdvancedAnalyticsEngine`)
- Multi-horizon aggregations (day, week, month, quarter, year, multi-year, custom ranges).
- Pearson/Spearman & lagged correlations (`0h`, `+24h`, `+48h`, `+72h`), rolling personal baselines (`7d`, `30d`, `90d`, `365d`), z-score anomaly detection, seasonality, change-point detection, recovery analysis, and goal-outcome associations.
- Strictly filters visual charts to active layout modules while exposing sample size and missing-data coverage.

## 2. Qualitative & Autobiographical Engine (`AutobiographicalAnalyzer` + `AnswerLifeIntelligenceQuery`)
- Single-pass bilingual (IT/EN) longitudinal analyzer evaluating emotional cycles, relationship trajectories, turning points, yearly life chapters, decisions, goals, values, time/overload, and memory themes.

## 3. Knowledge Validation & Quality Scoring (Phase 1 — `KnowledgeValidationService`)
- Scans assertions, events, and module values idempotently for conflicts, duplicates, impossible values, temporal inconsistencies, low-confidence inferences, and stale data.
- Computes separate, explainable `completeness_score`, `validation_score`, and `consistency_score` snapshots; non-destructive owner resolution preserves original evidence.

## 4. Autonomous Life Patterns Discovery (Phase 2 — `LifePatternDiscoveryService`)
- Automatically invoked inside `OwnerIntelligenceEngine::runAnalysis()` and daily scheduler.
- Guardrails: `MIN_SUPPORT = 5`, `MIN_SAMPLE = 14`, `MIN_LIFT = 1.15`, `DORMANT_DAYS = 90`.
- 10 categories: `temporal`, `behavioral`, `emotional`, `productivity`, `social`, `health_recovery`, `environmental`, `financial`, `habit_dynamics`, `cross_domain`.
- Lifecycle: `discovered → under_review → validated | rejected → active | dormant`.

## 5. Personal Evolution & Belief History (Phase 3 — `PersonalEvolutionService`)
- Captures versioned longitudinal snapshots (`owner_intelligence_snapshots`, `snapshot_type = 'evolution_snapshot'`), integrated into `GetUnifiedLifeTimeline`.
- 6-dimension Then-vs-Now comparison with tracking-methodology gap warnings.
- Sensitive values/beliefs accept `declared` origin only, with full `as_of` version history.

## 6. Predictive Intelligence & Evaluation (Phase 4 — `PredictiveIntelligenceService`)
- Generates immutable historical forecasts across 7 domains (`emotional_psychological`, `health_physical`, `productivity`, `habits`, `goals`, `social_relational`, `financial`) and 3 horizons (`short` 7d, `medium` 30d, `long` 90d).
- Enforces honest insufficient-evidence markers when historical data is below threshold.
- Automatically evaluates matured predictions (`MAE`, `Brier`, FP/FN, drift detection) in `intelligence_model_evaluations`.

## 7. Behavioral Loops & Decision Intelligence (Phase 5)
- `BehavioralIntelligenceService` builds explicit `TRIGGER → CONTEXT → BEHAVIOR → IMMEDIATE → LONG-TERM` loops, classifies habit lifecycle states, and manages user-controlled experiments.
- `DecisionIntelligenceService::analyzeQualityAndBiases()` computes expectation accuracy and flags evidence-grounded cognitive bias hypotheses (analytical only, never diagnoses).

## 8. Structured Life Simulation & What-If Engine (Phase 6 — `LifeSimulationService`)
- Supports **8 scenario types**: `habit_or_workout_frequency`, `sleep_schedule`, `work_schedule_load`, `recurring_expenses_reduction`, `education_or_project_time`, `social_activity_shift`, `goal_time_reallocation`, `lifestyle_composite`.
- `runAndPersist()` saves auditable `intelligence_scenarios` rows with deterministic 200-iteration seeded Monte Carlo bootstrap bounds when `sample_size >= 14`, assumptions, constraints, risks/trade-offs, and hypothetical disclaimer.
- `compareScenarios()` compares up to 6 saved scenarios side by side.

## 9. 20-Section Self-Analysis Reports (Phase 7 — `TheMirrorService`)
- Generates immutable versioned **Self-Analysis Reports** covering 20 structured sections consuming Phases 1–6 outputs, with `period_type` support (`daily`, `weekly`, `monthly`, `quarterly`, `annual`, `multi_year`, `all_time`, `custom`), per-section confidence badges, and `compareReportVersions()`.

## 10. Automated Daily Scheduler (Phase 8 — `RunPredictiveIntelligenceCommand`)
- Registered in `routes/console.php` as `journalos:run-predictive-intelligence` running daily at `04:30` (`withoutOverlapping()`).
- Runs validation scan, pattern discovery, prediction evaluation, and weekly-throttled forecast generation with zero external LLM calls.
