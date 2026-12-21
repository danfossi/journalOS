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
