<?php

declare(strict_types=1);

namespace App\Services\MobileAgent;

final class MobileCollectorRegistry
{
    public const string API_VERSION = '1.0';

    public const string CURRENT_EVIDENCE_SCHEMA = '1.0';

    /** @var array<int, string> */
    public const array SUPPORTED_SCHEMA_VERSIONS = ['1.0', 'mobile-evidence-v1'];

    /**
     * Return API & schema version compatibility metadata for Android clients.
     *
     * @return array<string, mixed>
     */
    public static function compatibilityMetadata(): array
    {
        return [
            'api_namespace' => '/api/mobile-agent/v1',
            'api_version' => self::API_VERSION,
            'current_schema_version' => self::CURRENT_EVIDENCE_SCHEMA,
            'supported_schema_versions' => self::SUPPORTED_SCHEMA_VERSIONS,
            'min_supported_android_sdk' => 29,
            'max_batch_size' => 500,
            'max_media_chunk_bytes' => 5242880,
            'max_media_total_bytes' => 104857600,
            'deprecation_policy' => 'Backward-compatible within v1; breaking changes require /api/mobile-agent/v2.',
        ];
    }

    /**
     * Return the complete server-side registry of supported Android mobile collectors.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'health_connect' => [
                'id' => 'health_connect',
                'category' => 'physical_and_environmental',
                'name' => 'Android Health Connect',
                'description' => 'Sleep sessions, exercise sessions, steps, heart rate, HRV, SpO2, body weight, hydration, and nutrition.',
                'supported_capabilities' => ['sleep', 'exercise', 'steps', 'vitals', 'body_measurements', 'hydration', 'nutrition'],
                'required_android_permissions' => [
                    'android.permission.health.READ_SLEEP',
                    'android.permission.health.READ_EXERCISE',
                    'android.permission.health.READ_STEPS',
                    'android.permission.health.READ_HEART_RATE',
                    'android.permission.health.READ_HEART_RATE_VARIABILITY',
                    'android.permission.health.READ_WEIGHT',
                    'android.permission.health.READ_HYDRATION',
                    'android.permission.health.READ_NUTRITION',
                ],
                'acquisition_methods' => ['health_connect_api'],
                'historical_backfill' => 'Up to 30 days by default; extended history requires READ_HEALTH_DATA_HISTORY permission.',
                'sync_strategy' => 'incremental_changes_token',
                'granularity' => 'session_and_sample',
                'reliability' => 'high',
                'completeness_expectation' => 'complete',
                'known_limitations' => [
                    'Background reads require READ_HEALTH_DATA_IN_BACKGROUND on Android 14+.',
                    'Depends on wearable/companion apps writing records to Health Connect.',
                ],
                'target_domains' => ['sleep', 'physical_activity', 'health_metrics', 'nutrition'],
            ],
            'gps_location' => [
                'id' => 'gps_location',
                'category' => 'physical_and_environmental',
                'name' => 'Location & Significant Places',
                'description' => 'Fused location visits, dwell time at places, and city/travel transitions.',
                'supported_capabilities' => ['place_visits', 'geofence_dwell', 'travel_segments'],
                'required_android_permissions' => [
                    'android.permission.ACCESS_COARSE_LOCATION',
                    'android.permission.ACCESS_FINE_LOCATION',
                    'android.permission.ACCESS_BACKGROUND_LOCATION',
                ],
                'acquisition_methods' => ['fused_location_provider'],
                'historical_backfill' => 'Forward-only from collector activation (or user-imported Google Maps Timeline JSON).',
                'sync_strategy' => 'batched_periodic',
                'granularity' => 'visit_and_waypoint',
                'reliability' => 'medium_high',
                'completeness_expectation' => 'sampled',
                'known_limitations' => [
                    'Android Doze mode and battery optimization throttle background GPS frequency.',
                    'Indoor accuracy may degrade to cell/Wi-Fi radius.',
                ],
                'target_domains' => ['travel', 'places', 'knowledge_graph'],
            ],
            'activity_recognition' => [
                'id' => 'activity_recognition',
                'category' => 'physical_and_environmental',
                'name' => 'Physical Activity Recognition',
                'description' => 'Android Activity Recognition Transition API (walking, running, cycling, in_vehicle, still).',
                'supported_capabilities' => ['movement_transitions', 'transport_mode_detection'],
                'required_android_permissions' => ['android.permission.ACTIVITY_RECOGNITION'],
                'acquisition_methods' => ['activity_recognition_transition_api'],
                'historical_backfill' => 'Forward-only transitions.',
                'sync_strategy' => 'event_driven_batched',
                'granularity' => 'transition_segment',
                'reliability' => 'medium',
                'completeness_expectation' => 'sampled',
                'known_limitations' => ['Short transitions (<1-2 min) may not trigger OS callbacks.'],
                'target_domains' => ['physical_activity', 'travel'],
            ],
            'whatsapp_communications' => [
                'id' => 'whatsapp_communications',
                'category' => 'communications_and_relationships',
                'name' => 'WhatsApp Evidence Collector',
                'description' => 'Legitimate WhatsApp communication evidence via user-authorized chat exports, shared media, or NotificationListenerService.',
                'supported_capabilities' => ['incoming_notifications', 'user_chat_exports', 'shared_media_metadata'],
                'required_android_permissions' => ['android.permission.BIND_NOTIFICATION_LISTENER_SERVICE'],
                'acquisition_methods' => ['notification_listener', 'user_chat_export', 'user_shared_media'],
                'historical_backfill' => 'Full multi-year history via user-authorized .txt/.zip chat export; forward-only snippets via NotificationListener.',
                'sync_strategy' => 'hybrid_realtime_and_export',
                'granularity' => 'message_or_notification',
                'reliability' => 'medium_high',
                'completeness_expectation' => 'partial_notification_or_complete_export',
                'known_limitations' => [
                    'Android sandboxing strictly forbids reading WhatsApp private SQLite databases; exploits or bypasses are prohibited.',
                    'NotificationListener captures only incoming notifications not muted by the user and omits outgoing messages unless replied inline.',
                    'Notification-based records MUST set completeness_level=partial_notification.',
                ],
                'target_domains' => ['social_interactions', 'people_tags', 'ai_memory', 'knowledge_graph'],
            ],
            'sms_messages' => [
                'id' => 'sms_messages',
                'category' => 'communications_and_relationships',
                'name' => 'SMS & MMS Collector',
                'description' => 'SMS conversation timestamps, participants, direction, and authorized message body.',
                'supported_capabilities' => ['sms_history', 'participant_resolution'],
                'required_android_permissions' => ['android.permission.READ_SMS', 'android.permission.READ_CONTACTS'],
                'acquisition_methods' => ['telephony_provider', 'user_sms_backup_export'],
                'historical_backfill' => 'Full on-device SMS database when READ_SMS is granted (sideloaded/enterprise build) or via XML backup export.',
                'sync_strategy' => 'incremental_timestamp_cursor',
                'granularity' => 'message',
                'reliability' => 'high',
                'completeness_expectation' => 'complete',
                'known_limitations' => ['Google Play policy restricts READ_SMS for Play-distributed builds; user export fallback supported.'],
                'target_domains' => ['social_interactions', 'people_tags', 'ai_memory'],
            ],
            'call_logs' => [
                'id' => 'call_logs',
                'category' => 'communications_and_relationships',
                'name' => 'Phone Call Metadata Collector',
                'description' => 'Incoming, outgoing, and missed call timestamps, duration, and contact name.',
                'supported_capabilities' => ['call_metadata', 'duration_seconds'],
                'required_android_permissions' => ['android.permission.READ_CALL_LOG', 'android.permission.READ_CONTACTS'],
                'acquisition_methods' => ['call_log_provider', 'notification_listener'],
                'historical_backfill' => 'On-device CallLog history (typically last 500–2000 calls).',
                'sync_strategy' => 'incremental_timestamp_cursor',
                'granularity' => 'call_event',
                'reliability' => 'high',
                'completeness_expectation' => 'complete',
                'known_limitations' => ['Call audio is not recorded; Play policy restricts READ_CALL_LOG on Play Store builds.'],
                'target_domains' => ['social_interactions', 'people_tags', 'knowledge_graph'],
            ],
            'messaging_notifications' => [
                'id' => 'messaging_notifications',
                'category' => 'communications_and_relationships',
                'name' => 'Messaging & Email Notifications',
                'description' => 'Authorized notification metadata from Telegram, Signal, Gmail, Slack, and social apps.',
                'supported_capabilities' => ['notification_metadata', 'sender_extraction'],
                'required_android_permissions' => ['android.permission.BIND_NOTIFICATION_LISTENER_SERVICE'],
                'acquisition_methods' => ['notification_listener'],
                'historical_backfill' => 'Forward-only while NotificationListenerService is active.',
                'sync_strategy' => 'batched_periodic',
                'granularity' => 'notification',
                'reliability' => 'medium',
                'completeness_expectation' => 'partial_notification',
                'known_limitations' => ['Captures only visible notification text; never treated as a complete conversation transcript.'],
                'target_domains' => ['social_interactions', 'ai_memory'],
            ],
            'app_usage' => [
                'id' => 'app_usage',
                'category' => 'digital_activity',
                'name' => 'Screen Time & App Usage',
                'description' => 'Daily foreground app usage, screen time, device unlocks, gaming, social media, and music/video minutes.',
                'supported_capabilities' => ['daily_screen_time', 'per_app_foreground_minutes', 'category_Rollup'],
                'required_android_permissions' => ['android.permission.PACKAGE_USAGE_STATS'],
                'acquisition_methods' => ['usage_stats_manager'],
                'historical_backfill' => 'Android retains ~7-10 days of granular events and up to 2 years of aggregated buckets.',
                'sync_strategy' => 'daily_rollup_and_incremental',
                'granularity' => 'daily_and_hourly_bucket',
                'reliability' => 'high',
                'completeness_expectation' => 'complete',
                'known_limitations' => ['Requires user to grant Usage Access in Android Settings.'],
                'target_domains' => ['digital_activity'],
            ],
            'personal_media' => [
                'id' => 'personal_media',
                'category' => 'personal_media',
                'name' => 'Photos, Videos, Audio & OCR Metadata',
                'description' => 'User-authorized photos, videos, documents, EXIF timestamps/GPS, and on-device ML Kit OCR text.',
                'supported_capabilities' => ['photo_upload', 'video_upload', 'exif_metadata', 'on_device_ocr', 'document_upload'],
                'required_android_permissions' => [
                    'android.permission.READ_MEDIA_IMAGES',
                    'android.permission.READ_MEDIA_VIDEO',
                    'android.permission.ACCESS_MEDIA_LOCATION',
                ],
                'acquisition_methods' => ['media_store', 'photo_picker'],
                'historical_backfill' => 'Full on-device gallery within user-selected albums or date ranges.',
                'sync_strategy' => 'resumable_chunked_media_and_metadata',
                'granularity' => 'asset',
                'reliability' => 'high',
                'completeness_expectation' => 'complete',
                'known_limitations' => ['ACCESS_MEDIA_LOCATION required on Android 10+ to read unredacted EXIF GPS coordinates.'],
                'target_domains' => ['attachments', 'life_events', 'places', 'ai_memory'],
            ],
            'calendar_events' => [
                'id' => 'calendar_events',
                'category' => 'productivity_and_organization',
                'name' => 'Device Calendar & Appointments',
                'description' => 'Device calendar events, meetings, attendees, locations, and reminders.',
                'supported_capabilities' => ['events', 'attendees', 'locations', 'recurrence'],
                'required_android_permissions' => ['android.permission.READ_CALENDAR'],
                'acquisition_methods' => ['calendar_contract_provider'],
                'historical_backfill' => 'All synced calendar instances present on the Android device.',
                'sync_strategy' => 'incremental_modified_timestamp',
                'granularity' => 'calendar_instance',
                'reliability' => 'high',
                'completeness_expectation' => 'complete',
                'known_limitations' => ['Calendar entries represent scheduled/planned events unless corroborated as attended.'],
                'target_domains' => ['life_events', 'work', 'people_tags', 'knowledge_graph'],
            ],
            'financial_notifications' => [
                'id' => 'financial_notifications',
                'category' => 'other_sources',
                'name' => 'Payment Notifications & Receipt OCR',
                'description' => 'Card/bank payment notifications and receipt scans preserved as unverified or receipt-backed financial transactions.',
                'supported_capabilities' => ['payment_alerts', 'receipt_ocr'],
                'required_android_permissions' => ['android.permission.BIND_NOTIFICATION_LISTENER_SERVICE'],
                'acquisition_methods' => ['notification_listener', 'receipt_ocr_scan', 'csv_statement_import'],
                'historical_backfill' => 'Forward-only for notifications; historical via statement/receipt imports.',
                'sync_strategy' => 'event_driven_batched',
                'granularity' => 'transaction_alert',
                'reliability' => 'medium_high',
                'completeness_expectation' => 'partial_notification',
                'known_limitations' => ['Notification alerts are recorded as unverified until confirmed or matched with statements.'],
                'target_domains' => ['finance', 'shopping', 'meals'],
            ],
            'steps_and_pedometer' => [
                'id' => 'steps_and_pedometer',
                'category' => 'physical_and_environmental',
                'name' => 'Hardware Steps, Distance & Active Minutes',
                'description' => 'Built-in Android hardware pedometer fused with Health Connect steps, walking distance (km), active minutes, and calories.',
                'supported_capabilities' => ['steps', 'walking_distance_km', 'active_minutes', 'calories_kcal'],
                'required_android_permissions' => ['android.permission.ACTIVITY_RECOGNITION'],
                'acquisition_methods' => ['hardware_step_counter', 'health_connect_api'],
                'historical_backfill' => 'Daily hardware counter from activation plus Health Connect history when granted.',
                'sync_strategy' => 'daily_rollup_and_incremental',
                'granularity' => 'daily_summary',
                'reliability' => 'high',
                'completeness_expectation' => 'complete',
                'known_limitations' => ['Hardware step counter resets on device reboot; client tracks reboot-safe daily deltas.'],
                'target_domains' => ['physical_activity', 'health_metrics'],
            ],
            'device_routine' => [
                'id' => 'device_routine',
                'category' => 'digital_activity',
                'name' => 'Wake/Bedtime & Device Routine',
                'description' => 'First morning unlock (wake_up_time), last night interaction (bedtime), unlock counts, estimated sleep window, alarm, and day_type hint.',
                'supported_capabilities' => ['wake_up_time', 'bedtime', 'estimated_sleep_minutes', 'unlock_count', 'day_type_hint'],
                'required_android_permissions' => ['android.permission.PACKAGE_USAGE_STATS'],
                'acquisition_methods' => ['usage_stats_events', 'alarm_and_battery_state'],
                'historical_backfill' => 'Up to 7 days via UsageStatsManager events.',
                'sync_strategy' => 'daily_rollup_and_incremental',
                'granularity' => 'daily_summary',
                'reliability' => 'medium_high',
                'completeness_expectation' => 'complete',
                'known_limitations' => ['Screen routine is an indirect proxy for sleep when no wearable sleep session is available.'],
                'target_domains' => ['sleep', 'day_type', 'digital_activity'],
            ],
            'weather_context' => [
                'id' => 'weather_context',
                'category' => 'physical_and_environmental',
                'name' => 'Local Weather & Daylight',
                'description' => 'Daily weather condition, min/max temperature, precipitation, and astronomical daylight hours resolved from device GPS via Open-Meteo.',
                'supported_capabilities' => ['condition', 'temperature_range', 'precipitation', 'daylight'],
                'required_android_permissions' => ['android.permission.ACCESS_COARSE_LOCATION'],
                'acquisition_methods' => ['open_meteo_api'],
                'historical_backfill' => 'Up to 14 days forecast/archive window automatically backfilled.',
                'sync_strategy' => 'daily_rollup_and_incremental',
                'granularity' => 'daily_summary',
                'reliability' => 'high',
                'completeness_expectation' => 'complete',
                'known_limitations' => ['Falls back to journal base city coordinates when GPS fix is unavailable.'],
                'target_domains' => ['weather'],
            ],
            'wifi_and_bluetooth_context' => [
                'id' => 'wifi_and_bluetooth_context',
                'category' => 'physical_and_environmental',
                'name' => 'Wi-Fi & Bluetooth Mobility Context',
                'description' => 'Active network transport (Wi-Fi vs cellular) and connected Bluetooth categories (car hands-free / Android Auto, headphones/audio).',
                'supported_capabilities' => ['network_transport', 'in_car_bluetooth', 'audio_headset_connected'],
                'required_android_permissions' => [
                    'android.permission.ACCESS_WIFI_STATE',
                    'android.permission.BLUETOOTH_CONNECT',
                ],
                'acquisition_methods' => ['connectivity_and_bluetooth_manager'],
                'historical_backfill' => 'Forward-only context snapshots.',
                'sync_strategy' => 'batched_periodic',
                'granularity' => 'snapshot',
                'reliability' => 'medium_high',
                'completeness_expectation' => 'sampled',
                'known_limitations' => ['Android 12+ requires BLUETOOTH_CONNECT to inspect bonded/connected device names.'],
                'target_domains' => ['travel', 'work'],
            ],
            'media_playback_notifications' => [
                'id' => 'media_playback_notifications',
                'category' => 'digital_activity',
                'name' => 'Media Playback (Music, Podcasts, Video)',
                'description' => 'Active media playback notifications from Spotify, YouTube Music, Audible, Pocket Casts, Netflix, and YouTube.',
                'supported_capabilities' => ['music', 'podcast', 'audiobook', 'series', 'movie'],
                'required_android_permissions' => ['android.permission.BIND_NOTIFICATION_LISTENER_SERVICE'],
                'acquisition_methods' => ['notification_listener'],
                'historical_backfill' => 'Forward-only while NotificationListenerService is active.',
                'sync_strategy' => 'event_driven_batched',
                'granularity' => 'playback_event',
                'reliability' => 'medium_high',
                'completeness_expectation' => 'partial_notification',
                'known_limitations' => ['Captures only visible media transport notifications.'],
                'target_domains' => ['media', 'hobbies'],
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function collectorIds(): array
    {
        return array_keys(self::all());
    }

    public static function exists(string $collectorId): bool
    {
        return isset(self::all()[$collectorId]);
    }

    /**
     * Default collector map enabled on initial device registration.
     *
     * @param  array<int, string>|null  $requestedCollectors
     * @return array<string, array{enabled: bool, updated_at: string}>
     */
    public static function buildInitialCollectorConfig(?array $requestedCollectors = null): array
    {
        $now = now()->toIso8601String();
        $allowed = self::collectorIds();
        $enabledSet = $requestedCollectors !== null
            ? array_intersect($allowed, $requestedCollectors)
            : $allowed;

        $config = [];
        foreach ($allowed as $id) {
            $config[$id] = [
                'enabled' => in_array($id, $enabledSet, true),
                'updated_at' => $now,
            ];
        }

        return $config;
    }
}
