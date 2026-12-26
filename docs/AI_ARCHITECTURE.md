# JournalOS — Provider-Agnostic AI & Persistent Memory Architecture

## 1. Provider Abstraction (`App\Services\Intelligence\AiProviderManager`)
Supported providers:
- `ollama` (local `/api/chat`)
- `openai_compatible` (LM Studio, vLLM, llama.cpp, OpenRouter `/v1/chat/completions`)
- `openai`, `anthropic`, `gemini`

Capabilities:
- **Per-task model routing (`journals.ai_task_models`):** `embeddings`, `classification`, `entity_extraction`, `summarization`, `historical_reconstruction`, `analytical_reasoning`, `report_generation`.
- **Automatic fallback (`ai_fallback_provider` / `ai_fallback_model`).**
- **Telemetry:** Prompt/completion tokens, duration, status, and estimated cost logged in `ai_usage_logs`.

## 2. Deterministic-First Separation & Epistemic Guardrails
- **Deterministic core:** Analytics, Knowledge Validation, Life Patterns Discovery, Personal Evolution snapshots, EWMA Predictive Intelligence, Behavioral Loops, Decision Bias Flags, Life Simulations (including seeded Monte Carlo), and the **20-Section Self-Analysis Report** execute deterministically with zero required LLM calls.
- **Explicit labeling:** Statistical forecasts, scenario simulations, and LLM-generated hypotheses are strictly separated (`generation_method`, `generation_mode`: `deterministic` vs `hybrid_ai`). An LLM hypothesis is never promoted to a validated fact or statistical prediction.
- **Anti-diagnosis policy:** Prompts and services explicitly prohibit clinical, medical, or psychiatric diagnoses and prohibit inferring other people's internal mental states as facts.
- **Offline resilience:** When AI synthesis is disabled or unreachable, JournalOS always returns deterministic evidence and analytics.

## 3. Persistent Personal AI Memory (`App\Services\Intelligence\PersonalAiMemoryService`)
- Stores provider-independent memory units in `ai_memory_items` indexed by SQLite FTS5 (`ai_memory_items_fts`) and sparse normalized TF-IDF `token_weights`.
- Hybrid retrieval combines FTS5 lexical match, cosine vector similarity, entity overlap, and temporal/domain filters.
- Every retrieved memory exposes its `evidence_tier`: `verified_fact`, `user_reported`, `imported_information`, `statistical_observation`, or `ai_generated_interpretation`.
