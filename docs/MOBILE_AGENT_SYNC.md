# JournalOS Android Mobile Agent — Offline-First Synchronization Protocol

## 1. Idempotency Rules
1. **Batch Idempotency (`batch_uid`):** Re-submitting an identical `batch_uid` from the same device returns `HTTP 200` with `"idempotent_replay": true` and the original batch summary without re-executing mutations.
2. **Record Idempotency (`event_id` + `content_hash`):** Duplicate `(journal_id, event_id)` or matching `(journal_id, collector_id, content_hash)` items are acknowledged in `duplicate_event_ids` without creating duplicate `LifeEvent` or module entries.

## 2. Partial Batch Acceptance
`POST /api/mobile-agent/v1/sync/batches` validates records independently:
- Valid records are persisted and projected (`accepted_event_ids`).
- Already-seen records are listed in `duplicate_event_ids`.
- Malformed or disabled-collector records are returned in `rejected_records` (`index`, `event_id`, `code`, `message`), yielding batch `status = "partial"`.

## 3. Out-of-Order Events, Historical Backfill & Checkpoints
- Events may arrive days after `occurred_at` or in historical backfill order; `MobileEvidenceProcessor` resolves the target `JournalEntry` by `occurred_at` (in the record's `timezone`) rather than server receipt time (`received_at`).
- After each batch, per-collector `MobileSyncCheckpoint` rows advance `last_occurred_at` monotonically and record `records_synced_total`.

## 4. Resumable Chunked Media Recovery
1. Call `GET /api/mobile-agent/v1/sync/checkpoints` on reconnect to discover `resumable_uploads`.
2. Call `GET /api/mobile-agent/v1/media/{uploadUid}` to read `missing_chunks`.
3. Upload only missing chunk indices via `POST /media/{uploadUid}/chunk`, then finalize with `POST /media/{uploadUid}/complete` (verified against `sha256_checksum`).
