<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EntityType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $journal_id
 * @property EntityType $entity_type
 * @property string $canonical_name
 * @property string $normalized_name
 * @property int|null $journal_person_id
 * @property string|null $description
 * @property array<string, mixed>|null $metadata
 * @property int|null $merged_into_entity_id
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class JournalEntity extends Model
{
    protected $table = 'journal_entities';

    protected $fillable = [
        'journal_id',
        'entity_type',
        'canonical_name',
        'normalized_name',
        'journal_person_id',
        'description',
        'metadata',
        'merged_into_entity_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'entity_type' => EntityType::class,
            'metadata' => 'array',
        ];
    }

    public static function normalizeName(string $name): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', mb_trim($name)) ?? mb_trim($name);

        return mb_strtolower($collapsed);
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return BelongsTo<JournalPerson, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(JournalPerson::class, 'journal_person_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_entity_id');
    }

    /**
     * @return HasMany<JournalEntityAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(JournalEntityAlias::class, 'entity_id');
    }

    /**
     * @return BelongsToMany<LifeEvent, $this>
     */
    public function lifeEvents(): BelongsToMany
    {
        return $this->belongsToMany(LifeEvent::class, 'life_event_entities', 'entity_id', 'life_event_id')
            ->withPivot('role')
            ->withTimestamps();
    }
}
