<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int $source_entity_id
 * @property int $target_entity_id
 * @property string|null $reason
 * @property array<string, mixed> $snapshot
 * @property int|null $merged_by_user_id
 * @property Carbon|null $reverted_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class JournalEntityMerge extends Model
{
    protected $table = 'journal_entity_merges';

    protected $fillable = [
        'journal_id',
        'source_entity_id',
        'target_entity_id',
        'reason',
        'snapshot',
        'merged_by_user_id',
        'reverted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'reverted_at' => 'datetime',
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
     * @return BelongsTo<JournalEntity, $this>
     */
    public function sourceEntity(): BelongsTo
    {
        return $this->belongsTo(JournalEntity::class, 'source_entity_id');
    }

    /**
     * @return BelongsTo<JournalEntity, $this>
     */
    public function targetEntity(): BelongsTo
    {
        return $this->belongsTo(JournalEntity::class, 'target_entity_id');
    }
}
