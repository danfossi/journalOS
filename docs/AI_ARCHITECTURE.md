# JournalOS — Provider-Agnostic AI & Persistent Memory Architecture

## 1. Provider Abstraction (`App\Services\Intelligence\AiProviderManager`)
Supported providers:
- `ollama` (local `/api/chat`)
- `openai_compatible` (LM Studio, vLLM, llama.cpp, OpenRouter `/v1/chat/completions`)
- `openai` (`https://api.openai.com/v1/chat/completions`)
- `anthropic` (`https://api.anthropic.com/v1/messages`)
- `gemini` (`https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent`)

Capabilities:
- **Per-task model routing (`journals.ai_task_models`):** `embeddings`, `classification`, `entity_extraction`, `summarization`, `historical_reconstruction`, `analytical_reasoning`, `report_generation`.
- **Automatic fallback (`ai_fallback_provider` / `ai_fallback_model`).**
- **Telemetry:** Prompt/completion tokens, duration, status, and estimated USD cost logged in `ai_usage_logs`.
- **Offline resilience:** When AI synthesis is disabled or unreachable, JournalOS always returns deterministic analytics and autobiographical evidence.

## 2. Persistent Personal AI Memory (`App\Services\Intelligence\PersonalAiMemoryService`)
- Stores provider-independent memory units in `ai_memory_items` indexed by SQLite FTS5 (`ai_memory_items_fts`) and sparse normalized TF-IDF `token_weights`.
- Hybrid retrieval combines FTS5 lexical match, cosine vector similarity, entity overlap, and temporal/domain filters.
- Every retrieved memory explicitly exposes its `evidence_tier`: `verified_fact`, `user_reported`, `imported_information`, `statistical_observation`, or `ai_generated_interpretation`.
