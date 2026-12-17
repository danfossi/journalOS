<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $life_event_id
 * @property int $version
 * @property array<string, mixed> $previous_state
 * @property string $change_type
 * @property string|null $change_reason
 * @property int|null $changed_by_user_id
 * @property Carbon $changed_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class LifeEventRevision extends Model
{
    protected $table = 'life_event_revisions';

    protected $fillable = [
        'life_event_id',
        'version',
        'previous_state',
        'change_type',
        'change_reason',
        'changed_by_user_id',
        'changed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'previous_state' => 'array',
            'changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<LifeEvent, $this>
     */
    public function lifeEvent(): BelongsTo
    {
        return $this->belongsTo(LifeEvent::class, 'life_event_id');
    }
}
