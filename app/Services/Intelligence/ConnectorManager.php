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
use App\Models\JournalPerson;
use App\Models\MobileEvidenceItem;
use App\Models\RawEvidence;
use App\Services\MobileAgent\DailyLifeSynthesizer;
use Carbon\Carbon;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;
use ZipArchive;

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
            'whatsapp_zip' => [
                'key' => 'whatsapp_zip',
                'name' => 'WhatsApp Chat Export (.zip / .txt)',
                'mode' => 'file_upload',
                'description' => 'Import exported WhatsApp chats (.zip or .txt) into immutable Raw Evidence with SHA-256 deduplication and optional AI diary synthesis.',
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
     *
     * @param  array<string, mixed>  $options
     */
    public function ingestPayload(
        Journal $journal,
        JournalConnector $connector,
        string $rawContent,
        string $triggerType = 'manual',
        ?string $filename = null,
        array $options = [],
    ): ConnectorSyncLog {
        $startedAt = now();
        $processed = 0;
        $created = 0;
        $duplicates = 0;
        $failed = 0;
        $errors = [];
        $extraNote = '';

        try {
            match ($connector->provider_key) {
                'csv_import' => $this->ingestCsv($journal, $rawContent, $processed, $created, $duplicates, $failed),
                'xml_health_import' => $this->ingestXml($journal, $rawContent, $processed, $created, $duplicates, $failed),
                'pdf_document_import' => $this->ingestPdf($journal, $rawContent, $filename ?? 'document.pdf', $processed, $created, $duplicates),
                'google_maps_timeline' => $this->ingestGoogleMapsTimeline($journal, $rawContent, $processed, $created, $duplicates, $failed),
                'calendar_ics' => $this->ingestCalendarIcs($journal, $rawContent, $processed, $created, $duplicates, $failed),
                'whatsapp_zip' => $extraNote = $this->ingestWhatsAppExport($journal, $rawContent, $filename ?? 'whatsapp-export.zip', $options, $processed, $created, $duplicates, $failed),
                default => $this->ingestJson($journal, $rawContent, $processed, $created, $duplicates, $failed),
            };
            $status = $failed > 0 && $created === 0 ? 'failed' : 'completed';
            $summary = (string) __('Processed :processed items (:created created, :duplicates duplicates, :failed failed).', [
                'processed' => $processed,
                'created' => $created,
                'duplicates' => $duplicates,
                'failed' => $failed,
            ]);
            if ($extraNote !== '') {
                $summary .= ' ' . $extraNote;
            }
        } catch (Throwable $e) {
            $status = 'failed';
            $failed++;
            $summary = (string) __('Ingestion error: :message', ['message' => Str::limit($e->getMessage(), 240)]);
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

    /**
     * Import WhatsApp exported .zip archives (or plain .txt chats) into immutable RawEvidence
     * grouped per (chat, YYYY-MM-DD), resolving contacts into JournalPerson and optionally
     * queueing MobileEvidenceItem + synthesizing up to 7 recent dates into Review Inbox drafts.
     *
     * @param  array<string, mixed>  $options
     */
    private function ingestWhatsAppExport(
        Journal $journal,
        string $rawBytes,
        string $filename,
        array $options,
        int &$processed,
        int &$created,
        int &$duplicates,
        int &$failed,
    ): string {
        $queueAi = !empty($options['queue_ai_synthesis']);
        $chatFiles = [];
        $mediaFiles = [];

        $isZip = str_starts_with($rawBytes, "PK\x03\x04") || str_ends_with(mb_strtolower($filename), '.zip');
        if ($isZip) {
            if (!class_exists(ZipArchive::class)) {
                $failed++;

                return (string) __('ZipArchive PHP extension is not available.');
            }

            $tmpPath = tempnam(sys_get_temp_dir(), 'jos_wa_');
            if ($tmpPath === false) {
                $failed++;

                return (string) __('Could not create temporary file to extract ZIP archive.');
            }

            try {
                file_put_contents($tmpPath, $rawBytes);
                $zip = new ZipArchive();
                if ($zip->open($tmpPath) !== true) {
                    $failed++;

                    return (string) __('Invalid or corrupted WhatsApp ZIP archive.');
                }

                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = (string) $zip->getNameIndex($i);
                    if ($entryName === '' || str_ends_with($entryName, '/') || str_contains($entryName, '__MACOSX/')) {
                        continue;
                    }
                    $baseName = basename($entryName);
                    if (str_ends_with(mb_strtolower($baseName), '.txt')) {
                        $content = $zip->getFromIndex($i);
                        if (is_string($content) && mb_trim($content) !== '') {
                            $chatName = preg_replace('/^WhatsApp Chat (?:with|con)\s+/iu', '', pathinfo($baseName, PATHINFO_FILENAME)) ?? pathinfo($baseName, PATHINFO_FILENAME);
                            if (in_array(mb_strtolower(mb_trim($chatName)), ['_chat', 'chat'], true)) {
                                $chatName = preg_replace('/^WhatsApp Chat (?:with|con)\s+/iu', '', pathinfo($filename, PATHINFO_FILENAME)) ?? 'WhatsApp Chat';
                            }
                            $chatFiles[] = ['name' => mb_trim($chatName) ?: 'WhatsApp Chat', 'content' => $content];
                        }
                    } else {
                        $mediaFiles[] = $baseName;
                    }
                }
                $zip->close();
            } finally {
                @unlink($tmpPath);
            }
        } else {
            $chatName = preg_replace('/^WhatsApp Chat (?:with|con)\s+/iu', '', pathinfo($filename, PATHINFO_FILENAME)) ?? 'WhatsApp Chat';
            $chatFiles[] = ['name' => mb_trim($chatName) ?: 'WhatsApp Chat', 'content' => $rawBytes];
        }

        if ($chatFiles === []) {
            $failed++;

            return (string) __('No readable .txt chat transcripts found in the uploaded file.');
        }

        $ownerSelfNames = (new TimelineHeadlineService())->ownerSelfNames($journal);
        $importedDates = [];

        foreach ($chatFiles as $chat) {
            $grouped = $this->parseWhatsAppMessagesByDay($chat['content']);
            foreach ($grouped as $dateStr => $messages) {
                if ($messages === []) {
                    continue;
                }
                $processed++;

                $lines = [];
                $senders = [];
                foreach ($messages as $m) {
                    $lines[] = sprintf('[%s] %s: %s', $m['time'], $m['sender'], $m['text']);
                    if ($m['sender'] !== '') {
                        $senders[$m['sender']] = true;
                    }
                }
                $transcript = implode("\n", $lines);
                $chatSlug = Str::slug($chat['name']) ?: 'chat';
                $sourceId = 'whatsapp_zip:' . $chatSlug . ':' . $dateStr;
                $sha256 = RawEvidence::computeSha256('whatsapp', $sourceId, $dateStr, $transcript);

                $exists = RawEvidence::query()
                    ->where('journal_id', $journal->id)
                    ->where('sha256', $sha256)
                    ->exists();

                if ($exists) {
                    $duplicates++;
                    continue;
                }

                $firstDt = Carbon::parse($dateStr . ' ' . ($messages[0]['time'] ?? '12:00'));

                RawEvidence::query()->create([
                    'journal_id' => $journal->id,
                    'entry_date' => $dateStr,
                    'source_type' => 'whatsapp',
                    'source_identifier' => $sourceId,
                    'sha256' => $sha256,
                    'raw_excerpt_or_transcript' => $transcript,
                    'metadata_json' => [
                        'chat' => $chat['name'],
                        'senders' => array_keys($senders),
                        'message_count' => count($messages),
                        'filename' => $filename,
                        'media_files' => $mediaFiles !== [] ? array_slice($mediaFiles, 0, 50) : [],
                    ],
                ]);

                $sourceRecord = new ResolveSourceRecord(
                    $journal,
                    'whatsapp',
                    $sourceId,
                    $firstDt,
                    mb_substr('WhatsApp: ' . $chat['name'] . ' (' . $dateStr . ')', 0, 250),
                    Str::limit($transcript, 240),
                )->execute();

                foreach (array_keys($senders) as $senderName) {
                    $norm = JournalPerson::normalizeName($senderName);
                    if ($norm === '' || in_array($norm, $ownerSelfNames, true) || preg_match('/^\+?\d[\d\s\-]{6,}$/', $senderName) === 1) {
                        continue;
                    }
                    JournalPerson::query()->firstOrCreate([
                        'journal_id' => $journal->id,
                        'normalized_name' => $norm,
                    ], [
                        'name' => mb_substr(mb_trim($senderName), 0, 120),
                    ]);
                }

                if ($queueAi) {
                    $eventId = 'wa_zip_' . mb_substr($sha256, 0, 32);
                    $evExists = MobileEvidenceItem::query()
                        ->where('journal_id', $journal->id)
                        ->where('event_id', $eventId)
                        ->exists();
                    if (!$evExists) {
                        MobileEvidenceItem::query()->create([
                            'journal_id' => $journal->id,
                            'source_record_id' => $sourceRecord->id,
                            'event_id' => $eventId,
                            'schema_version' => MobileEvidenceItem::SCHEMA_VERSION,
                            'collector_id' => 'whatsapp_messages',
                            'source_type' => 'whatsapp',
                            'source_id' => $sourceId,
                            'acquisition_method' => 'import',
                            'completeness_level' => 'complete',
                            'source_timestamp' => $firstDt,
                            'occurred_at' => $firstDt,
                            'recorded_at' => now(),
                            'received_at' => now(),
                            'content_hash' => $sha256,
                            'inference_level' => 'observed',
                            'verification_status' => 'unverified',
                            'processing_status' => 'pending',
                            'payload' => [
                                'sender' => $chat['name'],
                                'chat' => $chat['name'],
                                'text' => Str::limit($transcript, 1500),
                                'message_count' => count($messages),
                                'origin' => 'whatsapp_zip_import',
                            ],
                        ]);
                    }
                }

                $importedDates[$dateStr] = true;
                $created++;
            }
        }

        if ($queueAi && $importedDates !== []) {
            $dates = array_keys($importedDates);
            rsort($dates);
            $synthesizer = app(DailyLifeSynthesizer::class);
            $synthesizedCount = 0;
            foreach (array_slice($dates, 0, 7) as $d) {
                try {
                    $synthesizer->synthesizeDate($journal, $d, forceAutoApply: false, userId: $journal->user_id);
                    $synthesizedCount++;
                } catch (Throwable) {
                    // Leave evidence queued for Review Inbox / external LLM agent
                }
            }

            return (string) __('AI drafts queued for :synth recent day(s) in Review Inbox (:total days stored in Raw Evidence).', [
                'synth' => $synthesizedCount,
                'total' => count($dates),
            ]);
        }

        return $importedDates !== []
            ? (string) __('Stored across :total day(s) in Raw Evidence (ready for AI/LLM analysis).', ['total' => count($importedDates)])
            : '';
    }

    /**
     * Parse Italian/international WhatsApp chat text into day-grouped messages (`YYYY-MM-DD`).
     *
     * @return array<string, array<int, array{time: string, sender: string, text: string}>>
     */
    private function parseWhatsAppMessagesByDay(string $text): array
    {
        $clean = str_replace(["\u{200E}", "\u{200F}", "\u{FEFF}"], '', $text);
        $lines = preg_split('/\r\n|\r|\n/', $clean) ?: [];

        $grouped = [];
        $currentDate = null;
        $currentIdx = null;

        $patterns = [
            // [DD/MM/YY, HH:MM:SS] Sender: Message  OR  [DD/MM/YYYY, HH:MM] Sender: Message
            '/^\[(\d{1,2})[\/\.-](\d{1,2})[\/\.-](\d{2,4}),?\s+(\d{1,2}:\d{2})(?::\d{2})?\s*([APap][Mm])?\]\s+([^:]+):\s*(.*)$/u',
            // DD/MM/YY, HH:MM - Sender: Message  OR  DD/MM/YYYY, HH:MM - Sender: Message
            '/^(\d{1,2})[\/\.-](\d{1,2})[\/\.-](\d{2,4}),?\s+(\d{1,2}:\d{2})(?::\d{2})?\s*([APap][Mm])?\s*[-–]\s*([^:]+):\s*(.*)$/u',
        ];

        $skipRegex = '/(end-to-end encrypted|crittografat[ia] end-to-end|media omitted|file multimediale omesso|<media omessi>|this message was deleted|questo messaggio è stato eliminato)/iu';

        foreach ($lines as $rawLine) {
            $line = mb_trim($rawLine);
            if ($line === '') {
                continue;
            }

            $matched = null;
            foreach ($patterns as $pat) {
                if (preg_match($pat, $line, $m) === 1) {
                    $matched = $m;
                    break;
                }
            }

            if ($matched !== null) {
                $p1 = (int) $matched[1];
                $p2 = (int) $matched[2];
                $yr = (int) $matched[3];
                if ($yr < 100) {
                    $yr += 2000;
                }
                $timeStr = $matched[4];
                $ampm = mb_strtoupper(mb_trim($matched[5]));
                $sender = mb_trim($matched[6]);
                $body = mb_trim($matched[7]);

                if ($ampm !== '') {
                    // US M/D/Y format
                    $month = $p1;
                    $day = $p2;
                    try {
                        $timeStr = Carbon::createFromFormat('g:i A', $timeStr . ' ' . $ampm)->format('H:i');
                    } catch (Throwable) {
                        $timeStr = '12:00';
                    }
                } else {
                    // Italian/EU D/M/Y format (fallback swap only if second part > 12)
                    if ($p2 > 12 && $p1 <= 12) {
                        $month = $p1;
                        $day = $p2;
                    } else {
                        $day = $p1;
                        $month = $p2;
                    }
                }

                if (!checkdate($month, $day, $yr)) {
                    $currentDate = null;
                    $currentIdx = null;
                    continue;
                }

                if ($body === '' || preg_match($skipRegex, $body) === 1) {
                    $currentDate = null;
                    $currentIdx = null;
                    continue;
                }

                $dateStr = sprintf('%04d-%02d-%02d', $yr, $month, $day);
                $grouped[$dateStr][] = [
                    'time' => mb_strlen($timeStr) === 4 ? ('0' . $timeStr) : $timeStr,
                    'sender' => $sender,
                    'text' => $body,
                ];
                $currentDate = $dateStr;
                $currentIdx = count($grouped[$dateStr]) - 1;
            } elseif ($currentDate !== null && $currentIdx !== null && preg_match('/^\[\d{1,2}[\/\.-]\d{1,2}/', $line) !== 1) {
                $grouped[$currentDate][$currentIdx]['text'] .= ' ' . $line;
            }
        }

        ksort($grouped);

        return $grouped;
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
