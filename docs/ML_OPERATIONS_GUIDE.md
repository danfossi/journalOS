# JournalOS — ML Operations Guide

## 1. Configuration (`config/ml.php` / `.env`)
- `ML_ENABLED=true` — global kill switch (overrides per-journal flag).
- `ML_RUNTIME=native_php` — CPU-only pure PHP 8.4 runtime.
- `ML_GPU_ENABLED=false` — optional future GPU plugin flag.
- `ML_MAX_TRAINING_ROWS=5000` — caps PHP decryption memory footprint.
- `ML_MAX_CPU_THREADS=2` / `ML_INFERENCE_TIMEOUT_MS=3000` — resource guardrails.
- Per-journal toggle: `journals.ml_enabled` and `journals.ml_settings.allow_sensitive_features` (configurable via Web UI `/owner-intelligence/ml` or `PATCH /api/journals/{id}/ml/settings`).

## 2. Training, Scheduling & Continuous Learning
- **Manual training (UI):** **Owner Intelligence → ML Engine → Train**.
- **Async API training:** `POST /api/journals/{id}/ml/models/{modelKey}/train` with `{"async": true}` (queues `TrainMlModelJob` on `low`).
- **Daily maintenance scheduler:** `routes/console.php` runs `journalos:run-predictive-intelligence` daily at `04:30` (`withoutOverlapping()`), evaluating matured predictions and checking drift without calling external LLMs.
- **On-demand CLI with controlled retraining:**
  ```bash
  php artisan journalos:run-predictive-intelligence --journal-id=1 --retrain-ml
  ```

## 3. Model Rollback & Artifact Integrity
- Every trained version writes a new file `storage/app/private/ml_artifacts/{journal_id}/{model_key}_v{N}.json` plus SHA-256 and HMAC-SHA256 hashes in `ml_model_versions`.
- Previous versions remain intact on disk; rollback instantaneously switches `ml_models.active_version_id` via UI (**Rollback**), Sanctum (`POST /api/journals/{id}/ml/models/{model}/rollback`), LLM REST (`POST /llm/{key}/ml/rollback`), or MCP (`rollback_ml_model`).
- **Backup Note:** Include `storage/app/private/ml_artifacts/` alongside `database/database.sqlite` in full host backups (though models can always be retrained deterministically from the DB if artifacts are omitted).

## 4. Disabling ML Safely
Set `ML_ENABLED=false` in `.env` (or toggle off in the journal UI). JournalOS automatically skips ML inference, overlays, and scheduled ML maintenance with zero errors.
