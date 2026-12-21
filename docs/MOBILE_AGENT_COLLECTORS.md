# JournalOS Android Mobile Agent — Collector Capability Registry

Implemented in `App\Services\MobileAgent\MobileCollectorRegistry` (`GET /api/mobile-agent/v1/collectors`) and validated by `docs/schemas/mobile-collector-config-v1.json`.

## Supported Collectors & Legal/Technical Boundaries

1. **`health_connect`**: Sleep, exercise, steps, heart rate, HRV, weight, hydration, nutrition via official Android Health Connect API. Projects into `ModuleSleep`, `ModulePhysicalActivity`, `LifeEvent` (`workout`), and `HealthMetric`.
2. **`gps_location`** & **`activity_recognition`**: Fused location place visits (`place_name`, `stay_minutes`, `distance_km`, `travel_mode`) and movement transitions. Resolves `location` entities, `DataAssertion`, `KnowledgeGraphEdge`, and `ModuleTravel` without fabricating life events from transient GPS pings.
3. **`whatsapp_communications`** & **`messaging_notifications`**:
   - **Strict boundary:** Never accesses protected private databases of third-party apps.
   - Supported legitimate sources: Android `NotificationListenerService` (`completeness_level = partial_notification`) and user-authorized `.txt`/`.zip` chat exports (`completeness_level = complete`).
4. **`sms_messages`** & **`call_logs`**: Telephony/CallLog providers (sideloaded builds with user permission) or XML backup exports. Projects into `SocialInteraction` (`is_in_person = false`) and `JournalEntry` people.
5. **`app_usage`**: `UsageStatsManager` daily foreground rollups -> `ModuleDigitalActivity`.
6. **`personal_media`**: `MediaStore` / Photo Picker assets + EXIF + on-device ML Kit OCR -> `JournalAttachment` + `DataAssertion`.
7. **`calendar_events`**: `CalendarContract` instances -> `LifeEvent` (`status = planned` unless confirmed attended).
8. **`financial_notifications`**: Banking/card notification alerts or receipt OCR -> `FinancialTransaction` with `transaction_status = unverified` until user/statement confirmation.
