# JournalOS Android Mobile Agent — Independent Android Client Handoff Guide

## 1. Recommended Android Tech Stack
- **Min SDK:** 29 (Android 10+), Target SDK 35.
- **Local Queue:** Room SQLite (`pending_evidence`, `pending_media_chunks`, `collector_cursors`) with SQLCipher encryption.
- **Background Scheduling:** `WorkManager` periodic constrained worker (network connected; Wi-Fi constraint when `sync_config.wifi_only_media == true`).
- **Auth Storage:** `EncryptedSharedPreferences` / Android Keystore storing `device_token` and `device_uid`.

## 2. Client Startup & Sync State Machine
1. **Compatibility Handshake:** `GET /api/mobile-agent/v1/meta` -> verify `"1.0"` is in `supported_schema_versions`.
2. **Pairing:** User pastes one-time token generated in `/journals/{slug}/settings/mobile-devices` OR signs in via `POST /api/mobile-agent/v1/devices/register`.
3. **Config Refresh:** `GET /api/mobile-agent/v1/sync/config` -> sync local collector toggles with server `configured_collectors`.
4. **Media Resume:** `GET /api/mobile-agent/v1/sync/checkpoints` -> resume any `resumable_uploads` via `POST /media/{uploadUid}/chunk` + `/complete`.
5. **Batch Upload:** Read up to `max_batch_size` (250) queued Room events, assign deterministic `batch_uid`, POST to `/api/mobile-agent/v1/sync/batches`.
6. **Acknowledge & Prune Local Queue:** Mark `accepted_event_ids` and `duplicate_event_ids` synced; quarantine `rejected_records` and report summary via `POST /api/mobile-agent/v1/diagnostics`.
7. **Revocation Handling:** On `403 DEVICE_REVOKED`, halt all workers and prompt the user to re-pair.
