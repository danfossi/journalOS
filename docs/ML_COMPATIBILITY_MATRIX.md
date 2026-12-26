# JournalOS — ML Compatibility Matrix

## 1. Subsystem Integration Matrix

| Subsystem | Reuse Boundary | ML Integration Mode | Graceful Degradation (ML Off) |
|---|---|---|---|
| **Journal & Ingestion** | `UpdateJournalEntryForLLM`, `RecordLifeEvent`, `JournalEntity` | Suggest-only event categorization & duplicate/alias detection | Classic ingestion unchanged |
| **Analytics Engine** | `GetJournalAnalytics`, `AdvancedAnalyticsEngine` | Optional ML overlays (feature importance, clusters, IForest anomalies) | Deterministic stats unchanged |
| **Owner Intelligence** | `OwnerIntelligenceEngine`, `OwnerKnowledgeStore` | Behavioral segmentation, baselines, anomaly signals (tagged `ml_hypothesis`) | Deterministic 12-domain profile unchanged |
| **Self-Analysis** | `TheMirrorService` (20 sections, legacy `the_mirror` key) | Consumes validated ML findings with confidence & limitations | Deterministic 20-section report unchanged |
| **Predictive Intelligence** | `PredictiveIntelligenceService` | Pluggable walk-forward forecasters alongside EWMA baseline | EWMA forecasts continue unchanged |
| **Health / Sleep / Nutrition** | `module_sleep`, `health_metrics`, `nutrition_items` | Sleep regressor active; biometrics/nutrition **abstain** (insufficient rows) | Tracking & stats unchanged |
| **Habits & Substances** | `module_physical_activity`, `module_hobbies`, `module_substances_habits` | Workout/hobby signals active; substances **abstain** (28 rows, sensitive) | Tracking unchanged |
| **Social Intelligence** | `module_social_density`, `social_interactions` | Interaction frequency patterns (no psychological inference on others) | People dossiers unchanged |
| **Productivity & Work** | `module_work`, `module_cognitive_load` | Low-energy risk, workload/procrastination models | Tracking unchanged |
| **Goals & Decisions** | `goals`, `decisions` | **Abstain** until sample thresholds met (6 goals, 11 decisions) | Goal/decision review unchanged |
| **Life Simulation** | `LifeSimulationService` | Model-based projection bounds distinct from empirical baselines | Empirical/Monte Carlo unchanged |
| **LLM & MCP** | `LlmModuleSchema`, `McpController` | Structured ML read/write tools; LLM interprets, never alters metrics | All 67 existing tools unchanged |
| **REST API & Frontend** | `routes/api.php`, Blade + AlpineJS + Tailwind v4 | Dedicated ML dashboard & contextual badges | Full app usable without ML |
| **Android Agent** | `journalos-android` (`/api/mobile-agent/v1`) | Server-side ML only (zero heavyweight on-device ML needed) | Collector sync unchanged |

## 2. Hardware & Runtime Profiles

| Profile | Status | Runtime | Notes |
|---|---|---|---|
| **CPU-only Debian VM** (`4 vCPU`, `7.8 GiB RAM`, no GPU) | **Primary / Verified** | `native_php` (PHP 8.4) | Zero external dependencies, sub-second inference, deterministic seeded runs |
| **Optional NVIDIA T400 (4 GB VRAM)** | Supported future plugin | `MlRuntimeInterface` (external adapter) | Disabled by default (`ML_GPU_ENABLED=false`) |
| **External Colab / Local Python** | Not mandatory | Optional adapter behind interface | Never required for core JournalOS operation |
