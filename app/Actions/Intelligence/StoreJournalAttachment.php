<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Helpers\TextSanitizer;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalEntry;
use App\Models\LifeEvent;
use App\Models\SourceRecord;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores a private attachment (photo or document) on the private local disk
 * with SHA-256 checksum and optional links to entry, event, and source record.
 */
final readonly class StoreJournalAttachment
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        private Journal $journal,
        private UploadedFile|string $fileOrBinary,
        private ?string $filename = null,
        private ?string $mimeType = null,
        private ?JournalEntry $entry = null,
        private ?LifeEvent $lifeEvent = null,
        private ?SourceRecord $sourceRecord = null,
        private ?string $caption = null,
        private ?Carbon $takenAt = null,
        private ?string $sourceReference = null,
        private ?array $metadata = null,
    ) {}

    public function execute(): JournalAttachment
    {
        $disk = 'local';
        $originalName = $this->fileOrBinary instanceof UploadedFile
            ? $this->fileOrBinary->getClientOriginalName()
            : ($this->filename ?? 'attachment.bin');

        $mime = $this->fileOrBinary instanceof UploadedFile
            ? ($this->fileOrBinary->getMimeType() ?? 'application/octet-stream')
            : ($this->mimeType ?? 'application/octet-stream');

        $rawBytes = $this->fileOrBinary instanceof UploadedFile
            ? (string) file_get_contents($this->fileOrBinary->getRealPath())
            : $this->fileOrBinary;

        $extension = pathinfo($originalName, PATHINFO_EXTENSION);
        $safeExt = preg_replace('/[^a-zA-Z0-9]/', '', $extension) ?: 'bin';
        $relativePath = sprintf(
            'journals/%d/attachments/%s.%s',
            $this->journal->id,
            Str::uuid()->toString(),
            mb_strtolower($safeExt),
        );

        Storage::disk($disk)->put($relativePath, $rawBytes);

        return JournalAttachment::query()->create([
            'journal_id' => $this->journal->id,
            'journal_entry_id' => $this->entry?->id,
            'source_record_id' => $this->sourceRecord?->id,
            'life_event_id' => $this->lifeEvent?->id,
            'disk' => $disk,
            'storage_path' => $relativePath,
            'original_filename' => TextSanitizer::plainText($originalName),
            'mime_type' => $mime,
            'size_bytes' => mb_strlen($rawBytes, '8bit'),
            'sha256' => hash('sha256', $rawBytes),
            'caption' => $this->caption !== null ? TextSanitizer::nullablePlainText($this->caption) : null,
            'taken_at' => $this->takenAt,
            'source_reference' => $this->sourceReference !== null ? TextSanitizer::nullablePlainText($this->sourceReference) : null,
            'metadata' => $this->metadata,
        ]);
    }
}
