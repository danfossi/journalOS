<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OwnerIntelligenceAnomaly extends Model
{
    protected $table = 'owner_intelligence_anomalies';

    protected $fillable = [
        'journal_id',
        'user_id',
        'model_run_id',
        'anomaly_key',
        'domain_key',
        'metric',
        'detected_date',
        'observed_value',
        'baseline_value',
        'z_score',
        'severity',
        'description',
        'status',
        'analytics_ref',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'detected_date' => 'date',
            'observed_value' => 'float',
            'baseline_value' => 'float',
            'z_score' => 'float',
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
