# JournalOS — ML Data Readiness Report (Phase 0)

- **Source Database:** Live VM `database/database.sqlite` (`192.168.33.170`) — read-only inspection only.
- **Temporal Span:** `2016-12-11` → `2026-12-26` (**10+ years**, `2,909` journal entries).
- **Missing-Data Semantics:** All counts reflect explicitly recorded rows; missing days are `null`/unknown and are NEVER treated as `0` or `false`.

## 1. Live Table Counts & Readiness Tiers

| Table | Row Count | Tier | ML Suitability & Abstention Rule |
|---|---:|---|---|
| `journal_entries` | `2,909` | **Ready** | Backbone temporal index (`2016-12-11..2026-12-26`) |
| `data_assertions` | `14,978` | **Ready** | Quality/conflict/provenance analysis |
| `raw_evidence` | `5,801` | **Ready** | Source-level text similarity & deduplication |
| `module_social_density` | `2,301` | **Ready** | Behavioral clustering, anomaly detection, social frequency |
| `module_mood` | `1,980` | **Ready** | Mood forecasting, risk classification, clustering, anomalies |
| `module_work` | `1,661` | **Ready** | Productivity patterns, workload & procrastination features |
| `module_energy` | `1,535` | **Ready** | Energy forecasting, low-energy risk classification |
| `module_physical_activity` | `1,256` | **Ready** | Workout habit features & recovery associations |
| `module_sleep` | `1,066` | **Ready** | Sleep duration regression & lagged recovery models |
| `media_items` | `986` | **Ready** | Topic/type text classification & preference trends |
| `ai_memory_items` | `803` | **Ready** | Semantic TF-IDF similarity reuse |
| `module_hobbies` | `494` | **Ready** | Leisure patterns & clustering |
| `social_interactions` | `396` | **Ready** | Frequency trends & interaction anomalies |
| `life_events` | `318` | **Ready** | Event categorization & duplicate event matching |
| `module_cognitive_load` | `224` | **Ready** | Overload risk features (recent coverage; watch methodology drift) |
| `module_substances_habits` | `28` | **Insufficient** | **Abstain** from standalone ML prediction (sensitive + < 30 rows) |
| `health_metrics` | `18` | **Insufficient** | **Abstain** from biometric forecasting (< 30 rows) |
| `decisions` | `11` | **Insufficient** | **Abstain** from decision outcome ML (< 30 reviewed rows) |
| `owner_intelligence_patterns` | `8` | **Marginal** | Seed input only; grows via autonomous discovery |
| `goals` | `6` | **Insufficient** | **Abstain** from goal completion ML (< 30 rows) |
| `financial_transactions` | `4` | **Insufficient** | **Abstain** from cash-flow ML (< 30 rows) |
| `intelligence_behavioral_loops` | `3` | **Marginal** | Seed loops only |
| `nutrition_items` | `0` | **Insufficient** | **Abstain** (zero rows) |

## 2. Leakage & Coverage Risks
- **Changing Collection Coverage:** `module_cognitive_load` (224) and `module_hobbies` (494) are concentrated in more recent years compared to `module_mood` (1,980). Models MUST use temporal splits and expose snapshot coverage ratios.
- **Encrypted Storage Overhead:** All daily `Module*` rows are encrypted; `FeatureStore` decrypts in PHP with a configurable `max_training_rows` cap (default `5,000`).
- **Minimum Sample Gate:** Models enforce `min_samples_required >= 30` (default) before training/promotion; smaller datasets record an honest insufficient-evidence status.
