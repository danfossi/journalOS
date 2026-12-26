<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OwnerIntelligenceModelRun extends Model
{
    protected $table = 'owner_intelligence_model_runs';

    protected $fillable = [
        'journal_id',
        'user_id',
        'run_type',
        'status',
        'model_identifier',
        'model_version',
        'analysis_version',
        'input_signature',
        'period_from',
        'period_to',
        'parameters',
        'input_references',
        'result_summary',
        'duration_ms',
        'error_message',
        'started_at',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'parameters' => 'array',
            'input_references' => 'array',
            'result_summary' => 'array',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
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
