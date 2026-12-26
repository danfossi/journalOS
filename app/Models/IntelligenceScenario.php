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
 * @property string $scenario_uuid
 * @property string $scenario_type
 * @property string $title
 * @property Carbon|null $baseline_from
 * @property Carbon|null $baseline_to
 * @property int $horizon_weeks
 * @property array<string, mixed> $variables_modified
 * @property array<int, mixed>|array<string, mixed> $assumptions
 * @property array<int, string>|null $constraints
 * @property string $simulation_method
 * @property array<string, mixed> $baseline_metrics
 * @property array<string, mixed> $expected_outcomes
 * @property array<string, mixed> $uncertainty_bounds
 * @property array<int, string>|null $risks_and_tradeoffs
 * @property array<string, mixed>|null $supporting_evidence
 * @property string $disclaimer
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class IntelligenceScenario extends Model
{
    public const array METHODS = [
        'historical_analogue',
        'statistical_model',
        'monte_carlo',
        'scenario_analysis',
    ];

    protected $table = 'intelligence_scenarios';

    protected $fillable = [
        'journal_id',
        'user_id',
        'scenario_uuid',
        'scenario_type',
        'title',
        'baseline_from',
        'baseline_to',
        'horizon_weeks',
        'variables_modified',
        'assumptions',
        'constraints',
        'simulation_method',
        'baseline_metrics',
        'expected_outcomes',
        'uncertainty_bounds',
        'risks_and_tradeoffs',
        'supporting_evidence',
        'disclaimer',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'baseline_from' => 'date',
            'baseline_to' => 'date',
            'horizon_weeks' => 'integer',
            'variables_modified' => 'array',
            'assumptions' => 'array',
            'constraints' => 'array',
            'baseline_metrics' => 'array',
            'expected_outcomes' => 'array',
            'uncertainty_bounds' => 'array',
            'risks_and_tradeoffs' => 'array',
            'supporting_evidence' => 'array',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
