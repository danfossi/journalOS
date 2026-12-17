<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $goal_id
 * @property int|null $journal_entry_id
 * @property Carbon $recorded_date
 * @property float $value
 * @property string|null $note
 * @property int|null $source_record_id
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class GoalProgressLog extends Model
{
    protected $table = 'goal_progress_logs';

    protected $fillable = [
        'goal_id',
        'journal_entry_id',
        'recorded_date',
        'value',
        'note',
        'source_record_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recorded_date' => 'date',
            'value' => 'float',
        ];
    }

    /**
     * @return BelongsTo<Goal, $this>
     */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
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
}
