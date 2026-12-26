<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Immutable verbatim source evidence (WhatsApp/SMS excerpts, audio transcripts, OCR, emails, PDFs)
 * stored separately from synthesized diary notes so local models can perform fact-checking and counter-analysis.
 *
 * @property int $id
 * @property int $journal_id
 * @property int|null $journal_entry_id
 * @property int|null $journal_person_id
 * @property Carbon $entry_date
 * @property string $source_type
 * @property string $source_identifier
 * @property string $sha256
 * @property string $raw_excerpt_or_transcript
 * @property array<string, mixed>|null $metadata_json
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class RawEvidence extends Model
{
    public const array SOURCE_TYPES = [
        'whatsapp',
        'sms',
        'audio_transcript',
        'photo_ocr',
        'pdf',
        'email',
        'csv',
        'note_raw',
        'other',
    ];

    protected $table = 'raw_evidence';

    protected $fillable = [
        'journal_id',
        'journal_entry_id',
        'journal_person_id',
        'entry_date',
        'source_type',
        'source_identifier',
        'sha256',
        'raw_excerpt_or_transcript',
        'metadata_json',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'metadata_json' => 'array',
        ];
    }

    public static function computeSha256(
        string $sourceType,
        string $sourceIdentifier,
        string $date,
        string $rawText,
    ): string {
        return hash('sha256', implode('|', [
            mb_strtolower(mb_trim($sourceType)),
            mb_trim($sourceIdentifier),
            mb_trim($date),
            mb_trim($rawText),
        ]));
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return BelongsTo<JournalPerson, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(JournalPerson::class, 'journal_person_id');
    }
}
