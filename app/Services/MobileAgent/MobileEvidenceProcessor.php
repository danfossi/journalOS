<?php

declare(strict_types=1);

namespace App\Services\MobileAgent;

use App\Actions\Intelligence\InvalidateSourceRecord;
use App\Actions\Intelligence\RecordDataAssertion;
use App\Actions\Intelligence\RecordLifeEvent;
use App\Actions\Intelligence\ResolveEntity;
use App\Actions\Intelligence\ResolveSourceRecord;
use App\Jobs\CheckPresenceOfContentInJournalEntry;
use App\Models\AiMemoryItem;
use App\Models\FinancialTransaction;
use App\Models\HealthMetric;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\KnowledgeGraphEdge;
use App\Models\LifeEvent;
use App\Models\MediaItem;
use App\Models\MobileDevice;
use App\Models\MobileEvidenceItem;
use App\Models\MobileSyncBatch;
use App\Models\MobileSyncCheckpoint;
use App\Models\ModuleDayType;
use App\Models\ModuleDigitalActivity;
use App\Models\ModuleHobbies;
use App\Models\ModuleMeals;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleReading;
use App\Models\ModuleShopping;
use App\Models\ModuleSleep;
use App\Models\ModuleTravel;
use App\Models\ModuleWeather;
use App\Models\SocialInteraction;
use App\Models\SourceRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Validates, stores, deduplicates, and normalizes incoming mobile evidence into
 * JournalOS's unified provenance, assertion, entity, event, and domain models.
 */
final class MobileEvidenceProcessor
{
    /**
     * Ingest a single mobile-evidence-v1 payload idempotently.
     *
     * @param  array<string, mixed>  $record
     * @return array{status: string, evidence: MobileEvidenceItem|null, duplicate: bool, error: array<string, mixed>|null}
     */
    public function ingestSingle(
        Journal $journal,
        MobileDevice $device,
        array $record,
        ?MobileSyncBatch $batch = null,
    ): array {
        $validationError = $this->validateRecord($device, $record);
        if ($validationError !== null) {
            return [
                'status' => 'rejected',
                'evidence' => null,
                'duplicate' => false,
                'error' => $validationError,
            ];
        }

        $eventId = mb_trim((string) $record['event_id']);

        $existingById = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('event_id', $eventId)
            ->first();

        if ($existingById !== null) {
            return [
                'status' => 'duplicate',
                'evidence' => $existingById,
                'duplicate' => true,
                'error' => null,
            ];
        }

        $payload = is_array($record['payload']) ? $record['payload'] : [];
        $collectorId = (string) $record['collector_id'];

        if (EvidenceNoiseFilter::shouldDiscard($collectorId, $payload)) {
            return [
                'status' => 'ignored_noise',
                'evidence' => null,
                'duplicate' => false,
                'error' => null,
            ];
        }

        $occurredAt = $this->parseTimestamp($record['occurred_at'] ?? $record['source_timestamp'] ?? null, $record['timezone'] ?? null);
        $sourceTimestamp = $this->parseTimestamp($record['source_timestamp'] ?? null, $record['timezone'] ?? null) ?? $occurredAt;
        $recordedAt = $this->parseTimestamp($record['recorded_at'] ?? null, $record['timezone'] ?? null) ?? now();
        $extractedAt = $this->parseTimestamp($record['extracted_at'] ?? null, $record['timezone'] ?? null);

        $contentHash = is_string($record['content_hash'] ?? null) && mb_strlen($record['content_hash']) === 64
            ? mb_strtolower($record['content_hash'])
            : hash('sha256', json_encode([
                'collector' => $collectorId,
                'occurred_at' => $occurredAt?->toIso8601String(),
                'payload' => $payload,
            ], JSON_THROW_ON_ERROR));

        $existingByHash = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('collector_id', $collectorId)
            ->where('content_hash', $contentHash)
            ->first();

        if ($existingByHash !== null) {
            return [
                'status' => 'duplicate',
                'evidence' => $existingByHash,
                'duplicate' => true,
                'error' => null,
            ];
        }

        $acquisitionMethod = is_string($record['acquisition_method'] ?? null)
            ? mb_substr($record['acquisition_method'], 0, 64)
            : $this->defaultAcquisitionMethod($collectorId);

        $completeness = in_array($record['completeness_level'] ?? null, MobileEvidenceItem::COMPLETENESS_LEVELS, true)
            ? (string) $record['completeness_level']
            : ($acquisitionMethod === 'notification_listener' ? 'partial_notification' : 'complete');

        $inferenceLevel = in_array($record['inference_level'] ?? null, MobileEvidenceItem::INFERENCE_LEVELS, true)
            ? (string) $record['inference_level']
            : 'observed';

        $verificationStatus = in_array($record['verification_status'] ?? null, MobileEvidenceItem::VERIFICATION_STATUSES, true)
            ? (string) $record['verification_status']
            : 'unverified';

        $confidence = isset($record['confidence']) && is_numeric($record['confidence'])
            ? max(0.0, min(1.0, (float) $record['confidence']))
            : null;

        $evidenceItem = DB::transaction(function () use (
            $journal,
            $device,
            $batch,
            $record,
            $eventId,
            $collectorId,
            $payload,
            $acquisitionMethod,
            $completeness,
            $sourceTimestamp,
            $occurredAt,
            $recordedAt,
            $extractedAt,
            $inferenceLevel,
            $verificationStatus,
            $confidence,
            $contentHash,
        ): MobileEvidenceItem {
            $sourceRecord = new ResolveSourceRecord(
                journal: $journal,
                sourceType: $this->mapCollectorToSourceRecordType($collectorId),
                sourceIdentifier: 'mobile:' . $collectorId . ':' . $eventId,
                sourceTimestamp: $sourceTimestamp,
                title: sprintf('Mobile %s (%s)', $collectorId, $device->name),
                excerpt: $this->buildExcerpt($collectorId, $payload),
                metadata: [
                    'device_uid' => $device->device_uid,
                    'device_name' => $device->name,
                    'collector_id' => $collectorId,
                    'acquisition_method' => $acquisitionMethod,
                    'completeness_level' => $completeness,
                    'schema_version' => (string) ($record['schema_version'] ?? '1.0'),
                ],
            )->execute();

            $logicalDate = is_string($payload['logical_date'] ?? null) ? $payload['logical_date'] : null;
            $entry = $this->resolveJournalEntryForDate($journal, $occurredAt, $logicalDate);

            $item = MobileEvidenceItem::query()->create([
                'journal_id' => $journal->id,
                'mobile_device_id' => $device->id,
                'mobile_sync_batch_id' => $batch?->id,
                'source_record_id' => $sourceRecord->id,
                'journal_entry_id' => $entry?->id,
                'event_id' => $eventId,
                'schema_version' => (string) ($record['schema_version'] ?? '1.0'),
                'collector_id' => $collectorId,
                'source_type' => is_string($record['source_type'] ?? null) ? mb_substr($record['source_type'], 0, 64) : $collectorId,
                'source_id' => is_string($record['source_id'] ?? null) ? mb_substr($record['source_id'], 0, 255) : $eventId,
                'acquisition_method' => $acquisitionMethod,
                'completeness_level' => $completeness,
                'source_timestamp' => $sourceTimestamp,
                'occurred_at' => $occurredAt,
                'recorded_at' => $recordedAt,
                'extracted_at' => $extractedAt,
                'received_at' => now(),
                'timezone' => is_string($record['timezone'] ?? null) ? mb_substr($record['timezone'], 0, 64) : null,
                'payload' => $payload,
                'metadata' => is_array($record['metadata'] ?? null) ? $record['metadata'] : null,
                'confidence' => $confidence,
                'extraction_method' => is_string($record['extraction_method'] ?? null) ? mb_substr($record['extraction_method'], 0, 80) : 'mobile_collector',
                'evidence_reference' => is_string($record['evidence_reference'] ?? null) ? mb_substr($record['evidence_reference'], 0, 255) : null,
                'inference_level' => $inferenceLevel,
                'verification_status' => $verificationStatus,
                'content_hash' => $contentHash,
                'attachments' => is_array($record['attachments'] ?? null) ? $record['attachments'] : null,
                'relationships' => is_array($record['relationships'] ?? null) ? $record['relationships'] : null,
                'processing_status' => 'pending',
            ]);

            $this->projectIntoDomains($journal, $device, $item, $sourceRecord, $entry);

            return $item->fresh() ?? $item;
        });

        return [
            'status' => 'accepted',
            'evidence' => $evidenceItem,
            'duplicate' => false,
            'error' => null,
        ];
    }

    /**
     * Ingest an incremental synchronization batch with partial-batch acceptance & checkpoint updates.
     *
     * @param  array<int, mixed>  $records
     * @return array{batch: MobileSyncBatch, idempotent_replay: bool}
     */
    public function ingestBatch(
        Journal $journal,
        MobileDevice $device,
        string $batchUid,
        string $schemaVersion,
        array $records,
        ?string $checkpointCollector = null,
        ?string $checkpointCursor = null,
    ): array {
        $existingBatch = MobileSyncBatch::query()
            ->where('mobile_device_id', $device->id)
            ->where('batch_uid', $batchUid)
            ->first();

        if ($existingBatch !== null) {
            return [
                'batch' => $existingBatch,
                'idempotent_replay' => true,
            ];
        }

        if (!in_array($schemaVersion, MobileCollectorRegistry::SUPPORTED_SCHEMA_VERSIONS, true)) {
            throw ValidationException::withMessages([
                'schema_version' => sprintf(
                    'Unsupported schema_version "%s". Supported versions: %s',
                    $schemaVersion,
                    implode(', ', MobileCollectorRegistry::SUPPORTED_SCHEMA_VERSIONS),
                ),
            ]);
        }

        $batch = MobileSyncBatch::query()->create([
            'journal_id' => $journal->id,
            'mobile_device_id' => $device->id,
            'batch_uid' => $batchUid,
            'schema_version' => $schemaVersion,
            'status' => 'processing',
            'submitted_count' => count($records),
            'received_at' => now(),
        ]);

        $acceptedIds = [];
        $duplicateIds = [];
        $rejected = [];
        $processedCount = 0;
        /** @var array<string, array{last_event_id: string, last_occurred_at: Carbon|null, count: int}> $collectorRollup */
        $collectorRollup = [];

        foreach ($records as $index => $rawRecord) {
            if (!is_array($rawRecord)) {
                $rejected[] = [
                    'index' => $index,
                    'event_id' => null,
                    'code' => 'INVALID_RECORD_TYPE',
                    'message' => 'Each batch item must be a JSON object.',
                ];

                continue;
            }

            if (!isset($rawRecord['schema_version'])) {
                $rawRecord['schema_version'] = $schemaVersion;
            }

            $res = $this->ingestSingle($journal, $device, $rawRecord, $batch);
            if ($res['status'] === 'accepted' && $res['evidence'] !== null) {
                $ev = $res['evidence'];
                $acceptedIds[] = $ev->event_id;
                if ($ev->processing_status === 'processed') {
                    $processedCount++;
                }

                $cid = $ev->collector_id;
                if (!isset($collectorRollup[$cid])) {
                    $collectorRollup[$cid] = [
                        'last_event_id' => $ev->event_id,
                        'last_occurred_at' => $ev->occurred_at,
                        'count' => 0,
                    ];
                }
                $collectorRollup[$cid]['last_event_id'] = $ev->event_id;
                if ($ev->occurred_at !== null && ($collectorRollup[$cid]['last_occurred_at'] === null || $ev->occurred_at->gt($collectorRollup[$cid]['last_occurred_at']))) {
                    $collectorRollup[$cid]['last_occurred_at'] = $ev->occurred_at;
                }
                $collectorRollup[$cid]['count']++;
            } elseif ($res['status'] === 'ignored_noise') {
                if (is_string($rawRecord['event_id'] ?? null)) {
                    $acceptedIds[] = mb_trim($rawRecord['event_id']);
                }
            } elseif ($res['status'] === 'duplicate' && $res['evidence'] !== null) {
                $duplicateIds[] = $res['evidence']->event_id;
            } else {
                $rejected[] = array_merge(['index' => $index], $res['error'] ?? [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'Invalid evidence record.',
                ]);
            }
        }

        $finalStatus = match (true) {
            $rejected === [] => 'processed',
            $acceptedIds !== [] || $duplicateIds !== [] => 'partial',
            default => 'rejected',
        };

        $batch->update([
            'status' => $finalStatus,
            'accepted_count' => count($acceptedIds),
            'duplicate_count' => count($duplicateIds),
            'rejected_count' => count($rejected),
            'processed_count' => $processedCount,
            'accepted_event_ids' => $acceptedIds,
            'duplicate_event_ids' => $duplicateIds,
            'rejected_records' => $rejected,
            'processed_at' => now(),
        ]);

        foreach ($collectorRollup as $cid => $info) {
            $checkpoint = MobileSyncCheckpoint::query()->firstOrNew([
                'mobile_device_id' => $device->id,
                'collector_id' => $cid,
            ]);
            $checkpoint->journal_id = $journal->id;
            $checkpoint->last_event_id = $info['last_event_id'];
            if ($info['last_occurred_at'] !== null && ($checkpoint->last_occurred_at === null || $info['last_occurred_at']->gt($checkpoint->last_occurred_at))) {
                $checkpoint->last_occurred_at = $info['last_occurred_at'];
            }
            if ($checkpointCollector === $cid && $checkpointCursor !== null) {
                $checkpoint->cursor_token = $checkpointCursor;
            }
            $checkpoint->last_synced_at = now();
            $checkpoint->records_synced_total = ((int) $checkpoint->records_synced_total) + $info['count'];
            $checkpoint->save();
        }

        $device->update(['last_synced_at' => now()]);

        return [
            'batch' => $batch->fresh() ?? $batch,
            'idempotent_replay' => false,
        ];
    }

    /**
     * Delete mobile evidence (optionally filtered by collector) and propagate invalidation to derived SourceRecords/Assertions.
     *
     * @return array{deleted_evidence: int, invalidated_sources: int}
     */
    public function purgeDeviceEvidence(
        Journal $journal,
        MobileDevice $device,
        ?string $collectorId = null,
    ): array {
        $query = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('mobile_device_id', $device->id);

        if ($collectorId !== null && $collectorId !== '') {
            $query->where('collector_id', $collectorId);
        }

        $items = $query->get();
        $invalidatedSources = 0;
        $deletedCount = 0;

        DB::transaction(function () use ($journal, $items, &$invalidatedSources, &$deletedCount): void {
            foreach ($items as $item) {
                if ($item->source_record_id !== null) {
                    $sr = SourceRecord::query()->where('journal_id', $journal->id)->find($item->source_record_id);
                    if ($sr !== null && !$sr->is_deleted) {
                        new InvalidateSourceRecord(sourceRecord: $sr, reason: 'Mobile evidence purged by user')->execute();
                        $invalidatedSources++;
                    }
                }
                $item->delete();
                $deletedCount++;
            }
        });

        return [
            'deleted_evidence' => $deletedCount,
            'invalidated_sources' => $invalidatedSources,
        ];
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>|null
     */
    private function validateRecord(MobileDevice $device, array $record): ?array
    {
        $eventId = $record['event_id'] ?? null;
        if (!is_string($eventId) || mb_trim($eventId) === '' || mb_strlen($eventId) > 160) {
            return [
                'event_id' => is_scalar($eventId) ? (string) $eventId : null,
                'code' => 'INVALID_EVENT_ID',
                'message' => 'event_id is required and must be a non-empty string up to 160 characters.',
            ];
        }

        $schemaVersion = (string) ($record['schema_version'] ?? '1.0');
        if (!in_array($schemaVersion, MobileCollectorRegistry::SUPPORTED_SCHEMA_VERSIONS, true)) {
            return [
                'event_id' => $eventId,
                'code' => 'UNSUPPORTED_SCHEMA_VERSION',
                'message' => sprintf('Unsupported schema_version "%s".', $schemaVersion),
            ];
        }

        $collectorId = $record['collector_id'] ?? null;
        if (!is_string($collectorId) || !MobileCollectorRegistry::exists($collectorId)) {
            return [
                'event_id' => $eventId,
                'code' => 'UNKNOWN_COLLECTOR',
                'message' => sprintf('Unknown collector_id "%s".', is_scalar($collectorId) ? (string) $collectorId : ''),
            ];
        }

        if (!$device->isCollectorEnabled($collectorId)) {
            return [
                'event_id' => $eventId,
                'code' => 'COLLECTOR_DISABLED',
                'message' => sprintf('Collector "%s" is disabled for device "%s".', $collectorId, $device->name),
            ];
        }

        if (!isset($record['payload']) || !is_array($record['payload']) || $record['payload'] === []) {
            return [
                'event_id' => $eventId,
                'code' => 'INVALID_PAYLOAD',
                'message' => 'payload must be a non-empty JSON object.',
            ];
        }

        return null;
    }

    private function projectIntoDomains(
        Journal $journal,
        MobileDevice $device,
        MobileEvidenceItem $item,
        SourceRecord $sourceRecord,
        ?JournalEntry $entry,
    ): void {
        $notes = [];

        try {
            match ($item->collector_id) {
                'health_connect' => $this->projectHealthConnect($journal, $item, $sourceRecord, $entry, $notes),
                'steps_and_pedometer' => $this->projectStepsAndPedometer($journal, $item, $sourceRecord, $entry, $notes),
                'device_routine' => $this->projectDeviceRoutine($entry, $item, $notes),
                'weather_context' => $this->projectWeatherContext($entry, $item, $notes),
                'wifi_and_bluetooth_context' => $this->projectWifiAndBluetoothContext($entry, $item, $notes),
                'media_playback_notifications' => $this->projectMediaPlayback($journal, $item, $sourceRecord, $entry, $notes),
                'whatsapp_communications', 'sms_messages', 'call_logs', 'messaging_notifications' => $this->projectCommunication($journal, $device, $item, $sourceRecord, $entry, $notes),
                'app_usage' => $this->projectAppUsage($entry, $item, $sourceRecord, $notes),
                'gps_location', 'activity_recognition' => $this->projectLocationAndMobility($journal, $item, $sourceRecord, $entry, $notes),
                'calendar_events' => $this->projectCalendarEvent($journal, $item, $sourceRecord, $entry, $notes),
                'financial_notifications' => $this->projectFinancialEvidence($journal, $item, $sourceRecord, $entry, $notes),
                'personal_media' => $this->projectPersonalMedia($journal, $device, $item, $sourceRecord, $entry, $notes),
                default => null,
            };

            if ($entry !== null) {
                CheckPresenceOfContentInJournalEntry::syncNow($entry);
            }

            $item->update([
                'processed_at' => now(),
                'processing_status' => 'processed',
                'processing_notes' => $notes !== [] ? implode('; ', $notes) : 'Stored in provenance layer',
            ]);
        } catch (Throwable $e) {
            $item->update([
                'processed_at' => now(),
                'processing_status' => 'failed',
                'processing_notes' => Str::limit($e->getMessage(), 450),
            ]);
        }
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectHealthConnect(
        Journal $journal,
        MobileEvidenceItem $item,
        SourceRecord $sourceRecord,
        ?JournalEntry $entry,
        array &$notes,
    ): void {
        $p = $item->payload;
        $recordKind = mb_strtolower((string) ($p['record_type'] ?? $p['kind'] ?? 'metric'));

        if ($recordKind === 'sleep' && $entry !== null) {
            $bedtime = is_string($p['bedtime'] ?? null) ? $p['bedtime'] : null;
            $wake = is_string($p['wake_up_time'] ?? null) ? $p['wake_up_time'] : null;
            $duration = isset($p['duration_minutes']) && is_numeric($p['duration_minutes']) ? (string) ((int) $p['duration_minutes']) : null;

            $sleep = ModuleSleep::query()->firstOrNew(['journal_entry_id' => $entry->id]);
            if ($sleep->bedtime === null && $bedtime !== null) {
                $sleep->bedtime = $bedtime;
            }
            if ($sleep->wake_up_time === null && $wake !== null) {
                $sleep->wake_up_time = $wake;
            }
            if ($sleep->sleep_duration_in_minutes === null && $duration !== null) {
                $sleep->sleep_duration_in_minutes = $duration;
            }
            $sleep->save();
            $notes[] = 'module_sleep_updated';
        } elseif ($recordKind === 'exercise') {
            $activityType = mb_strtolower((string) ($p['activity_type'] ?? 'other'));
            $durationMins = isset($p['duration_minutes']) && is_numeric($p['duration_minutes']) ? (int) $p['duration_minutes'] : null;

            if ($entry !== null) {
                $pa = ModulePhysicalActivity::query()->firstOrNew(['journal_entry_id' => $entry->id]);
                $pa->has_done_physical_activity = 'yes';
                $existingTypes = is_array($pa->activity_types) ? $pa->activity_types : [];
                if (!in_array($activityType, $existingTypes, true)) {
                    $existingTypes[] = $activityType;
                }
                $pa->activity_types = $existingTypes;
                if ($durationMins !== null) {
                    $pa->duration_minutes = (string) (((int) ($pa->duration_minutes ?? 0)) + $durationMins);
                }
                $pa->save();
                $notes[] = 'module_physical_activity_updated';
            }

            $recorded = new RecordLifeEvent(
                journal: $journal,
                eventType: 'workout',
                name: is_string($p['title'] ?? null) ? $p['title'] : sprintf('Workout (%s)', ucfirst($activityType)),
                description: is_string($p['notes'] ?? null) ? $p['notes'] : null,
                entry: $entry,
                eventDate: $item->occurred_at?->toDateString(),
                durationMinutes: $durationMins,
                status: 'actual',
                inferenceLevel: $item->inference_level,
                verificationStatus: $item->verification_status,
                confidence: $item->confidence ?? 0.95,
                sourceRecord: $sourceRecord,
                relatedModules: ['physical_activity'],
            )->execute();

            $item->life_event_id = $recorded['event']->id;
            $item->save();
            $notes[] = 'life_event_workout_linked';
        } else {
            $metricType = is_string($p['metric_type'] ?? null) ? $p['metric_type'] : $recordKind;
            if (isset($p['value']) && is_numeric($p['value'])) {
                $val = (float) $p['value'];
                $unit = is_string($p['unit'] ?? null) ? mb_substr($p['unit'], 0, 32) : 'unit';
                $this->upsertDailyHealthMetric(
                    journal: $journal,
                    entry: $entry,
                    sourceRecord: $sourceRecord,
                    metricType: mb_substr($metricType, 0, 48),
                    value: $val,
                    unit: $unit,
                    measuredAt: $item->occurred_at ?? now(),
                    deviceName: is_string($p['device_name'] ?? null) ? mb_substr($p['device_name'], 0, 120) : 'Android Health Connect',
                    methodology: 'health_connect',
                    inferenceLevel: $item->inference_level,
                    confidence: $item->confidence ?? 0.95,
                );
                $notes[] = 'health_metric_recorded';

                if ($metricType === 'steps' && $val >= 4500 && $entry !== null) {
                    $this->applyWalkingActivityToEntry($entry, (int) $val, $val * 0.000762, null, $notes);
                } elseif (in_array($metricType, ['distance', 'walking_distance'], true) && $val >= 3.0 && $entry !== null) {
                    $this->applyWalkingActivityToEntry($entry, 0, $val, null, $notes);
                }
            }
        }
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectStepsAndPedometer(
        Journal $journal,
        MobileEvidenceItem $item,
        SourceRecord $sourceRecord,
        ?JournalEntry $entry,
        array &$notes,
    ): void {
        $p = $item->payload;
        $steps = isset($p['steps']) && is_numeric($p['steps']) ? (int) $p['steps'] : 0;
        $distanceKm = isset($p['distance_km']) && is_numeric($p['distance_km'])
            ? (float) $p['distance_km']
            : ($steps > 0 ? round($steps * 0.000762, 2) : 0.0);
        $activeMinutes = isset($p['active_minutes']) && is_numeric($p['active_minutes'])
            ? (int) $p['active_minutes']
            : ($steps > 0 ? (int) max(1, round($steps / 100.0)) : null);
        $caloriesKcal = isset($p['calories_kcal']) && is_numeric($p['calories_kcal'])
            ? (float) $p['calories_kcal']
            : null;
        $deviceLabel = is_string($p['source'] ?? null) ? mb_substr($p['source'], 0, 120) : 'Android Pedometer';

        if ($steps > 0) {
            $this->upsertDailyHealthMetric(
                journal: $journal,
                entry: $entry,
                sourceRecord: $sourceRecord,
                metricType: 'steps',
                value: (float) $steps,
                unit: 'steps',
                measuredAt: $item->occurred_at ?? now(),
                deviceName: $deviceLabel,
                methodology: $item->acquisition_method,
                inferenceLevel: $item->inference_level,
                confidence: $item->confidence ?? 0.94,
            );
            $notes[] = 'steps_metric_recorded';
        }

        if ($distanceKm > 0.0) {
            $this->upsertDailyHealthMetric(
                journal: $journal,
                entry: $entry,
                sourceRecord: $sourceRecord,
                metricType: 'walking_distance',
                value: round($distanceKm, 2),
                unit: 'km',
                measuredAt: $item->occurred_at ?? now(),
                deviceName: $deviceLabel,
                methodology: $item->acquisition_method,
                inferenceLevel: $item->inference_level,
                confidence: $item->confidence ?? 0.9,
            );
            $notes[] = 'walking_distance_recorded';
        }

        if ($caloriesKcal !== null && $caloriesKcal > 0.0) {
            $this->upsertDailyHealthMetric(
                journal: $journal,
                entry: $entry,
                sourceRecord: $sourceRecord,
                metricType: 'active_calories',
                value: round($caloriesKcal, 0),
                unit: 'kcal',
                measuredAt: $item->occurred_at ?? now(),
                deviceName: $deviceLabel,
                methodology: $item->acquisition_method,
                inferenceLevel: $item->inference_level,
                confidence: $item->confidence ?? 0.85,
            );
        }

        if ($entry !== null && ($steps >= 4500 || $distanceKm >= 3.0)) {
            $this->applyWalkingActivityToEntry($entry, $steps, $distanceKm, $activeMinutes, $notes);
        }
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function applyWalkingActivityToEntry(
        JournalEntry $entry,
        int $steps,
        float $distanceKm,
        ?int $activeMinutes,
        array &$notes,
    ): void {
        $pa = ModulePhysicalActivity::query()->firstOrNew(['journal_entry_id' => $entry->id]);
        $pa->has_done_physical_activity = 'yes';
        $types = is_array($pa->activity_types) ? $pa->activity_types : [];
        if (!in_array('walking', $types, true)) {
            $types[] = 'walking';
        }
        $pa->activity_types = array_values(array_unique($types));

        if ($pa->activity_intensity === null || $pa->activity_intensity === '') {
            $pa->activity_intensity = match (true) {
                $steps >= 12000 || $distanceKm >= 9.0 => 'intense',
                $steps >= 7500 || $distanceKm >= 5.5 => 'moderate',
                default => 'light',
            };
        }

        if (($pa->duration_minutes === null || $pa->duration_minutes === '') && ($activeMinutes !== null && $activeMinutes > 0)) {
            $pa->duration_minutes = (string) min(1440, $activeMinutes);
        }
        $pa->save();
        $notes[] = 'module_physical_activity_walking';
    }

    private function upsertDailyHealthMetric(
        Journal $journal,
        ?JournalEntry $entry,
        SourceRecord $sourceRecord,
        string $metricType,
        float $value,
        string $unit,
        Carbon $measuredAt,
        string $deviceName,
        string $methodology,
        string $inferenceLevel,
        float $confidence,
    ): void {
        if ($entry !== null && in_array($metricType, ['steps', 'walking_distance', 'active_calories'], true)) {
            $existing = HealthMetric::query()
                ->where('journal_id', $journal->id)
                ->where('journal_entry_id', $entry->id)
                ->where('metric_type', $metricType)
                ->first();

            if ($existing !== null) {
                if ($value > (float) $existing->value) {
                    $existing->update([
                        'value' => $value,
                        'measured_at' => $measuredAt,
                        'source_record_id' => $sourceRecord->id,
                        'device' => $deviceName,
                    ]);
                }

                return;
            }
        }

        HealthMetric::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry?->id,
            'source_record_id' => $sourceRecord->id,
            'metric_type' => $metricType,
            'value' => $value,
            'unit' => $unit,
            'measured_at' => $measuredAt,
            'device' => $deviceName,
            'methodology' => $methodology,
            'measurement_kind' => 'measured',
            'inference_level' => $inferenceLevel,
            'confidence' => $confidence,
        ]);
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectDeviceRoutine(
        ?JournalEntry $entry,
        MobileEvidenceItem $item,
        array &$notes,
    ): void {
        if ($entry === null) {
            return;
        }

        $p = $item->payload;
        $sleepSource = is_string($p['sleep_source'] ?? null) ? mb_strtolower($p['sleep_source']) : '';
        $isAuthoritativeSleep = $sleepSource === 'health_connect';
        $isHighConfidenceGap = $sleepSource === 'usage_sleep_gap';

        $wake = is_string($p['wake_up_time'] ?? null) && preg_match('/^\d{2}:\d{2}$/', $p['wake_up_time']) === 1
            ? $p['wake_up_time']
            : null;
        $rawBed = $p['sleep_bedtime'] ?? $p['bedtime'] ?? null;
        $bed = is_string($rawBed) && preg_match('/^\d{2}:\d{2}$/', $rawBed) === 1
            ? $rawBed
            : null;

        if (!$isAuthoritativeSleep) {
            if ($bed !== null && !$this->isRealisticInferredBedtime($bed)) {
                $bed = null;
            }
            if ($wake !== null && !$this->isRealisticInferredWakeTime($wake)) {
                $wake = null;
            }
        }

        $estimatedMins = isset($p['estimated_sleep_minutes']) && is_numeric($p['estimated_sleep_minutes'])
            ? (int) $p['estimated_sleep_minutes']
            : null;
        if (!$isAuthoritativeSleep && $estimatedMins !== null && ($estimatedMins < 120 || $estimatedMins > 660)) {
            $estimatedMins = null;
        }

        if ($wake !== null || $bed !== null) {
            $sleep = ModuleSleep::query()->firstOrNew(['journal_entry_id' => $entry->id]);
            $changed = false;

            $existingWakeInvalid = $sleep->wake_up_time !== null && !$this->isRealisticInferredWakeTime($sleep->wake_up_time);
            $existingBedInvalid = $sleep->bedtime !== null && !$this->isRealisticInferredBedtime($sleep->bedtime);
            $existingDurInvalid = $sleep->sleep_duration_in_minutes !== null
                && is_numeric($sleep->sleep_duration_in_minutes)
                && ((int) $sleep->sleep_duration_in_minutes < 120 || (int) $sleep->sleep_duration_in_minutes > 660);

            if ($wake !== null && ($sleep->wake_up_time === null || $existingWakeInvalid || $isAuthoritativeSleep || ($isHighConfidenceGap && $sleep->bedtime === null))) {
                $sleep->wake_up_time = $wake;
                $changed = true;
            }
            if ($bed !== null && ($sleep->bedtime === null || $existingBedInvalid || $isAuthoritativeSleep || $isHighConfidenceGap)) {
                $sleep->bedtime = $bed;
                $changed = true;
            }

            if ($sleep->sleep_duration_in_minutes === null || $existingDurInvalid || $isAuthoritativeSleep || $changed) {
                if ($estimatedMins !== null) {
                    $sleep->sleep_duration_in_minutes = (string) $estimatedMins;
                    $changed = true;
                } elseif ($sleep->bedtime !== null && $sleep->wake_up_time !== null) {
                    $computed = $this->computeSleepMinutes($sleep->bedtime, $sleep->wake_up_time);
                    if ($computed !== null && ($isAuthoritativeSleep || ($computed >= 120 && $computed <= 660))) {
                        $sleep->sleep_duration_in_minutes = (string) $computed;
                        $changed = true;
                    }
                } elseif ($existingDurInvalid) {
                    $sleep->sleep_duration_in_minutes = null;
                    $changed = true;
                }
            }

            if ($changed) {
                $sleep->save();
                $notes[] = 'module_sleep_from_routine';
            }
        }

        $dayTypeHint = is_string($p['day_type_hint'] ?? null) ? mb_strtolower($p['day_type_hint']) : null;
        if ($dayTypeHint !== null && in_array($dayTypeHint, ModuleDayType::DAY_TYPES, true)) {
            $dt = ModuleDayType::query()->firstOrNew(['journal_entry_id' => $entry->id]);
            if ($dt->day_type === null || $dt->day_type === '') {
                $dt->day_type = $dayTypeHint;
                $dt->save();
                $notes[] = 'module_day_type_from_routine';
            }
        }
    }

    private function isRealisticInferredBedtime(string $hhMm): bool
    {
        return $hhMm >= '21:30' || $hhMm <= '05:00';
    }

    private function isRealisticInferredWakeTime(string $hhMm): bool
    {
        return $hhMm >= '04:30' && $hhMm <= '13:30';
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectWeatherContext(
        ?JournalEntry $entry,
        MobileEvidenceItem $item,
        array &$notes,
    ): void {
        if ($entry === null) {
            return;
        }

        $p = $item->payload;
        $weather = ModuleWeather::query()->firstOrNew(['journal_entry_id' => $entry->id]);
        $changed = false;

        if ($weather->condition === null && is_string($p['condition'] ?? null) && in_array($p['condition'], ModuleWeather::CONDITIONS, true)) {
            $weather->condition = $p['condition'];
            $changed = true;
        }
        if ($weather->temperature_range === null && is_string($p['temperature_range'] ?? null) && in_array($p['temperature_range'], ModuleWeather::TEMPERATURE_RANGES, true)) {
            $weather->temperature_range = $p['temperature_range'];
            $changed = true;
        }
        if ($weather->precipitation === null && is_string($p['precipitation'] ?? null) && in_array($p['precipitation'], ModuleWeather::PRECIPITATION_LEVELS, true)) {
            $weather->precipitation = $p['precipitation'];
            $changed = true;
        }
        if ($weather->daylight === null && is_string($p['daylight'] ?? null) && in_array($p['daylight'], ModuleWeather::DAYLIGHT_VALUES, true)) {
            $weather->daylight = $p['daylight'];
            $changed = true;
        }

        if ($changed) {
            $weather->save();
            $notes[] = 'module_weather_updated';
        }
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectWifiAndBluetoothContext(
        ?JournalEntry $entry,
        MobileEvidenceItem $item,
        array &$notes,
    ): void {
        if ($entry === null) {
            return;
        }

        $p = $item->payload;
        $inCar = ($p['in_car_bluetooth'] ?? false) === true;
        if ($inCar) {
            $travel = ModuleTravel::query()->firstOrNew(['journal_entry_id' => $entry->id]);
            $travel->has_traveled_today = 'yes';
            $modes = is_array($travel->travel_mode) ? $travel->travel_mode : [];
            if (!in_array('car', $modes, true)) {
                $modes[] = 'car';
            }
            $travel->travel_mode = array_values(array_unique($modes));
            $travel->save();
            $notes[] = 'module_travel_car_bluetooth';
        }
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectMediaPlayback(
        Journal $journal,
        MobileEvidenceItem $item,
        SourceRecord $sourceRecord,
        ?JournalEntry $entry,
        array &$notes,
    ): void {
        $p = $item->payload;
        $title = is_string($p['title'] ?? null) ? mb_trim($p['title']) : '';
        if ($title === '') {
            return;
        }

        $rawType = is_string($p['media_type'] ?? null) ? mb_strtolower($p['media_type']) : 'music';
        $mediaType = in_array($rawType, MediaItem::MEDIA_TYPES, true) ? $rawType : 'music';

        MediaItem::query()->firstOrCreate([
            'journal_id' => $journal->id,
            'media_type' => $mediaType,
            'title' => mb_substr($title, 0, 190),
        ], [
            'journal_entry_id' => $entry?->id,
            'creator' => is_string($p['creator'] ?? null) ? mb_substr($p['creator'], 0, 160) : null,
            'consumed_at' => $item->occurred_at?->toDateString() ?? now()->toDateString(),
            'completion_status' => 'in_progress',
            'notes' => is_string($p['app_name'] ?? null) ? 'Captured from ' . $p['app_name'] : null,
            'source_record_id' => $sourceRecord->id,
        ]);

        $notes[] = 'media_item_recorded';
    }

    private function computeSleepMinutes(string $bedtime, string $wakeUpTime): ?int
    {
        try {
            $b = Carbon::createFromFormat('H:i', $bedtime);
            $w = Carbon::createFromFormat('H:i', $wakeUpTime);
            if ($b === null || $w === null) {
                return null;
            }
            $bMin = ($b->hour * 60) + $b->minute;
            $wMin = ($w->hour * 60) + $w->minute;
            $diff = $wMin - $bMin;
            if ($diff <= 0) {
                $diff += 1440;
            }

            return ($diff >= 60 && $diff <= 960) ? $diff : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectCommunication(
        Journal $journal,
        MobileDevice $device,
        MobileEvidenceItem $item,
        SourceRecord $sourceRecord,
        ?JournalEntry $entry,
        array &$notes,
    ): void {
        $p = $item->payload;
        $participants = [];
        foreach (['sender', 'contact_name'] as $singleKey) {
            if (is_string($p[$singleKey] ?? null) && mb_trim($p[$singleKey]) !== '') {
                $participants[] = mb_trim($p[$singleKey]);
            }
        }
        if (is_array($p['participants'] ?? null)) {
            foreach ($p['participants'] as $part) {
                if (is_string($part) && mb_trim($part) !== '') {
                    $participants[] = mb_trim($part);
                }
            }
        }
        $participants = array_values(array_unique($participants));

        $channel = match ($item->collector_id) {
            'whatsapp_communications' => 'whatsapp',
            'sms_messages' => 'sms',
            'call_logs' => 'phone_call',
            default => is_string($p['app_name'] ?? null) ? mb_strtolower($p['app_name']) : 'messaging',
        };

        $interactionType = $item->collector_id === 'call_logs' ? 'phone_call' : 'digital_message';
        $durationMinutes = isset($p['duration_seconds']) && is_numeric($p['duration_seconds'])
            ? max(1, (int) round(((float) $p['duration_seconds']) / 60.0))
            : null;
        $direction = is_string($p['direction'] ?? null) ? mb_strtolower($p['direction']) : 'incoming';
        $initiator = in_array($direction, ['outgoing', 'sent', 'self'], true) ? 'self' : 'other';

        $personIds = [];
        foreach ($participants as $personName) {
            if (EvidenceNoiseFilter::isUnresolvedPhoneOrGenericName($personName) || \App\Services\Intelligence\ContactNoiseFilter::isNonHumanContact($personName)) {
                continue;
            }
            $entity = new ResolveEntity($journal, 'person', $personName, $item->collector_id)->execute();
            $normalizedName = JournalPerson::normalizeName($entity->canonical_name);
            $person = JournalPerson::query()->firstOrCreate([
                'journal_id' => $journal->id,
                'normalized_name' => $normalizedName,
            ], [
                'name' => $entity->canonical_name,
            ]);
            $personIds[] = $person->id;

            SocialInteraction::query()->create([
                'journal_id' => $journal->id,
                'journal_entry_id' => $entry?->id,
                'journal_person_id' => $person->id,
                'entity_id' => $entity->id,
                'source_record_id' => $sourceRecord->id,
                'person_name' => $entity->canonical_name,
                'interaction_type' => $interactionType,
                'channel' => mb_substr($channel, 0, 32),
                'is_in_person' => false,
                'initiator' => $initiator,
                'duration_minutes' => $durationMinutes,
                'context' => Str::limit(sprintf(
                    '[%s/%s] %s',
                    $item->acquisition_method,
                    $item->completeness_level,
                    (string) ($p['message_excerpt'] ?? $p['summary'] ?? 'Communication'),
                ), 250),
                'interacted_at' => $item->occurred_at ?? now(),
                'confidence' => $item->completeness_level === 'partial_notification' ? 0.7 : 0.95,
                'inference_level' => $item->inference_level,
            ]);
        }

        if ($entry !== null && $personIds !== []) {
            $entry->people()->syncWithoutDetaching($personIds);
            $notes[] = 'entry_people_synced';
        }

        if ($device->ai_processing_consent && is_string($p['message_excerpt'] ?? null) && mb_strlen($p['message_excerpt']) >= 25) {
            AiMemoryItem::query()->create([
                'journal_id' => $journal->id,
                'memory_type' => 'relationship',
                'domain' => 'social',
                'title' => sprintf('%s communication (%s)', ucfirst($channel), implode(', ', array_slice($participants, 0, 3)) ?: 'contact'),
                'content' => Str::limit($p['message_excerpt'], 500),
                'entities' => $participants,
                'occurred_at' => $item->occurred_at?->toDateString(),
                'inference_level' => $item->completeness_level === 'partial_notification' ? 'extracted' : 'observed',
                'verification_status' => 'unverified',
                'confidence' => $item->completeness_level === 'partial_notification' ? 0.65 : 0.9,
                'source_record_id' => $sourceRecord->id,
                'journal_entry_id' => $entry?->id,
                'metadata' => [
                    'completeness_level' => $item->completeness_level,
                    'acquisition_method' => $item->acquisition_method,
                ],
            ]);
            $notes[] = 'ai_memory_indexed';
        }

        $notes[] = 'social_interaction_projected';
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectAppUsage(
        ?JournalEntry $entry,
        MobileEvidenceItem $item,
        SourceRecord $sourceRecord,
        array &$notes,
    ): void {
        if ($entry === null) {
            return;
        }

        $p = $item->payload;
        $da = ModuleDigitalActivity::query()->firstOrNew(['journal_entry_id' => $entry->id]);

        foreach ([
            'screen_time_minutes',
            'desktop_minutes',
            'social_media_minutes',
            'gaming_minutes',
            'music_minutes',
            'video_minutes',
        ] as $field) {
            if (isset($p[$field]) && is_numeric($p[$field])) {
                $da->{$field} = max((int) ($da->{$field} ?? 0), (int) $p[$field]);
            }
        }

        if (is_array($p['app_usage'] ?? null)) {
            $da->app_usage = $p['app_usage'];
        }

        $da->measurement_kind = 'measured';
        $da->source_record_id = $sourceRecord->id;
        $da->confidence = $item->confidence ?? 0.95;
        $da->inference_level = \App\Enums\InferenceLevel::tryFrom($item->inference_level) ?? \App\Enums\InferenceLevel::Observed;
        $da->save();
        $notes[] = 'module_digital_activity_updated';

        // Also infer sleep routine (wake_up_time / bedtime) if carried by app_usage
        $this->projectDeviceRoutine($entry, $item, $notes);

        // Non-destructively infer Hobbies from gaming/video/music usage
        $gamingMins = (int) ($p['gaming_minutes'] ?? 0);
        $videoMins = (int) ($p['video_minutes'] ?? 0);
        $musicMins = (int) ($p['music_minutes'] ?? 0);
        $hobbyTypes = [];
        if ($gamingMins >= 20) {
            $hobbyTypes[] = 'gaming';
        }
        if ($videoMins >= 30) {
            $hobbyTypes[] = 'movies_tv';
        }
        if ($hobbyTypes !== []) {
            $hobbies = ModuleHobbies::query()->firstOrNew(['journal_entry_id' => $entry->id]);
            if ($hobbies->did_hobbies === null) {
                $hobbies->did_hobbies = 'yes';
                $existingTypes = is_array($hobbies->hobby_types) ? $hobbies->hobby_types : [];
                $hobbies->hobby_types = array_values(array_unique(array_merge($existingTypes, $hobbyTypes)));
                $hobbies->duration_minutes = (string) min(1440, $gamingMins + $videoMins + $musicMins);
                $hobbies->save();
                $notes[] = 'module_hobbies_from_usage';
            }
        }

        // Non-destructively infer Reading from e-book/article app usage
        $readingMins = (int) ($p['reading_apps_minutes'] ?? 0);
        if ($readingMins >= 15) {
            $reading = ModuleReading::query()->firstOrNew(['journal_entry_id' => $entry->id]);
            if ($reading->did_read_today === null) {
                $reading->did_read_today = 'yes';
                $reading->reading_amount = match (true) {
                    $readingMins >= 60 => 'deep session',
                    $readingMins >= 30 => 'a chapter',
                    default => 'a bit',
                };
                $reading->save();
                $notes[] = 'module_reading_from_usage';
            }
        }

        // Non-destructively infer Travel from navigation apps (Google Maps / Waze / Android Auto)
        $navMins = (int) ($p['navigation_minutes'] ?? 0);
        if ($navMins >= 10) {
            $travel = ModuleTravel::query()->firstOrNew(['journal_entry_id' => $entry->id]);
            $travel->has_traveled_today = 'yes';
            $modes = is_array($travel->travel_mode) ? $travel->travel_mode : [];
            if (!in_array('car', $modes, true)) {
                $modes[] = 'car';
            }
            $travel->travel_mode = array_values(array_unique($modes));
            $travel->save();
            $notes[] = 'module_travel_from_navigation';
        }
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectLocationAndMobility(
        Journal $journal,
        MobileEvidenceItem $item,
        SourceRecord $sourceRecord,
        ?JournalEntry $entry,
        array &$notes,
    ): void {
        $p = $item->payload;
        $placeName = is_string($p['place_name'] ?? null) ? mb_trim($p['place_name']) : null;
        $stayMinutes = isset($p['stay_minutes']) && is_numeric($p['stay_minutes']) ? (int) $p['stay_minutes'] : 0;

        if ($placeName !== null && $placeName !== '') {
            $placeEntity = new ResolveEntity($journal, 'location', $placeName, 'gps_location')->execute();

            new RecordDataAssertion(
                journal: $journal,
                domain: 'places',
                attributeKey: 'place_visit',
                value: [
                    'place' => $placeEntity->canonical_name,
                    'stay_minutes' => $stayMinutes,
                    'latitude' => $p['latitude'] ?? null,
                    'longitude' => $p['longitude'] ?? null,
                ],
                assertionKind: 'observation',
                inferenceLevel: 'observed',
                verificationStatus: 'unverified',
                confidence: $item->confidence ?? 0.85,
                entry: $entry,
                subjectEntity: $placeEntity,
                observedAt: $item->occurred_at,
                evidences: [['source' => $sourceRecord]],
            )->execute();

            KnowledgeGraphEdge::query()->firstOrCreate([
                'journal_id' => $journal->id,
                'source_node_type' => 'person',
                'source_node_id' => 0,
                'relation_type' => 'visited_place',
                'target_node_type' => 'place',
                'target_node_id' => $placeEntity->id,
            ], [
                'source_label' => 'Self',
                'target_label' => $placeEntity->canonical_name,
                'weight' => 1.0,
                'valid_from' => $item->occurred_at,
                'inference_level' => 'observed',
                'verification_status' => 'unverified',
                'confidence' => $item->confidence ?? 0.85,
                'source_record_id' => $sourceRecord->id,
            ]);

            $notes[] = 'place_entity_and_assertion_recorded';
        }

        $distanceKm = isset($p['distance_km']) && is_numeric($p['distance_km']) ? (float) $p['distance_km'] : 0.0;
        $travelMode = is_string($p['travel_mode'] ?? null) ? mb_strtolower($p['travel_mode']) : null;
        if ($travelMode === null && is_string($p['activity_type'] ?? null)) {
            $travelMode = match (mb_strtolower((string) $p['activity_type'])) {
                'in_vehicle' => 'car',
                'walking', 'running' => 'walk',
                'on_bicycle', 'cycling' => 'bike',
                default => null,
            };
        }

        if ($entry !== null && ($distanceKm >= 3.0 || $travelMode !== null)) {
            $travel = ModuleTravel::query()->firstOrNew(['journal_entry_id' => $entry->id]);
            $travel->has_traveled_today = 'yes';
            $modes = is_array($travel->travel_mode) ? $travel->travel_mode : [];
            if ($travelMode !== null && in_array($travelMode, ModuleTravel::TRAVEL_MODES, true) && !in_array($travelMode, $modes, true)) {
                $modes[] = $travelMode;
                $travel->travel_mode = array_values(array_unique($modes));
            }
            $travel->save();
            $notes[] = 'module_travel_updated';
        }

        if (
            $entry !== null
            && isset($p['latitude'], $p['longitude'])
            && is_numeric($p['latitude'])
            && is_numeric($p['longitude'])
        ) {
            $existingWeather = ModuleWeather::query()->where('journal_entry_id', $entry->id)->first();
            if ($existingWeather === null || $existingWeather->condition === null) {
                $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
                $wx = (new WeatherEnrichmentService())->resolveForDate(
                    dateStr: $dateStr,
                    lat: (float) $p['latitude'],
                    lon: (float) $p['longitude'],
                    placeName: $placeName,
                    journal: $journal,
                );
                $weather = $existingWeather ?? new ModuleWeather(['journal_entry_id' => $entry->id]);
                if ($weather->condition === null && isset($wx['condition'])) {
                    $weather->condition = $wx['condition'];
                }
                if ($weather->temperature_range === null && isset($wx['temperature_range'])) {
                    $weather->temperature_range = $wx['temperature_range'];
                }
                if ($weather->precipitation === null && isset($wx['precipitation'])) {
                    $weather->precipitation = $wx['precipitation'];
                }
                if ($weather->daylight === null) {
                    $weather->daylight = $wx['daylight'];
                }
                $weather->save();
                $notes[] = 'module_weather_from_gps';
            }
        }
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectCalendarEvent(
        Journal $journal,
        MobileEvidenceItem $item,
        SourceRecord $sourceRecord,
        ?JournalEntry $entry,
        array &$notes,
    ): void {
        if ($item->occurred_at !== null && $item->occurred_at->toDateString() > now()->toDateString()) {
            $notes[] = 'calendar_future_event_skipped';

            return;
        }

        $p = $item->payload;
        $title = is_string($p['title'] ?? null) && mb_trim($p['title']) !== '' ? mb_trim($p['title']) : 'Calendar Appointment';
        $isAttended = ($p['attendance_confirmed'] ?? false) === true || $item->verification_status === 'verified';
        $rawType = is_string($p['event_type'] ?? null) ? mb_strtolower($p['event_type']) : 'meeting';
        $eventType = in_array($rawType, LifeEvent::EVENT_TYPES, true) ? $rawType : 'meeting';

        $recorded = new RecordLifeEvent(
            journal: $journal,
            eventType: $eventType,
            name: $title,
            description: is_string($p['description'] ?? null) ? $p['description'] : null,
            entry: $entry,
            eventDate: $item->occurred_at?->toDateString(),
            durationMinutes: isset($p['duration_minutes']) && is_numeric($p['duration_minutes']) ? (int) $p['duration_minutes'] : null,
            status: $isAttended ? 'actual' : 'planned',
            inferenceLevel: $item->inference_level,
            verificationStatus: $item->verification_status,
            confidence: $item->confidence ?? 0.9,
            sourceRecord: $sourceRecord,
            relatedModules: ['work'],
        )->execute();

        $item->life_event_id = $recorded['event']->id;
        $item->save();
        $notes[] = 'calendar_life_event_recorded';
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectFinancialEvidence(
        Journal $journal,
        MobileEvidenceItem $item,
        SourceRecord $sourceRecord,
        ?JournalEntry $entry,
        array &$notes,
    ): void {
        $p = $item->payload;
        if (!isset($p['amount']) || !is_numeric($p['amount'])) {
            return;
        }

        $txStatus = $item->verification_status === 'verified' ? 'verified' : 'unverified';

        FinancialTransaction::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry?->id,
            'source_record_id' => $sourceRecord->id,
            'transaction_type' => in_array($p['transaction_type'] ?? null, ['income', 'expense', 'transfer'], true)
                ? (string) $p['transaction_type']
                : 'expense',
            'amount' => abs((float) $p['amount']),
            'currency' => is_string($p['currency'] ?? null) ? mb_strtoupper(mb_substr($p['currency'], 0, 8)) : 'EUR',
            'category' => is_string($p['category'] ?? null) ? mb_substr($p['category'], 0, 80) : 'uncategorized',
            'merchant' => is_string($p['merchant'] ?? null) ? mb_substr($p['merchant'], 0, 160) : null,
            'payment_method' => is_string($p['payment_method'] ?? null) ? mb_substr($p['payment_method'], 0, 64) : 'mobile_payment',
            'is_recurring' => (bool) ($p['is_recurring'] ?? false),
            'is_subscription' => (bool) ($p['is_subscription'] ?? false),
            'transaction_status' => $txStatus,
            'transacted_at' => $item->occurred_at ?? now(),
            'description' => is_string($p['description'] ?? null) ? $p['description'] : null,
            'confidence' => $item->confidence ?? 0.75,
            'inference_level' => $item->inference_level,
        ]);

        $notes[] = 'financial_transaction_' . $txStatus;

        if ($entry !== null && (($p['transaction_type'] ?? 'expense') === 'expense')) {
            $blob = mb_strtolower((string) ($p['merchant'] ?? '') . ' ' . (string) ($p['description'] ?? ''));

            $isTakeout = str_contains($blob, 'glovo') || str_contains($blob, 'deliveroo') || str_contains($blob, 'justeat') || str_contains($blob, 'just eat') || str_contains($blob, 'uber eats');
            $isDining = str_contains($blob, 'ristorante') || str_contains($blob, 'pizzeria') || str_contains($blob, 'trattoria') || str_contains($blob, 'sushi') || str_contains($blob, 'osteria') || str_contains($blob, 'burger') || str_contains($blob, 'pub ') || str_contains($blob, 'bar ');

            if ($isTakeout || $isDining) {
                $meals = ModuleMeals::query()->firstOrNew(['journal_entry_id' => $entry->id]);
                if ($meals->meal_type === null) {
                    $meals->meal_type = $isTakeout ? 'takeout' : 'restaurant';
                    $meals->save();
                    $notes[] = 'module_meals_from_payment';
                }
            } else {
                $shopType = match (true) {
                    str_contains($blob, 'esselunga') || str_contains($blob, 'coop') || str_contains($blob, 'conad') || str_contains($blob, 'lidl') || str_contains($blob, 'carrefour') || str_contains($blob, 'pam') || str_contains($blob, 'supermercato') || str_contains($blob, 'eurospin') => 'groceries',
                    str_contains($blob, 'amazon') || str_contains($blob, 'ebay') || str_contains($blob, 'aliexpress') || str_contains($blob, 'paypal') => 'online_shopping',
                    str_contains($blob, 'mediaworld') || str_contains($blob, 'unieuro') || str_contains($blob, 'apple') => 'electronics_tech',
                    str_contains($blob, 'zara') || str_contains($blob, 'h&m') || str_contains($blob, 'uniqlo') || str_contains($blob, 'nike') || str_contains($blob, 'decathlon') => 'clothes',
                    str_contains($blob, 'ikea') || str_contains($blob, 'leroy') => 'household_essentials',
                    str_contains($blob, 'feltrinelli') || str_contains($blob, 'mondadori') => 'books_media',
                    default => 'other',
                };
                $shop = ModuleShopping::query()->firstOrNew(['journal_entry_id' => $entry->id]);
                $shop->has_shopped_today = 'yes';
                $types = is_array($shop->shopping_type) ? $shop->shopping_type : [];
                if (!in_array($shopType, $types, true)) {
                    $types[] = $shopType;
                }
                $shop->shopping_type = array_values(array_unique($types));
                $shop->save();
                $notes[] = 'module_shopping_from_payment';
            }
        }
    }

    /**
     * @param  array<int, string>  $notes
     */
    private function projectPersonalMedia(
        Journal $journal,
        MobileDevice $device,
        MobileEvidenceItem $item,
        SourceRecord $sourceRecord,
        ?JournalEntry $entry,
        array &$notes,
    ): void {
        $p = $item->payload;
        if ($device->ai_processing_consent && is_string($p['ocr_text'] ?? null) && mb_trim($p['ocr_text']) !== '') {
            new RecordDataAssertion(
                journal: $journal,
                domain: 'media',
                attributeKey: 'media_ocr_text',
                value: mb_trim($p['ocr_text']),
                assertionKind: 'observation',
                inferenceLevel: 'extracted',
                verificationStatus: 'unverified',
                confidence: $item->confidence ?? 0.8,
                entry: $entry,
                observedAt: $item->occurred_at,
                evidences: [['source' => $sourceRecord]],
            )->execute();
            $notes[] = 'media_ocr_assertion_recorded';
        }
    }

    private function mapCollectorToSourceRecordType(string $collectorId): string
    {
        return match ($collectorId) {
            'whatsapp_communications' => 'whatsapp',
            'sms_messages' => 'sms',
            'call_logs' => 'call_log',
            'health_connect', 'steps_and_pedometer' => 'health_connect',
            'gps_location', 'activity_recognition', 'wifi_and_bluetooth_context', 'weather_context' => 'gps_location',
            'app_usage', 'device_routine', 'media_playback_notifications' => 'app_usage',
            'personal_media' => 'photo',
            'calendar_events' => 'calendar',
            'financial_notifications' => 'bank',
            default => 'mobile_agent',
        };
    }

    private function resolveJournalEntryForDate(Journal $journal, ?Carbon $occurredAt, ?string $logicalDateOverride = null): ?JournalEntry
    {
        $todayStr = now()->toDateString();

        if (is_string($logicalDateOverride) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $logicalDateOverride, $m) === 1) {
            if ($logicalDateOverride > $todayStr) {
                return null;
            }

            return JournalEntry::query()->firstOrCreate([
                'journal_id' => $journal->id,
                'year' => (int) $m[1],
                'month' => (int) $m[2],
                'day' => (int) $m[3],
            ], [
                'has_content' => false,
            ]);
        }

        if ($occurredAt === null || $occurredAt->toDateString() > $todayStr) {
            return null;
        }

        return JournalEntry::query()->firstOrCreate([
            'journal_id' => $journal->id,
            'year' => (int) $occurredAt->format('Y'),
            'month' => (int) $occurredAt->format('n'),
            'day' => (int) $occurredAt->format('j'),
        ], [
            'has_content' => false,
        ]);
    }

    private function parseTimestamp(mixed $value, mixed $timezone): ?Carbon
    {
        if (!is_string($value) || mb_trim($value) === '') {
            return null;
        }

        try {
            $dt = Carbon::parse($value);
            if (is_string($timezone) && $timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
                $dt = $dt->setTimezone($timezone);
            }

            return $dt;
        } catch (Throwable) {
            return null;
        }
    }

    private function defaultAcquisitionMethod(string $collectorId): string
    {
        return match ($collectorId) {
            'health_connect' => 'health_connect_api',
            'steps_and_pedometer' => 'hardware_step_counter',
            'device_routine' => 'usage_stats_events',
            'weather_context' => 'open_meteo_api',
            'wifi_and_bluetooth_context' => 'connectivity_and_bluetooth_manager',
            'gps_location' => 'fused_location_provider',
            'activity_recognition' => 'activity_recognition_transition_api',
            'whatsapp_communications', 'messaging_notifications', 'financial_notifications', 'media_playback_notifications' => 'notification_listener',
            'sms_messages' => 'telephony_provider',
            'call_logs' => 'call_log_provider',
            'app_usage' => 'usage_stats_manager',
            'personal_media' => 'media_store',
            'calendar_events' => 'calendar_contract_provider',
            default => 'official_api',
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function buildExcerpt(string $collectorId, array $payload): string
    {
        foreach (['summary', 'title', 'message_excerpt', 'place_name', 'merchant', 'ocr_text', 'city'] as $key) {
            if (is_string($payload[$key] ?? null) && mb_trim($payload[$key]) !== '') {
                return Str::limit(mb_trim($payload[$key]), 220);
            }
        }

        if ($collectorId === 'steps_and_pedometer' && isset($payload['steps'])) {
            return sprintf('Steps: %d (%.2f km)', (int) $payload['steps'], (float) ($payload['distance_km'] ?? 0));
        }
        if ($collectorId === 'device_routine') {
            return sprintf('Routine: wake %s / bed %s', (string) ($payload['wake_up_time'] ?? '?'), (string) ($payload['bedtime'] ?? '?'));
        }

        return sprintf('Mobile %s observation', $collectorId);
    }
}
