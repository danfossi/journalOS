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
 * @property Carbon $synthesis_date
 * @property string $status
 * @property string $source_engine
 * @property string|null $ai_provider
 * @property string|null $ai_model
 * @property string|null $proposed_notes
 * @property array<string, mixed>|null $proposed_modules
 * @property array<int, array<string, mixed>>|null $proposed_events
 * @property array<int, array<string, mixed>>|null $proposed_decisions
 * @property array<int, array<string, mixed>>|null $proposed_media
 * @property array<int, array<string, mixed>>|null $proposed_assertions
 * @property array<int, int>|null $evidence_ids
 * @property array<string, mixed>|null $evidence_summary
 * @property float|null $confidence
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $applied_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class JournalDaySynthesis extends Model
{
    public const string STATUS_PENDING_REVIEW = 'pending_review';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_AUTO_APPLIED = 'auto_applied';

    public const string STATUS_REJECTED = 'rejected';

    public const array SYNTHESIS_MODES = [
        'review_required',
        'auto_apply',
    ];

    protected $table = 'journal_day_syntheses';

    protected $fillable = [
        'journal_id',
        'journal_entry_id',
        'synthesis_date',
        'status',
        'source_engine',
        'ai_provider',
        'ai_model',
        'proposed_notes',
        'proposed_modules',
        'proposed_events',
        'proposed_decisions',
        'proposed_media',
        'proposed_assertions',
        'evidence_ids',
        'evidence_summary',
        'confidence',
        'reviewed_at',
        'applied_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'synthesis_date' => 'date',
            'proposed_notes' => 'encrypted',
            'proposed_modules' => 'encrypted:array',
            'proposed_events' => 'encrypted:array',
            'proposed_decisions' => 'encrypted:array',
            'proposed_media' => 'encrypted:array',
            'proposed_assertions' => 'encrypted:array',
            'evidence_ids' => 'array',
            'evidence_summary' => 'array',
            'confidence' => 'float',
            'reviewed_at' => 'datetime',
            'applied_at' => 'datetime',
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
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
