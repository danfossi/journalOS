<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OwnerIntelligencePattern extends Model
{
    protected $table = 'owner_intelligence_patterns';

    protected $fillable = [
        'journal_id',
        'user_id',
        'model_run_id',
        'pattern_type',
        'pattern_key',
        'title',
        'description',
        'sequence_steps',
        'related_domains',
        'occurrences_count',
        'sample_size',
        'confidence',
        'classification',
        'verification_status',
        'first_seen_at',
        'last_seen_at',
        'evidence_dates',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence_steps' => 'array',
            'related_domains' => 'array',
            'confidence' => 'float',
            'first_seen_at' => 'date',
            'last_seen_at' => 'date',
            'evidence_dates' => 'array',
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
