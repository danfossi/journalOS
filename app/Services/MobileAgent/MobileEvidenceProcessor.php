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
use App\Models\MobileDevice;
use App\Models\MobileEvidenceItem;
use App\Models\MobileSyncBatch;
use App\Models\MobileSyncCheckpoint;
use App\Models\ModuleDigitalActivity;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSleep;
use App\Models\ModuleTravel;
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

            $entry = $this->resolveJournalEntryForDate($journal, $occurredAt);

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
                HealthMetric::query()->create([
                    'journal_id' => $journal->id,
                    'journal_entry_id' => $entry?->id,
                    'source_record_id' => $sourceRecord->id,
                    'metric_type' => mb_substr($metricType, 0, 48),
                    'value' => (float) $p['value'],
                    'unit' => is_string($p['unit'] ?? null) ? mb_substr($p['unit'], 0, 32) : 'unit',
                    'measured_at' => $item->occurred_at ?? now(),
                    'device' => is_string($p['device_name'] ?? null) ? mb_substr($p['device_name'], 0, 120) : 'Android Health Connect',
                    'methodology' => 'health_connect',
                    'measurement_kind' => 'measured',
                    'inference_level' => $item->inference_level,
                    'confidence' => $item->confidence ?? 0.95,
                ]);
                $notes[] = 'health_metric_recorded';
            }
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
            if (EvidenceNoiseFilter::isUnresolvedPhoneOrGenericName($personName)) {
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

        if ($entry !== null && ($distanceKm >= 10.0 || $travelMode !== null)) {
            $travel = ModuleTravel::query()->firstOrNew(['journal_entry_id' => $entry->id]);
            $travel->has_traveled_today = 'yes';
            if ($travelMode !== null && $travel->travel_mode === null) {
                $travel->travel_mode = [$travelMode];
            }
            $travel->save();
            $notes[] = 'module_travel_updated';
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
            'health_connect' => 'health_connect',
            'gps_location', 'activity_recognition' => 'gps_location',
            'app_usage' => 'app_usage',
            'personal_media' => 'photo',
            'calendar_events' => 'calendar',
            'financial_notifications' => 'bank',
            default => 'mobile_agent',
        };
    }

    private function resolveJournalEntryForDate(Journal $journal, ?Carbon $occurredAt): ?JournalEntry
    {
        if ($occurredAt === null) {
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
            'gps_location' => 'fused_location_provider',
            'activity_recognition' => 'activity_recognition_transition_api',
            'whatsapp_communications', 'messaging_notifications', 'financial_notifications' => 'notification_listener',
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
        foreach (['summary', 'title', 'message_excerpt', 'place_name', 'merchant', 'ocr_text'] as $key) {
            if (is_string($payload[$key] ?? null) && mb_trim($payload[$key]) !== '') {
                return Str::limit(mb_trim($payload[$key]), 220);
            }
        }

        return sprintf('Mobile %s observation', $collectorId);
    }
}
