<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Actions\Intelligence\RecordDataAssertion;
use App\Actions\Intelligence\RecordLifeEvent;
use App\Actions\Intelligence\ResolveEntity;
use App\Actions\Intelligence\ResolveSourceRecord;
use App\Jobs\CheckPresenceOfContentInJournalEntry;
use App\Models\ConnectorSyncLog;
use App\Models\HealthMetric;
use App\Models\Journal;
use App\Models\JournalConnector;
use App\Models\JournalEntry;
use Carbon\Carbon;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

/**
 * Modular Data Ingestion & External Connector Framework supporting CSV, JSON, XML,
 * PDF document metadata/text extraction, Google Maps Timeline JSON exports, Apple Health /
 * Health Connect XML/JSON exports, Calendar ICS, and incoming Webhooks with provenance & deduplication.
 */
final class ConnectorManager
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function availableProviders(): array
    {
        return [
            'csv_import' => [
                'key' => 'csv_import',
                'name' => 'CSV Structured Importer',
                'mode' => 'file_upload',
                'description' => 'Import dated notes, mood, sleep, workouts, or financial transactions from CSV files.',
            ],
            'json_import' => [
                'key' => 'json_import',
                'name' => 'JSON Universal Importer',
                'mode' => 'file_upload',
                'description' => 'Import structured events, observations, or browser/productivity exports in JSON format.',
            ],
            'xml_health_import' => [
                'key' => 'xml_health_import',
                'name' => 'XML / Apple Health / Health Connect Export',
                'mode' => 'file_upload',
                'description' => 'Import biometric records, workouts, and sleep from Apple Health export.xml or generic XML.',
            ],
            'pdf_document_import' => [
                'key' => 'pdf_document_import',
                'name' => 'PDF Document & Archive Extractor',
                'mode' => 'file_upload',
                'description' => 'Extract readable text streams, metadata, and provenance assertions from PDF documents.',
            ],
            'google_maps_timeline' => [
                'key' => 'google_maps_timeline',
                'name' => 'Google Maps Timeline Export (.json)',
                'mode' => 'file_upload',
                'description' => 'Reconstruct visited places, travel history, and geographic entities from Semantic Location History JSON.',
            ],
            'calendar_ics' => [
                'key' => 'calendar_ics',
                'name' => 'Calendar (.ics / Google Calendar Export)',
                'mode' => 'file_upload',
                'description' => 'Import VEVENT appointments and meetings with attendees and locations.',
            ],
            'incoming_webhook' => [
                'key' => 'incoming_webhook',
                'name' => 'Authenticated Incoming Webhook',
                'mode' => 'webhook',
                'description' => 'Receive real-time events from IFTTT, Home Assistant, Strava/Garmin bridges, or scripts via HMAC/Bearer secret.',
            ],
        ];
    }

    /**
     * Process an uploaded file or webhook payload through a configured connector with full provenance & sync logging.
     */
    public function ingestPayload(
        Journal $journal,
        JournalConnector $connector,
        string $rawContent,
        string $triggerType = 'manual',
        ?string $filename = null,
    ): ConnectorSyncLog {
        $startedAt = now();
        $processed = 0;
        $created = 0;
        $duplicates = 0;
        $failed = 0;
        $errors = [];

        try {
            match ($connector->provider_key) {
                'csv_import' => $this->ingestCsv($journal, $rawContent, $processed, $created, $duplicates, $failed),
                'xml_health_import' => $this->ingestXml($journal, $rawContent, $processed, $created, $duplicates, $failed),
                'pdf_document_import' => $this->ingestPdf($journal, $rawContent, $filename ?? 'document.pdf', $processed, $created, $duplicates),
                'google_maps_timeline' => $this->ingestGoogleMapsTimeline($journal, $rawContent, $processed, $created, $duplicates, $failed),
                'calendar_ics' => $this->ingestCalendarIcs($journal, $rawContent, $processed, $created, $duplicates, $failed),
                default => $this->ingestJson($journal, $rawContent, $processed, $created, $duplicates, $failed),
            };
            $status = $failed > 0 && $created === 0 ? 'failed' : 'completed';
            $summary = sprintf('Processed %d items (%d created, %d duplicates, %d failed).', $processed, $created, $duplicates, $failed);
        } catch (Throwable $e) {
            $status = 'failed';
            $failed++;
            $summary = 'Ingestion error: ' . Str::limit($e->getMessage(), 240);
            $errors[] = $e->getMessage();
        }

        $log = ConnectorSyncLog::query()->create([
            'journal_connector_id' => $connector->id,
            'journal_id' => $journal->id,
            'status' => $status,
            'trigger_type' => $triggerType,
            'items_processed' => $processed,
            'items_created' => $created,
            'items_skipped_duplicate' => $duplicates,
            'items_failed' => $failed,
            'summary' => $summary,
            'error_details' => $errors !== [] ? $errors : null,
            'started_at' => $startedAt,
            'finished_at' => now(),
        ]);

        $connector->update([
            'last_synced_at' => now(),
            'last_status' => $status,
            'last_error' => $errors !== [] ? Str::limit($errors[0], 300) : null,
            'items_imported_total' => $connector->items_imported_total + $created,
        ]);

        return $log;
    }

    private function ingestCsv(Journal $journal, string $raw, int &$processed, int &$created, int &$duplicates, int &$failed): void
    {
        $lines = preg_split('/\r\n|\r|\n/', mb_trim($raw)) ?: [];
        if (count($lines) < 2) {
            return;
        }
        $headers = array_map(static fn(string $h): string => mb_strtolower(mb_trim($h)), str_getcsv(array_shift($lines)));

        foreach ($lines as $line) {
            if (mb_trim($line) === '') {
                continue;
            }
            $processed++;
            $cols = str_getcsv($line);
            $row = [];
            foreach ($headers as $i => $h) {
                $row[$h] = $cols[$i] ?? null;
            }

            $dateRaw = (string) ($row['date'] ?? $row['occurred_at'] ?? $row['timestamp'] ?? '');
            try {
                $dt = Carbon::parse($dateRaw);
            } catch (Throwable) {
                $failed++;
                continue;
            }

            $hash = hash('sha256', 'csv:' . json_encode($row));
            $srId = 'connector:csv:' . mb_substr($hash, 0, 24);
            $existing = $journal->sourceRecords()->where('source_identifier', $srId)->exists();
            if ($existing) {
                $duplicates++;
                continue;
            }

            $sr = new ResolveSourceRecord($journal, 'connector', $srId, $dt, (string) ($row['title'] ?? 'CSV Record'), (string) ($row['notes'] ?? $row['description'] ?? ''))->execute();
            $entry = $this->ensureEntry($journal, $dt);

            if (!empty($row['title']) || !empty($row['event'])) {
                new RecordLifeEvent(
                    journal: $journal,
                    eventType: 'other',
                    name: mb_substr((string) ($row['title'] ?? $row['event']), 0, 190),
                    description: isset($row['notes']) ? (string) $row['notes'] : (isset($row['description']) ? (string) $row['description'] : null),
                    entry: $entry,
                    eventDate: $dt->toDateString(),
                    sourceRecord: $sr,
                )->execute();
            } elseif (!empty($row['notes'])) {
                $rawBody = $entry->richTextNotes !== null ? (string) ($entry->richTextNotes->getRawOriginal('body') ?? '') : '';
                $existingNotes = mb_trim(strip_tags($rawBody));
                $merged = $existingNotes !== '' ? ($existingNotes . "\n\n" . $row['notes']) : (string) $row['notes'];
                $entry->richTextNotes()->updateOrCreate(['field' => 'notes'], ['body' => '<p>' . e($merged) . '</p>']);
                CheckPresenceOfContentInJournalEntry::syncNow($entry);
            }
            $created++;
        }
    }

    private function ingestJson(Journal $journal, string $raw, int &$processed, int &$created, int &$duplicates, int &$failed): void
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $failed++;

            return;
        }

        $items = isset($decoded['items']) && is_array($decoded['items'])
            ? $decoded['items']
            : (array_is_list($decoded) ? $decoded : [$decoded]);

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $processed++;
            $hash = hash('sha256', 'json:' . json_encode($item));
            $srId = 'connector:json:' . mb_substr($hash, 0, 24);
            if ($journal->sourceRecords()->where('source_identifier', $srId)->exists()) {
                $duplicates++;
                continue;
            }

            $dateRaw = (string) ($item['occurred_at'] ?? $item['date'] ?? $item['timestamp'] ?? now()->toIso8601String());
            try {
                $dt = Carbon::parse($dateRaw);
            } catch (Throwable) {
                $dt = now();
            }

            $title = (string) ($item['title'] ?? $item['name'] ?? $item['event'] ?? 'Imported JSON Event');
            $desc = is_string($item['description'] ?? $item['notes'] ?? null) ? (string) ($item['description'] ?? $item['notes']) : json_encode($item);

            $sr = new ResolveSourceRecord($journal, 'connector', $srId, $dt, mb_substr($title, 0, 250), Str::limit((string) $desc, 220))->execute();
            $entry = $this->ensureEntry($journal, $dt);

            new RecordLifeEvent(
                journal: $journal,
                eventType: 'other',
                name: mb_substr($title, 0, 190),
                description: Str::limit((string) $desc, 600),
                entry: $entry,
                eventDate: $dt->toDateString(),
                sourceRecord: $sr,
            )->execute();
            $created++;
        }
    }

    private function ingestXml(Journal $journal, string $raw, int &$processed, int &$created, int &$duplicates, int &$failed): void
    {
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw, SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($prev);

        if ($xml === false) {
            $failed++;

            return;
        }

        // Support Apple Health <Record .../> and generic <item>/<record> nodes
        $records = $xml->xpath('//Record | //record | //item') ?: [];
        foreach (array_slice($records, 0, 1000) as $node) {
            $processed++;
            $attrs = [];
            foreach ($node->attributes() as $k => $v) {
                $attrs[(string) $k] = (string) $v;
            }
            foreach ($node->children() as $ck => $cv) {
                $attrs[(string) $ck] = (string) $cv;
            }

            $hash = hash('sha256', 'xml:' . json_encode($attrs));
            $srId = 'connector:xml:' . mb_substr($hash, 0, 24);
            if ($journal->sourceRecords()->where('source_identifier', $srId)->exists()) {
                $duplicates++;
                continue;
            }

            $dateStr = $attrs['startDate'] ?? $attrs['date'] ?? $attrs['occurred_at'] ?? now()->toIso8601String();
            try {
                $dt = Carbon::parse($dateStr);
            } catch (Throwable) {
                $dt = now();
            }

            $type = $attrs['type'] ?? $attrs['metric_type'] ?? 'xml_record';
            $sr = new ResolveSourceRecord($journal, 'wearable', $srId, $dt, mb_substr($type, 0, 250))->execute();
            $entry = $this->ensureEntry($journal, $dt);

            if (isset($attrs['value']) && is_numeric($attrs['value'])) {
                HealthMetric::query()->create([
                    'journal_id' => $journal->id,
                    'journal_entry_id' => $entry->id,
                    'source_record_id' => $sr->id,
                    'metric_type' => mb_substr(str_replace('HKQuantityTypeIdentifier', '', $type), 0, 48),
                    'value' => (float) $attrs['value'],
                    'unit' => mb_substr((string) ($attrs['unit'] ?? 'unit'), 0, 32),
                    'measured_at' => $dt,
                    'device' => mb_substr((string) ($attrs['sourceName'] ?? 'XML Health Export'), 0, 120),
                    'measurement_kind' => 'measured',
                    'inference_level' => 'observed',
                    'confidence' => 0.95,
                ]);
            }
            $created++;
        }
    }

    private function ingestPdf(Journal $journal, string $rawBytes, string $filename, int &$processed, int &$created, int &$duplicates): void
    {
        $processed = 1;
        $hash = hash('sha256', $rawBytes);
        $srId = 'connector:pdf:' . mb_substr($hash, 0, 24);

        if ($journal->sourceRecords()->where('source_identifier', $srId)->exists()) {
            $duplicates = 1;

            return;
        }

        // Native lightweight PDF text stream extractor (handles uncompressed parenthesized PDF text tokens)
        preg_match_all('/\(([^()\\\\]{3,200})\)/u', $rawBytes, $matches);
        $extractedChunks = [];
        foreach ($matches[1] as $chunk) {
            $clean = preg_replace('/[^\p{L}\p{N}\p{P}\s]/u', '', $chunk) ?? '';
            if (mb_strlen(mb_trim($clean)) >= 3) {
                $extractedChunks[] = mb_trim($clean);
            }
        }
        $extractedText = Str::limit(implode(' ', array_slice($extractedChunks, 0, 120)), 1500);
        if ($extractedText === '') {
            $extractedText = sprintf('Imported PDF document "%s" (SHA-256: %s).', $filename, mb_substr($hash, 0, 16));
        }

        $sr = new ResolveSourceRecord($journal, 'document', $srId, now(), $filename, Str::limit($extractedText, 240))->execute();
        new RecordDataAssertion(
            journal: $journal,
            domain: 'documents',
            attributeKey: 'pdf_document_import',
            value: [
                'filename' => $filename,
                'sha256' => $hash,
                'extracted_text' => $extractedText,
            ],
            assertionKind: 'fact',
            inferenceLevel: 'extracted',
            verificationStatus: 'unverified',
            confidence: 0.85,
            observedAt: now(),
            evidences: [['source' => $sr, 'excerpt' => Str::limit($extractedText, 220)]],
        )->execute();

        $created = 1;
    }

    private function ingestGoogleMapsTimeline(Journal $journal, string $raw, int &$processed, int &$created, int &$duplicates, int &$failed): void
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $failed++;

            return;
        }

        $objects = $decoded['timelineObjects'] ?? $decoded['semanticSegments'] ?? [];
        if (!is_array($objects)) {
            return;
        }

        foreach (array_slice($objects, 0, 800) as $obj) {
            if (!is_array($obj)) {
                continue;
            }
            $visit = $obj['placeVisit'] ?? $obj['visit'] ?? null;
            if (!is_array($visit)) {
                continue;
            }
            $processed++;

            $placeName = (string) ($visit['location']['name'] ?? $visit['location']['address'] ?? $visit['topCandidate']['placeLocation'] ?? 'Visited Location');
            $startTs = (string) ($visit['duration']['startTimestamp'] ?? $obj['startTime'] ?? now()->toIso8601String());

            try {
                $dt = Carbon::parse($startTs);
            } catch (Throwable) {
                $dt = now();
            }

            $srId = 'connector:gmaps:' . mb_substr(hash('sha256', $placeName . ':' . $dt->toIso8601String()), 0, 24);
            if ($journal->sourceRecords()->where('source_identifier', $srId)->exists()) {
                $duplicates++;
                continue;
            }

            $sr = new ResolveSourceRecord($journal, 'gps_location', $srId, $dt, 'Google Maps: ' . $placeName)->execute();
            $placeEntity = new ResolveEntity($journal, 'location', mb_substr($placeName, 0, 150), 'google_maps_timeline')->execute();
            $entry = $this->ensureEntry($journal, $dt);

            new RecordDataAssertion(
                journal: $journal,
                domain: 'places',
                attributeKey: 'place_visit',
                value: ['place' => $placeEntity->canonical_name],
                assertionKind: 'observation',
                inferenceLevel: 'observed',
                verificationStatus: 'verified',
                confidence: 0.95,
                entry: $entry,
                subjectEntity: $placeEntity,
                observedAt: $dt,
                evidences: [['source' => $sr]],
            )->execute();
            $created++;
        }
    }

    private function ingestCalendarIcs(Journal $journal, string $raw, int &$processed, int &$created, int &$duplicates, int &$failed): void
    {
        preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/si', $raw, $matches);
        foreach (array_slice($matches[1], 0, 500) as $block) {
            $processed++;
            preg_match('/SUMMARY[^:]*:(.*)/i', $block, $mSum);
            preg_match('/DTSTART[^:]*:(.*)/i', $block, $mStart);
            preg_match('/UID[^:]*:(.*)/i', $block, $mUid);
            preg_match('/LOCATION[^:]*:(.*)/i', $block, $mLoc);

            $summary = mb_trim($mSum[1] ?? 'Calendar Event');
            $startRaw = mb_trim($mStart[1] ?? '');
            $uid = mb_trim($mUid[1] ?? hash('sha256', $block));

            try {
                $dt = Carbon::parse($startRaw);
            } catch (Throwable) {
                $failed++;
                continue;
            }

            $srId = 'connector:ics:' . mb_substr(hash('sha256', $uid), 0, 24);
            if ($journal->sourceRecords()->where('source_identifier', $srId)->exists()) {
                $duplicates++;
                continue;
            }

            $sr = new ResolveSourceRecord($journal, 'calendar', $srId, $dt, $summary)->execute();
            $entry = $this->ensureEntry($journal, $dt);
            $locations = isset($mLoc[1]) && mb_trim($mLoc[1]) !== '' ? [mb_trim($mLoc[1])] : [];

            new RecordLifeEvent(
                journal: $journal,
                eventType: 'meeting',
                name: mb_substr($summary, 0, 190),
                entry: $entry,
                eventDate: $dt->toDateString(),
                status: $dt->isPast() ? 'actual' : 'planned',
                sourceRecord: $sr,
                locations: $locations,
            )->execute();
            $created++;
        }
    }

    private function ensureEntry(Journal $journal, Carbon $dt): JournalEntry
    {
        return JournalEntry::query()->firstOrCreate([
            'journal_id' => $journal->id,
            'year' => (int) $dt->format('Y'),
            'month' => (int) $dt->format('n'),
            'day' => (int) $dt->format('j'),
        ], [
            'has_content' => true,
        ]);
    }
}
