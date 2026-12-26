<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int $user_id
 * @property int|null $model_run_id
 * @property string $snapshot_type
 * @property string|null $period_label
 * @property Carbon|null $period_from
 * @property Carbon|null $period_to
 * @property int $version
 * @property float $overall_coverage_pct
 */
final class OwnerIntelligenceSnapshot extends Model
{
    protected $table = 'owner_intelligence_snapshots';

    protected $fillable = [
        'journal_id',
        'user_id',
        'model_run_id',
        'snapshot_type',
        'period_label',
        'period_from',
        'period_to',
        'version',
        'overall_coverage_pct',
        'domain_summaries',
        'key_characteristics',
        'recurring_patterns',
        'strengths',
        'vulnerabilities',
        'behavioral_tendencies',
        'important_changes',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'overall_coverage_pct' => 'float',
            'domain_summaries' => 'array',
            'key_characteristics' => 'array',
            'recurring_patterns' => 'array',
            'strengths' => 'array',
            'vulnerabilities' => 'array',
            'behavioral_tendencies' => 'array',
            'important_changes' => 'array',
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
