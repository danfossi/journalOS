<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $assertion_id
 * @property int $source_record_id
 * @property string|null $evidence_excerpt
 * @property string|null $evidence_location
 * @property float|null $relevance_score
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class AssertionEvidence extends Model
{
    protected $table = 'assertion_evidence';

    protected $fillable = [
        'assertion_id',
        'source_record_id',
        'evidence_excerpt',
        'evidence_location',
        'relevance_score',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'relevance_score' => 'float',
        ];
    }

    /**
     * @return BelongsTo<DataAssertion, $this>
     */
    public function assertion(): BelongsTo
    {
        return $this->belongsTo(DataAssertion::class, 'assertion_id');
    }

    /**
     * @return BelongsTo<SourceRecord, $this>
     */
    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class, 'source_record_id');
    }
}
