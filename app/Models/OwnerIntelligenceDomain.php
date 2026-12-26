<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $last_analyzed_at
 */
final class OwnerIntelligenceDomain extends Model
{
    protected $table = 'owner_intelligence_domains';

    protected $fillable = [
        'journal_id',
        'user_id',
        'domain_key',
        'label',
        'item_count',
        'observed_count',
        'declared_count',
        'inferred_count',
        'calculated_count',
        'validated_count',
        'unknown_count',
        'pending_review_count',
        'data_coverage_pct',
        'summary_text',
        'metadata',
        'last_analyzed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data_coverage_pct' => 'float',
            'metadata' => 'array',
            'last_analyzed_at' => 'datetime',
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
