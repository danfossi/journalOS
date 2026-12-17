<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InferenceLevel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int|null $journal_entry_id
 * @property int|null $journal_person_id
 * @property int|null $entity_id
 * @property string $person_name
 * @property string $interaction_type
 * @property string $channel
 * @property bool $is_in_person
 * @property int|null $duration_minutes
 * @property string|null $initiator
 * @property string|null $context
 * @property string|null $shared_activity
 * @property Carbon|null $interacted_at
 * @property int|null $source_record_id
 * @property float|null $confidence
 * @property InferenceLevel $inference_level
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class SocialInteraction extends Model
{
    public const array CHANNELS = [
        'in_person',
        'phone',
        'video',
        'whatsapp',
        'sms',
        'email',
        'social_media',
        'other',
    ];

    public const array INTERACTION_TYPES = [
        'conversation',
        'meeting',
        'meal',
        'hangout',
        'call',
        'message',
        'activity',
        'work_collaboration',
        'other',
    ];

    public const array INITIATORS = ['self', 'other', 'mutual', 'unknown'];

    protected $table = 'social_interactions';

    protected $fillable = [
        'journal_id',
        'journal_entry_id',
        'journal_person_id',
        'entity_id',
        'person_name',
        'interaction_type',
        'channel',
        'is_in_person',
        'duration_minutes',
        'initiator',
        'context',
        'shared_activity',
        'interacted_at',
        'source_record_id',
        'confidence',
        'inference_level',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_in_person' => 'boolean',
            'duration_minutes' => 'integer',
            'interacted_at' => 'datetime',
            'confidence' => 'float',
            'inference_level' => InferenceLevel::class,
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
     * @return BelongsTo<JournalPerson, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(JournalPerson::class, 'journal_person_id');
    }

    /**
     * @return BelongsTo<JournalEntity, $this>
     */
    public function entity(): BelongsTo
    {
        return $this->belongsTo(JournalEntity::class, 'entity_id');
    }

    /**
     * @return BelongsTo<SourceRecord, $this>
     */
    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class, 'source_record_id');
    }
}
