<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $life_event_id
 * @property int $source_record_id
 * @property string|null $evidence_excerpt
 * @property string|null $reported_status
 * @property float|null $confidence
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class LifeEventSource extends Model
{
    protected $table = 'life_event_sources';

    protected $fillable = [
        'life_event_id',
        'source_record_id',
        'evidence_excerpt',
        'reported_status',
        'confidence',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'confidence' => 'float',
        ];
    }

    /**
     * @return BelongsTo<LifeEvent, $this>
     */
    public function lifeEvent(): BelongsTo
    {
        return $this->belongsTo(LifeEvent::class, 'life_event_id');
    }

    /**
     * @return BelongsTo<SourceRecord, $this>
     */
    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class, 'source_record_id');
    }
}
