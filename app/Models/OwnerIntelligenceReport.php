<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OwnerIntelligenceReport extends Model
{
    protected $table = 'owner_intelligence_reports';

    protected $fillable = [
        'journal_id',
        'user_id',
        'model_run_id',
        'report_type',
        'title',
        'period_from',
        'period_to',
        'version',
        'generation_mode',
        'model_identifier',
        'sections',
        'evidence_references',
        'narrative_summary',
        'metadata',
        'generated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_from' => 'date',
            'period_to' => 'date',
            'version' => 'integer',
            'sections' => 'array',
            'evidence_references' => 'array',
            'metadata' => 'array',
            'generated_at' => 'datetime',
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
