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
 * @property int|null $life_event_id
 * @property string $media_type
 * @property string $title
 * @property string|null $creator
 * @property Carbon|null $consumed_at
 * @property string $completion_status
 * @property int|null $rating
 * @property string|null $notes
 * @property array<int, string>|null $topics
 * @property array<int, string>|null $interests
 * @property array<int, string>|null $related_people
 * @property int|null $source_record_id
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class MediaItem extends Model
{
    public const array MEDIA_TYPES = [
        'movie',
        'series',
        'music',
        'album',
        'book',
        'audiobook',
        'podcast',
        'videogame',
        'documentary',
        'course',
        'article',
        'tech',
    ];

    public const array COMPLETION_STATUSES = [
        'planned',
        'in_progress',
        'completed',
        'abandoned',
        'revisited',
    ];

    protected $table = 'media_items';

    protected $fillable = [
        'journal_id',
        'journal_entry_id',
        'life_event_id',
        'media_type',
        'title',
        'creator',
        'consumed_at',
        'completion_status',
        'rating',
        'notes',
        'topics',
        'interests',
        'related_people',
        'source_record_id',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'consumed_at' => 'date',
            'rating' => 'integer',
            'topics' => 'array',
            'interests' => 'array',
            'related_people' => 'array',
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
}
