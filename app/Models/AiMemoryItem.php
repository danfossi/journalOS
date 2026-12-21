<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property string $memory_type
 * @property string $domain
 * @property string $title
 * @property string $content
 * @property array<int, string>|null $entities
 * @property array<int, string>|null $keywords
 * @property array<string, float>|null $token_weights
 * @property Carbon|null $occurred_at
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_until
 * @property string $inference_level
 * @property string $verification_status
 * @property float|null $confidence
 * @property int|null $source_record_id
 * @property int|null $journal_entry_id
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class AiMemoryItem extends Model
{
    public const array MEMORY_TYPES = [
        'fact',
        'event',
        'preference',
        'decision',
        'relationship',
        'episode',
        'milestone',
        'insight',
    ];

    protected $table = 'ai_memory_items';

    protected $fillable = [
        'journal_id',
        'memory_type',
        'domain',
        'title',
        'content',
        'entities',
        'keywords',
        'token_weights',
        'occurred_at',
        'valid_from',
        'valid_until',
        'inference_level',
        'verification_status',
        'confidence',
        'source_record_id',
        'journal_entry_id',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entities' => 'array',
            'keywords' => 'array',
            'token_weights' => 'array',
            'occurred_at' => 'date',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'confidence' => 'float',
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
     * @return BelongsTo<SourceRecord, $this>
     */
    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class);
    }
}
