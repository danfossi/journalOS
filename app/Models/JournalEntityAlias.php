<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int $entity_id
 * @property string $alias
 * @property string $normalized_alias
 * @property string|null $source_type
 * @property string|null $external_identifier
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class JournalEntityAlias extends Model
{
    protected $table = 'journal_entity_aliases';

    protected $fillable = [
        'journal_id',
        'entity_id',
        'alias',
        'normalized_alias',
        'source_type',
        'external_identifier',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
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
    public function entity(): BelongsTo
    {
        return $this->belongsTo(JournalEntity::class, 'entity_id');
    }
}
