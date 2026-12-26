<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $first_observed_at
 * @property Carbon|null $last_observed_at
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_until
 */
final class OwnerIntelligenceItem extends Model
{
    use SoftDeletes;

    public const array CLASSIFICATIONS = [
        'observed',
        'declared',
        'inferred',
        'calculated',
        'validated',
        'unknown',
    ];

    public const array MISSING_STATES = [
        'true',
        'false',
        'null_unknown',
        'not_applicable',
    ];

    public const array VERIFICATION_STATUSES = [
        'unverified',
        'confirmed',
        'rejected',
        'corrected',
        'outdated',
        'needs_evidence',
    ];

    protected $table = 'owner_intelligence_items';

    protected $fillable = [
        'journal_id',
        'user_id',
        'model_run_id',
        'domain_key',
        'category',
        'attribute_key',
        'title',
        'summary',
        'structured_value',
        'classification',
        'missing_state',
        'confidence',
        'verification_status',
        'sensitivity',
        'sample_size',
        'is_current',
        'is_hidden',
        'version',
        'superseded_by_item_id',
        'change_reason',
        'first_observed_at',
        'last_observed_at',
        'valid_from',
        'valid_until',
        'analytics_ref',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'structured_value' => 'array',
            'confidence' => 'float',
            'sample_size' => 'integer',
            'is_current' => 'boolean',
            'is_hidden' => 'boolean',
            'version' => 'integer',
            'first_observed_at' => 'date',
            'last_observed_at' => 'date',
            'valid_from' => 'date',
            'valid_until' => 'date',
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

    /**
     * @return BelongsTo<OwnerIntelligenceModelRun, $this>
     */
    public function modelRun(): BelongsTo
    {
        return $this->belongsTo(OwnerIntelligenceModelRun::class, 'model_run_id');
    }

    /**
     * @return HasMany<OwnerIntelligenceEvidence, $this>
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(OwnerIntelligenceEvidence::class, 'item_id');
    }

    /**
     * @return HasMany<OwnerIntelligenceFeedback, $this>
     */
    public function feedback(): HasMany
    {
        return $this->hasMany(OwnerIntelligenceFeedback::class, 'item_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_item_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function previousVersions(): HasMany
    {
        return $this->hasMany(self::class, 'superseded_by_item_id');
    }
}
