<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int|null $journal_entry_id
 * @property int|null $source_record_id
 * @property int|null $life_event_id
 * @property int|null $journal_person_id
 * @property bool $is_raw_source
 * @property string $disk
 * @property string $storage_path
 * @property string $original_filename
 * @property string $mime_type
 * @property int $size_bytes
 * @property string|null $sha256
 * @property string|null $caption
 * @property Carbon|null $taken_at
 * @property string|null $source_reference
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class JournalAttachment extends Model
{
    protected $table = 'journal_attachments';

    protected $fillable = [
        'journal_id',
        'journal_entry_id',
        'source_record_id',
        'life_event_id',
        'journal_person_id',
        'is_raw_source',
        'disk',
        'storage_path',
        'original_filename',
        'mime_type',
        'size_bytes',
        'sha256',
        'caption',
        'taken_at',
        'source_reference',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_raw_source' => 'boolean',
            'size_bytes' => 'integer',
            'taken_at' => 'datetime',
            'metadata' => 'array',
        ];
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
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<SourceRecord, $this>
     */
    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class, 'source_record_id');
    }

    /**
     * @return BelongsTo<LifeEvent, $this>
     */
    public function lifeEvent(): BelongsTo
    {
        return $this->belongsTo(LifeEvent::class, 'life_event_id');
    }

    /**
     * @return BelongsTo<JournalPerson, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(JournalPerson::class, 'journal_person_id');
    }

    public function isImage(): bool
    {
        return str_starts_with(mb_strtolower($this->mime_type), 'image/');
    }
}
