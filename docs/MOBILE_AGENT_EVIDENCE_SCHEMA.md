# JournalOS Android Mobile Agent — Universal Evidence Schema (`mobile-evidence-v1`)

Canonical JSON Schema: `docs/schemas/mobile-evidence-v1.json`.

## Example Batch Request (`POST /api/mobile-agent/v1/sync/batches`)

```json
{
  "batch_uid": "pixel9-20261221-0042",
  "schema_version": "1.0",
  "checkpoint_collector_id": "health_connect",
  "checkpoint_cursor": "hc_changes_token_9f82a",
  "records": [
    {
      "event_id": "hc-exercise-20261221-0830",
      "schema_version": "1.0",
      "collector_id": "health_connect",
      "acquisition_method": "health_connect_api",
      "completeness_level": "complete",
      "occurred_at": "2026-12-21T08:30:00+01:00",
      "recorded_at": "2026-12-21T09:40:00+01:00",
      "timezone": "Europe/Rome",
      "inference_level": "observed",
      "verification_status": "verified",
      "confidence": 0.98,
      "payload": {
        "record_type": "exercise",
        "activity_type": "weights",
        "duration_minutes": 65,
        "title": "Upper Body Strength"
      }
    },
    {
      "event_id": "wa-notif-20261221-124510",
      "collector_id": "whatsapp_communications",
      "acquisition_method": "notification_listener",
      "completeness_level": "partial_notification",
      "occurred_at": "2026-12-21T12:45:10+01:00",
      "timezone": "Europe/Rome",
      "inference_level": "observed",
      "verification_status": "unverified",
      "payload": {
        "sender": "Marco Rossi",
        "direction": "incoming",
        "message_excerpt": "Ci vediamo stasera alle 20 da Ciro?"
      }
    }
  ]
}
```
