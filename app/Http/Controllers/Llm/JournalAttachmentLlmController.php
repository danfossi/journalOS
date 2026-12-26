<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\Intelligence\StoreJournalAttachment;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalEntry;
use App\Models\LifeEvent;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class JournalAttachmentLlmController extends Controller
{
    public const int MAX_BYTES = 26214400; // 25 MiB

    public function index(Request $request, string $accessKey): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'sha256' => ['nullable', 'string', 'max:64'],
            'mime_type' => ['nullable', 'string', 'max:120'],
            'life_event_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $limit = (int) ($validated['limit'] ?? 50);
        $page = (int) ($validated['page'] ?? 1);

        $query = JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->with('entry:id,year,month,day')
            ->orderByDesc('taken_at')
            ->orderByDesc('id');

        if (!empty($validated['sha256'])) {
            $query->where('sha256', mb_strtolower(mb_trim($validated['sha256'])));
        }

        if (!empty($validated['mime_type'])) {
            $mimePrefix = mb_strtolower(mb_trim($validated['mime_type']));
            $query->whereRaw('LOWER(mime_type) LIKE ?', [$mimePrefix . '%']);
        }

        if (isset($validated['life_event_id'])) {
            $query->where('life_event_id', (int) $validated['life_event_id']);
        }

        if (!empty($validated['q'])) {
            $term = '%' . mb_trim($validated['q']) . '%';
            $query->where(static function ($sub) use ($term): void {
                $sub->where('original_filename', 'like', $term)
                    ->orWhere('caption', 'like', $term)
                    ->orWhere('source_reference', 'like', $term);
            });
        }

        if (!empty($validated['date'])) {
            $d = $validated['date'];
            [$yy, $mm, $dd] = array_map('intval', explode('-', $d));
            $query->where(static function ($sub) use ($d, $yy, $mm, $dd): void {
                $sub->whereDate('taken_at', $d)
                    ->orWhereHas('entry', static function ($eq) use ($yy, $mm, $dd): void {
                        $eq->where('year', $yy)->where('month', $mm)->where('day', $dd);
                    });
            });
        } else {
            if (!empty($validated['from'])) {
                $fromStr = $validated['from'];
                $fromInt = (int) str_replace('-', '', $fromStr);
                $query->where(static function ($sub) use ($fromStr, $fromInt): void {
                    $sub->whereDate('taken_at', '>=', $fromStr)
                        ->orWhereHas('entry', static function ($eq) use ($fromInt): void {
                            $eq->whereRaw('(year * 10000 + month * 100 + day) >= ?', [$fromInt]);
                        });
                });
            }
            if (!empty($validated['to'])) {
                $toStr = $validated['to'];
                $toInt = (int) str_replace('-', '', $toStr);
                $query->where(static function ($sub) use ($toStr, $toInt): void {
                    $sub->whereDate('taken_at', '<=', $toStr)
                        ->orWhereHas('entry', static function ($eq) use ($toInt): void {
                            $eq->whereRaw('(year * 10000 + month * 100 + day) <= ?', [$toInt]);
                        });
                });
            }
        }

        $total = (clone $query)->count();
        $rows = $query->forPage($page, $limit)->get();

        return response()->json([
            'data' => $rows->map(fn(JournalAttachment $att): array => self::serialize($att, $accessKey))->values()->all(),
            'meta' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'has_more' => ($page * $limit) < $total,
            ],
        ]);
    }

    public function show(Request $request, string $accessKey, int $attachment): StreamedResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($attachment);

        if (!Storage::disk($record->disk)->exists($record->storage_path)) {
            abort(404);
        }

        return Storage::disk($record->disk)->response(
            $record->storage_path,
            $record->original_filename,
            ['Content-Type' => $record->mime_type],
        );
    }

    public function store(Request $request, string $accessKey): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'file' => ['required_without:content_base64', 'nullable', 'file', 'max:25600'],
            'content_base64' => ['required_without:file', 'nullable', 'string'],
            'filename' => ['required_with:content_base64', 'nullable', 'string', 'max:255'],
            'mime_type' => ['nullable', 'string', 'max:120'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'journal_entry_id' => ['nullable', 'integer'],
            'life_event_id' => ['nullable', 'integer'],
            'caption' => ['nullable', 'string', 'max:1000'],
            'taken_at' => ['nullable', 'date'],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'metadata' => ['nullable', 'array'],
        ]);

        $takenAt = null;
        if (!empty($validated['taken_at'])) {
            try {
                $takenAt = Carbon::parse((string) $validated['taken_at']);
            } catch (Throwable) {
                return response()->json(['message' => 'Invalid taken_at timestamp.'], 422);
            }
        }

        $targetDateStr = $validated['date'] ?? $takenAt?->toDateString();
        if (!$journal->can_edit_past && $targetDateStr !== null) {
            if (Date::parse($targetDateStr)->lt(Date::today()->subDays(7))) {
                return response()->json([
                    'message' => 'This journal does not allow editing entries older than 7 days.',
                ], 403);
            }
        }

        if ($request->hasFile('file')) {
            $uploaded = $request->file('file');
            $rawBytes = (string) file_get_contents($uploaded->getRealPath());
            $filename = $uploaded->getClientOriginalName();
            $mimeType = $validated['mime_type'] ?? ($uploaded->getMimeType() ?: 'application/octet-stream');
        } else {
            $decoded = base64_decode((string) $validated['content_base64'], true);
            if ($decoded === false || $decoded === '') {
                return response()->json(['message' => 'Invalid or empty content_base64 payload.'], 422);
            }
            if (mb_strlen($decoded, '8bit') > self::MAX_BYTES) {
                return response()->json(['message' => 'Attachment exceeds 25 MiB limit.'], 422);
            }
            $rawBytes = $decoded;
            $filename = (string) $validated['filename'];
            $mimeType = $validated['mime_type'] ?? self::detectMimeType($rawBytes);
        }

        $result = self::storeIdempotent(
            journal: $journal,
            rawBytes: $rawBytes,
            filename: $filename,
            mimeType: $mimeType,
            date: $validated['date'] ?? null,
            journalEntryId: isset($validated['journal_entry_id']) ? (int) $validated['journal_entry_id'] : null,
            lifeEventId: isset($validated['life_event_id']) ? (int) $validated['life_event_id'] : null,
            caption: $validated['caption'] ?? null,
            takenAt: $takenAt,
            sourceReference: $validated['source_reference'] ?? null,
            metadata: isset($validated['metadata']) && is_array($validated['metadata']) ? $validated['metadata'] : null,
        );

        $attachment = $result['attachment']->loadMissing('entry:id,year,month,day');

        return response()->json([
            'created' => $result['created'] ? 1 : 0,
            'deduplicated' => $result['created'] ? 0 : 1,
            'data' => self::serialize($attachment, $accessKey),
        ], $result['created'] ? 201 : 200);
    }

    /**
     * Store an attachment idempotently using SHA-256 checksum deduplication.
     *
     * @param  array<string, mixed>|null  $metadata
     * @return array{attachment: JournalAttachment, created: bool}
     */
    public static function storeIdempotent(
        Journal $journal,
        string $rawBytes,
        string $filename,
        string $mimeType,
        ?string $date = null,
        ?int $journalEntryId = null,
        ?int $lifeEventId = null,
        ?string $caption = null,
        ?Carbon $takenAt = null,
        ?string $sourceReference = null,
        ?array $metadata = null,
    ): array {
        $entry = null;
        if ($journalEntryId !== null) {
            $entry = JournalEntry::query()->where('journal_id', $journal->id)->find($journalEntryId);
        } elseif ($date !== null) {
            [$yy, $mm, $dd] = array_map('intval', explode('-', $date));
            $entry = JournalEntry::query()->firstOrCreate([
                'journal_id' => $journal->id,
                'year' => $yy,
                'month' => $mm,
                'day' => $dd,
            ], [
                'has_content' => true,
            ]);
        }

        $lifeEvent = $lifeEventId !== null
            ? LifeEvent::query()->where('journal_id', $journal->id)->find($lifeEventId)
            : null;

        $sha256 = hash('sha256', $rawBytes);
        $existing = JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->where('sha256', $sha256)
            ->first();

        if ($existing !== null) {
            $updates = [];
            if ($existing->journal_entry_id === null && $entry !== null) {
                $updates['journal_entry_id'] = $entry->id;
            }
            if ($existing->life_event_id === null && $lifeEvent !== null) {
                $updates['life_event_id'] = $lifeEvent->id;
            }
            if (($existing->caption === null || $existing->caption === '') && $caption !== null && mb_trim($caption) !== '') {
                $updates['caption'] = $caption;
            }
            if ($existing->taken_at === null && $takenAt !== null) {
                $updates['taken_at'] = $takenAt;
            }
            if (($existing->source_reference === null || $existing->source_reference === '') && $sourceReference !== null && mb_trim($sourceReference) !== '') {
                $updates['source_reference'] = $sourceReference;
            }
            if ($metadata !== null && $metadata !== []) {
                $mergedMeta = array_merge(is_array($existing->metadata) ? $existing->metadata : [], $metadata);
                $updates['metadata'] = $mergedMeta;
            }
            if ($updates !== []) {
                $existing->update($updates);
            }

            return ['attachment' => $existing->fresh() ?? $existing, 'created' => false];
        }

        $created = new StoreJournalAttachment(
            journal: $journal,
            fileOrBinary: $rawBytes,
            filename: $filename,
            mimeType: $mimeType,
            entry: $entry,
            lifeEvent: $lifeEvent,
            caption: $caption,
            takenAt: $takenAt,
            sourceReference: $sourceReference,
            metadata: $metadata,
        )->execute();

        return ['attachment' => $created, 'created' => true];
    }

    public static function detectMimeType(string $rawBytes): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = finfo_buffer($finfo, $rawBytes);
                finfo_close($finfo);
                if (is_string($detected) && $detected !== '') {
                    return $detected;
                }
            }
        }

        return 'application/octet-stream';
    }

    /**
     * @return array<string, mixed>
     */
    public static function serialize(JournalAttachment $att, string $accessKey): array
    {
        $entryDate = $att->entry !== null
            ? sprintf('%04d-%02d-%02d', $att->entry->year, $att->entry->month, $att->entry->day)
            : $att->taken_at?->toDateString();

        return [
            'id' => $att->id,
            'date' => $entryDate,
            'journal_entry_id' => $att->journal_entry_id,
            'life_event_id' => $att->life_event_id,
            'original_filename' => $att->original_filename,
            'mime_type' => $att->mime_type,
            'size_bytes' => $att->size_bytes,
            'sha256' => $att->sha256,
            'caption' => $att->caption,
            'taken_at' => $att->taken_at?->toIso8601String(),
            'source_reference' => $att->source_reference,
            'metadata' => $att->metadata,
            'download_url' => route('llm.journal.attachments.show', [
                'accessKey' => $accessKey,
                'attachment' => $att->id,
            ]),
            'created_at' => $att->created_at->toIso8601String(),
        ];
    }
}
