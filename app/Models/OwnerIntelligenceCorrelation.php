<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OwnerIntelligenceCorrelation extends Model
{
    protected $table = 'owner_intelligence_correlations';

    protected $fillable = [
        'journal_id',
        'user_id',
        'model_run_id',
        'correlation_key',
        'metric_x',
        'metric_y',
        'correlation_kind',
        'lag_days',
        'coefficient',
        'spearman_rho',
        'ci_low',
        'ci_high',
        'sample_size',
        'interpretation',
        'limitations',
        'analytics_ref',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lag_days' => 'integer',
            'coefficient' => 'float',
            'spearman_rho' => 'float',
            'ci_low' => 'float',
            'ci_high' => 'float',
            'sample_size' => 'integer',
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
