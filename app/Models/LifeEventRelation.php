<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int $source_event_id
 * @property int $target_event_id
 * @property string $relation_type
 * @property float|null $similarity_score
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class LifeEventRelation extends Model
{
    public const array RELATION_TYPES = [
        'duplicate_candidate',
        'merged_from',
        'conflicts_with',
        'causes',
        'follows',
        'part_of',
        'related_to',
    ];

    protected $table = 'life_event_relations';

    protected $fillable = [
        'journal_id',
        'source_event_id',
        'target_event_id',
        'relation_type',
        'similarity_score',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'similarity_score' => 'float',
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
     * @return BelongsTo<LifeEvent, $this>
     */
    public function sourceEvent(): BelongsTo
    {
        return $this->belongsTo(LifeEvent::class, 'source_event_id');
    }

    /**
     * @return BelongsTo<LifeEvent, $this>
     */
    public function targetEvent(): BelongsTo
    {
        return $this->belongsTo(LifeEvent::class, 'target_event_id');
    }
}
