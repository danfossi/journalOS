<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Helpers\TextSanitizer;
use App\Models\Journal;
use App\Models\SourceRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Throwable;

final readonly class ResolveSourceRecord
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        private Journal $journal,
        private string $sourceType,
        private string $sourceIdentifier,
        private Carbon|string|null $sourceTimestamp = null,
        private ?string $title = null,
        private ?string $excerpt = null,
        private ?array $metadata = null,
    ) {}

    public function execute(): SourceRecord
    {
        $type = mb_strtolower(TextSanitizer::plainText($this->sourceType));
        if (!in_array($type, SourceRecord::SOURCE_TYPES, true)) {
            throw ValidationException::withMessages([
                'source_type' => sprintf('Invalid source type. Allowed: %s.', implode(', ', SourceRecord::SOURCE_TYPES)),
            ]);
        }

        $identifier = TextSanitizer::nullablePlainText($this->sourceIdentifier);
        if ($identifier === null || mb_strlen($identifier) > 255) {
            throw ValidationException::withMessages([
                'source_identifier' => 'Source identifier must be a non-empty string up to 255 characters.',
            ]);
        }

        $timestamp = $this->parseTimestamp($this->sourceTimestamp);
        $cleanTitle = $this->title !== null ? TextSanitizer::nullablePlainText($this->title) : null;
        $cleanExcerpt = $this->excerpt !== null ? TextSanitizer::nullablePlainText($this->excerpt) : null;
        $hash = $cleanExcerpt !== null ? hash('sha256', $cleanExcerpt) : null;

        $existing = SourceRecord::query()
            ->where('journal_id', $this->journal->id)
            ->where('source_type', $type)
            ->where('source_identifier', $identifier)
            ->where('is_deleted', false)
            ->first();

        if ($existing !== null) {
            if ($timestamp !== null && $existing->source_timestamp === null) {
                $existing->source_timestamp = $timestamp;
            }
            if ($cleanTitle !== null && $existing->title === null) {
                $existing->title = $cleanTitle;
            }
            if ($cleanExcerpt !== null && $existing->excerpt === null) {
                $existing->excerpt = $cleanExcerpt;
                $existing->content_hash = $hash;
            }
            if ($this->metadata !== null) {
                $existing->metadata = array_merge($existing->metadata ?? [], $this->metadata);
            }
            $existing->save();

            return $existing;
        }

        return SourceRecord::query()->create([
            'journal_id' => $this->journal->id,
            'source_type' => $type,
            'source_identifier' => $identifier,
            'source_timestamp' => $timestamp,
            'recorded_at' => now(),
            'title' => $cleanTitle,
            'excerpt' => $cleanExcerpt,
            'content_hash' => $hash,
            'metadata' => $this->metadata,
            'is_deleted' => false,
        ]);
    }

    private function parseTimestamp(Carbon|string|null $raw): ?Carbon
    {
        if ($raw === null) {
            return null;
        }

        if ($raw instanceof Carbon) {
            return $raw;
        }

        $clean = mb_trim($raw);
        if ($clean === '') {
            return null;
        }

        try {
            return Date::parse($clean);
        } catch (Throwable) {
            throw ValidationException::withMessages([
                'source_timestamp' => 'Invalid source timestamp format.',
            ]);
        }
    }
}
