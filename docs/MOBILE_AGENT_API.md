# JournalOS Android Mobile Agent — REST API Reference (`/api/mobile-agent/v1`)

Machine-readable OpenAPI 3.1 contract: `docs/openapi/mobile-agent-v1.yaml`.

## Endpoint Inventory

| Method | Path | Auth | Description |
|---|---|---|---|
| `GET` | `/api/mobile-agent/v1/meta` | Public | Version compatibility, batch limits, chunk sizes |
| `GET` | `/api/mobile-agent/v1/collectors` | Public | Supported collectors, Android permissions, limitations |
| `POST` | `/api/mobile-agent/v1/devices/register` | User Bearer or `email`+`password` | Register/re-bind Android device & issue `mobile-agent` token |
| `GET` | `/api/mobile-agent/v1/devices` | User Bearer | List user's registered devices |
| `DELETE` | `/api/mobile-agent/v1/devices/{id}` | User Bearer | Revoke specific device immediately |
| `GET` | `/api/mobile-agent/v1/device` | `mobile.device` | Current device config & collector permissions |
| `PUT` | `/api/mobile-agent/v1/device` | `mobile.device` | Update device metadata, OS/app version, collector toggles |
| `POST` | `/api/mobile-agent/v1/device/rotate-token` | `mobile.device` | Atomically rotate device Bearer token |
| `POST` | `/api/mobile-agent/v1/device/revoke` | `mobile.device` | Self-revoke device credential |
| `DELETE` | `/api/mobile-agent/v1/device/evidence` | `mobile.device` | Purge device evidence & cascade source invalidation |
| `POST` | `/api/mobile-agent/v1/evidence` | `mobile.device` | Ingest single `mobile-evidence-v1` record (idempotent) |
| `GET` | `/api/mobile-agent/v1/evidence` | `mobile.device` | Paginated evidence & processing status (`per_page<=100`) |
| `POST` | `/api/mobile-agent/v1/sync/batches` | `mobile.device` | Offline-first batch sync (`1..500` items, partial acceptance) |
| `GET` | `/api/mobile-agent/v1/sync/batches/{batchUid}` | `mobile.device` | Retrieve batch status, accepted/duplicate/rejected items |
| `GET` | `/api/mobile-agent/v1/sync/config` | `mobile.device` | Retrieve sync intervals, retry backoff, enabled collectors |
| `GET` | `/api/mobile-agent/v1/sync/checkpoints` | `mobile.device` | Retrieve collector cursors & incomplete resumable uploads |
| `PUT` | `/api/mobile-agent/v1/sync/checkpoints/{collectorId}` | `mobile.device` | Save explicit collector checkpoint cursor |
| `POST` | `/api/mobile-agent/v1/media/upload` | `mobile.device` | Direct multipart upload (`file`, optional `thumbnail`, `sha256_checksum`) |
| `POST` | `/api/mobile-agent/v1/media/initiate` | `mobile.device` | Start resumable chunked upload session (`1..200` chunks) |
| `POST` | `/api/mobile-agent/v1/media/{uploadUid}/chunk` | `mobile.device` | Upload chunk `chunk_index` (`<= 5 MB`) |
| `GET` | `/api/mobile-agent/v1/media/{uploadUid}` | `mobile.device` | Inspect `received_chunks` and `missing_chunks` |
| `POST` | `/api/mobile-agent/v1/media/{uploadUid}/complete` | `mobile.device` | Assemble chunks, verify SHA-256, create `JournalAttachment` |
| `POST` | `/api/mobile-agent/v1/diagnostics` | `mobile.device` | Report collector status, permission changes, or sync errors |
| `GET` | `/api/mobile-agent/v1/diagnostics` | `mobile.device` | Retrieve server-side diagnostics & batch telemetry |
