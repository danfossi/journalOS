<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\MobileAgent\V1;

use App\Actions\Intelligence\ResolveSourceRecord;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalEntry;
use App\Models\MobileDevice;
use App\Models\MobileMediaUpload;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class MobileMediaController extends Controller
{
    /**
     * Single-shot multipart upload for photos, videos, documents, or audio files.
     */
    public function uploadDirect(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        if (!$device->isCollectorEnabled('personal_media')) {
            return response()->json([
                'error' => [
                    'code' => 'COLLECTOR_DISABLED',
                    'message' => 'personal_media collector is disabled for this device.',
                ],
            ], 403);
        }

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:51200'],
            'thumbnail' => ['nullable', 'file', 'max:5120'],
            'media_kind' => ['nullable', 'string', 'in:photo,video,document,audio'],
            'upload_uid' => ['nullable', 'string', 'max:128'],
            'sha256_checksum' => ['nullable', 'string', 'size:64'],
            'caption' => ['nullable', 'string', 'max:500'],
            'occurred_at' => ['nullable', 'string'],
            'metadata' => ['nullable', 'array'],
        ]);

        $uploadUid = $validated['upload_uid'] ?? ('mob-media-' . Str::uuid()->toString());
        $existing = MobileMediaUpload::query()
            ->where('journal_id', $journal->id)
            ->where('upload_uid', $uploadUid)
            ->first();

        if ($existing !== null && $existing->status === 'completed') {
            return response()->json([
                'data' => [
                    'upload' => $existing,
                    'duplicate' => true,
                ],
            ]);
        }

        $file = $request->file('file');
        $bytes = file_get_contents($file->getRealPath());
        $rawBytes = is_string($bytes) ? $bytes : '';
        $actualHash = hash('sha256', $rawBytes);

        if (isset($validated['sha256_checksum']) && !hash_equals(mb_strtolower($validated['sha256_checksum']), $actualHash)) {
            return response()->json([
                'error' => [
                    'code' => 'CHECKSUM_MISMATCH',
                    'message' => 'Uploaded file SHA-256 checksum does not match declared sha256_checksum.',
                ],
            ], 422);
        }

        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $file->getClientOriginalName()) ?: 'media.bin';
        $storagePath = sprintf('attachments/journal-%d/mobile/%s-%s', $journal->id, now()->format('Ymd-His'), $safeName);
        Storage::disk('local')->put($storagePath, $rawBytes);

        $thumbPath = null;
        if ($request->hasFile('thumbnail')) {
            $thumb = $request->file('thumbnail');
            $thumbPath = sprintf('attachments/journal-%d/mobile/thumbs/%s-thumb.jpg', $journal->id, $uploadUid);
            Storage::disk('local')->put($thumbPath, (string) file_get_contents($thumb->getRealPath()));
        }

        $occurredAt = $this->parseDate($validated['occurred_at'] ?? null);
        $entry = $occurredAt !== null && $occurredAt->toDateString() <= now()->toDateString()
            ? JournalEntry::query()->firstOrCreate([
                'journal_id' => $journal->id,
                'year' => (int) $occurredAt->format('Y'),
                'month' => (int) $occurredAt->format('n'),
                'day' => (int) $occurredAt->format('j'),
            ], ['has_content' => true])
            : null;

        $sourceRecord = new ResolveSourceRecord(
            journal: $journal,
            sourceType: 'photo',
            sourceIdentifier: 'mobile:media:' . $uploadUid,
            sourceTimestamp: $occurredAt,
            title: $file->getClientOriginalName(),
            excerpt: $validated['caption'] ?? null,
            metadata: array_merge($validated['metadata'] ?? [], [
                'device_uid' => $device->device_uid,
                'sha256' => $actualHash,
            ]),
        )->execute();

        $attachment = JournalAttachment::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry?->id,
            'source_record_id' => $sourceRecord->id,
            'disk' => 'local',
            'storage_path' => $storagePath,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size_bytes' => mb_strlen($rawBytes, '8bit'),
            'sha256' => $actualHash,
            'caption' => $validated['caption'] ?? null,
            'taken_at' => $occurredAt,
            'source_reference' => 'mobile:' . $device->device_uid,
            'metadata' => array_merge($validated['metadata'] ?? [], [
                'thumbnail_path' => $thumbPath,
                'media_kind' => $validated['media_kind'] ?? 'photo',
            ]),
        ]);

        $upload = MobileMediaUpload::query()->updateOrCreate([
            'upload_uid' => $uploadUid,
        ], [
            'journal_id' => $journal->id,
            'mobile_device_id' => $device->id,
            'media_kind' => $validated['media_kind'] ?? 'photo',
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $attachment->mime_type,
            'expected_size_bytes' => $attachment->size_bytes,
            'received_size_bytes' => $attachment->size_bytes,
            'sha256_checksum' => $actualHash,
            'chunk_count' => 1,
            'received_chunks' => [0],
            'staging_path' => $storagePath,
            'thumbnail_path' => $thumbPath,
            'status' => 'completed',
            'journal_attachment_id' => $attachment->id,
            'occurred_at' => $occurredAt,
            'metadata' => $validated['metadata'] ?? null,
        ]);

        return response()->json([
            'data' => [
                'upload' => $upload,
                'attachment_id' => $attachment->id,
                'source_record_id' => $sourceRecord->id,
                'duplicate' => false,
            ],
        ], 201);
    }

    /**
     * Initiate a resumable multi-chunk upload session (supports interrupted upload recovery).
     */
    public function initiateChunked(Request $request): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'upload_uid' => ['nullable', 'string', 'min:4', 'max:128'],
            'media_kind' => ['required', 'string', 'in:photo,video,document,audio'],
            'original_filename' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'string', 'max:120'],
            'expected_size_bytes' => ['required', 'integer', 'min:1', 'max:104857600'],
            'sha256_checksum' => ['required', 'string', 'size:64'],
            'chunk_count' => ['required', 'integer', 'min:1', 'max:200'],
            'occurred_at' => ['nullable', 'string'],
            'metadata' => ['nullable', 'array'],
        ]);

        $uid = $validated['upload_uid'] ?? ('mob-chunk-' . Str::uuid()->toString());
        $existing = MobileMediaUpload::query()
            ->where('journal_id', $journal->id)
            ->where('upload_uid', $uid)
            ->first();

        if ($existing !== null) {
            return response()->json(['data' => $this->serializeUpload($existing)]);
        }

        $upload = MobileMediaUpload::query()->create([
            'journal_id' => $journal->id,
            'mobile_device_id' => $device->id,
            'upload_uid' => $uid,
            'media_kind' => $validated['media_kind'],
            'original_filename' => $validated['original_filename'],
            'mime_type' => $validated['mime_type'],
            'expected_size_bytes' => (int) $validated['expected_size_bytes'],
            'received_size_bytes' => 0,
            'sha256_checksum' => mb_strtolower($validated['sha256_checksum']),
            'chunk_count' => (int) $validated['chunk_count'],
            'received_chunks' => [],
            'staging_path' => sprintf('mobile_staging/journal-%d/%s', $journal->id, $uid),
            'status' => 'initiated',
            'occurred_at' => $this->parseDate($validated['occurred_at'] ?? null),
            'metadata' => $validated['metadata'] ?? null,
        ]);

        return response()->json(['data' => $this->serializeUpload($upload)], 201);
    }

    public function uploadChunk(Request $request, string $uploadUid): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $upload = MobileMediaUpload::query()
            ->where('journal_id', $journal->id)
            ->where('mobile_device_id', $device->id)
            ->where('upload_uid', $uploadUid)
            ->firstOrFail();

        if ($upload->status === 'completed') {
            return response()->json(['data' => $this->serializeUpload($upload)]);
        }

        $validated = $request->validate([
            'chunk_index' => ['required', 'integer', 'min:0', 'max:' . max(0, $upload->chunk_count - 1)],
            'chunk' => ['required', 'file', 'max:5120'],
        ]);

        $idx = (int) $validated['chunk_index'];
        $chunkBytes = (string) file_get_contents($request->file('chunk')->getRealPath());
        $chunkPath = sprintf('%s/part-%05d.bin', $upload->staging_path, $idx);
        Storage::disk('local')->put($chunkPath, $chunkBytes);

        $received = is_array($upload->received_chunks) ? $upload->received_chunks : [];
        if (!in_array($idx, $received, true)) {
            $received[] = $idx;
            sort($received);
            $upload->received_size_bytes += mb_strlen($chunkBytes, '8bit');
        }
        $upload->received_chunks = $received;
        $upload->status = 'uploading';
        $upload->save();

        return response()->json(['data' => $this->serializeUpload($upload)]);
    }

    public function showStatus(Request $request, string $uploadUid): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $upload = MobileMediaUpload::query()
            ->where('journal_id', $journal->id)
            ->where('mobile_device_id', $device->id)
            ->where('upload_uid', $uploadUid)
            ->firstOrFail();

        return response()->json(['data' => $this->serializeUpload($upload)]);
    }

    public function completeChunked(Request $request, string $uploadUid): JsonResponse
    {
        /** @var MobileDevice $device */
        $device = $request->attributes->get('mobile_device');
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $upload = MobileMediaUpload::query()
            ->where('journal_id', $journal->id)
            ->where('mobile_device_id', $device->id)
            ->where('upload_uid', $uploadUid)
            ->firstOrFail();

        if ($upload->status === 'completed') {
            return response()->json(['data' => $this->serializeUpload($upload)]);
        }

        $received = is_array($upload->received_chunks) ? $upload->received_chunks : [];
        if (count($received) < $upload->chunk_count) {
            $missing = array_values(array_diff(range(0, $upload->chunk_count - 1), $received));

            return response()->json([
                'error' => [
                    'code' => 'INCOMPLETE_CHUNKS',
                    'message' => 'Cannot finalize upload before all chunks are received.',
                    'missing_chunks' => $missing,
                ],
            ], 422);
        }

        $disk = Storage::disk('local');
        $assembled = '';
        for ($i = 0; $i < $upload->chunk_count; $i++) {
            $chunkPath = sprintf('%s/part-%05d.bin', $upload->staging_path, $i);
            $assembled .= (string) $disk->get($chunkPath);
        }

        $actualHash = hash('sha256', $assembled);
        if ($upload->sha256_checksum !== null && !hash_equals($upload->sha256_checksum, $actualHash)) {
            $upload->update(['status' => 'failed']);

            return response()->json([
                'error' => [
                    'code' => 'CHECKSUM_MISMATCH',
                    'message' => 'Assembled media SHA-256 checksum mismatch.',
                ],
            ], 422);
        }

        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $upload->original_filename) ?: 'media.bin';
        $finalPath = sprintf('attachments/journal-%d/mobile/%s-%s', $journal->id, now()->format('Ymd-His'), $safeName);
        $disk->put($finalPath, $assembled);
        if ($upload->staging_path !== null) {
            $disk->deleteDirectory($upload->staging_path);
        }

        $sourceRecord = new ResolveSourceRecord(
            journal: $journal,
            sourceType: 'photo',
            sourceIdentifier: 'mobile:media:' . $upload->upload_uid,
            sourceTimestamp: $upload->occurred_at,
            title: $upload->original_filename,
            metadata: array_merge($upload->metadata ?? [], [
                'device_uid' => $device->device_uid,
                'sha256' => $actualHash,
            ]),
        )->execute();

        $attachment = JournalAttachment::query()->create([
            'journal_id' => $journal->id,
            'source_record_id' => $sourceRecord->id,
            'disk' => 'local',
            'storage_path' => $finalPath,
            'original_filename' => $upload->original_filename,
            'mime_type' => $upload->mime_type,
            'size_bytes' => mb_strlen($assembled, '8bit'),
            'sha256' => $actualHash,
            'taken_at' => $upload->occurred_at,
            'source_reference' => 'mobile:' . $device->device_uid,
            'metadata' => $upload->metadata,
        ]);

        $upload->update([
            'received_size_bytes' => $attachment->size_bytes,
            'staging_path' => $finalPath,
            'status' => 'completed',
            'journal_attachment_id' => $attachment->id,
        ]);

        return response()->json(['data' => $this->serializeUpload($upload->fresh() ?? $upload)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUpload(MobileMediaUpload $u): array
    {
        $received = is_array($u->received_chunks) ? $u->received_chunks : [];
        $missing = $u->status === 'completed'
            ? []
            : array_values(array_diff(range(0, max(0, $u->chunk_count - 1)), $received));

        return [
            'upload_uid' => $u->upload_uid,
            'media_kind' => $u->media_kind,
            'original_filename' => $u->original_filename,
            'mime_type' => $u->mime_type,
            'expected_size_bytes' => $u->expected_size_bytes,
            'received_size_bytes' => $u->received_size_bytes,
            'sha256_checksum' => $u->sha256_checksum,
            'chunk_count' => $u->chunk_count,
            'received_chunks' => $received,
            'missing_chunks' => $missing,
            'status' => $u->status,
            'journal_attachment_id' => $u->journal_attachment_id,
        ];
    }

    private function parseDate(?string $raw): ?Carbon
    {
        if ($raw === null || mb_trim($raw) === '') {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (Throwable) {
            return null;
        }
    }
}
