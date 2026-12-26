# JournalOS — Personal Life Intelligence Engine

## 1. Quantitative & Temporal Engine (`GetJournalAnalytics` + `AdvancedAnalyticsEngine`)
- Multi-horizon aggregations (day, week, month, quarter, year, multi-year, custom ranges).
- Pearson/Spearman & lagged correlations (`0h`, `+24h`, `+48h`, `+72h`), rolling personal baselines (`7d`, `30d`, `90d`, `365d`), z-score anomaly detection, seasonality, change-point detection, recovery analysis, and goal-outcome associations.
- Strictly filters visual charts to active layout modules while exposing sample size and missing-data coverage.

## 2. Qualitative & Autobiographical Engine (`AutobiographicalAnalyzer` + `AnswerLifeIntelligenceQuery`)
- Single-pass bilingual (IT/EN) longitudinal analyzer evaluating 8 qualitative dimensions: emotional cycles & declared-vs-narrative mood gaps, relationship trajectories (`strengthening`, `fading`, `dormant_or_ended`, `new_recent`, `steady`), turning points & yearly life chapters, decisions & repeating loops, goals & abandoned dreams, values & self-perception, time/routines/overload, and memory/nostalgia/meaning.

## 3. Persistent Life Insights (`LifeInsightsEngine`) & What-If Simulation (`LifeSimulationService`)
- Persists traceable `LifeInsight` rows with `sample_size`, `confidence`, `evidence_references`, and `alternative_explanations`.
- Simulates 5 What-If scenarios (`habit_or_workout_frequency`, `sleep_schedule`, `work_schedule_load`, `recurring_expenses_reduction`, `education_or_project_time`) grounded in personal historical conditional means and explicit uncertainty bands.


## Autonomous Life Patterns Discovery (Phase 2)

- **Service:** `App\Services\OwnerIntelligence\LifePatternDiscoveryService` (automatically invoked inside `OwnerIntelligenceEngine::runAnalysis()`).
- **Guardrails:** `MIN_SUPPORT = 5`, `MIN_SAMPLE = 14`, `MIN_LIFT = 1.15`, `DORMANT_DAYS = 90`. All encrypted `Module*` rows are decrypted strictly in PHP.
- **Categories (10):** `temporal`, `behavioral`, `emotional`, `productivity`, `social`, `health_recovery`, `environmental`, `financial`, `habit_dynamics`, `cross_domain`.
- **Lifecycle:** `discovered → under_review → validated | rejected → active | dormant` (user decisions are preserved across rescans; evolution appends snapshots into `history` and bumps `version`).
- **Web / API / MCP:** `/journals/{slug}/owner-intelligence/patterns`, `/api/owner-intelligence/patterns*`, `/llm/{key}/patterns*`, MCP `get_life_patterns`, `discover_life_patterns`, `update_pattern_status`.
