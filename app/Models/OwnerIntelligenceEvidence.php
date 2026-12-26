<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $reference_date
 */
final class OwnerIntelligenceEvidence extends Model
{
    protected $table = 'owner_intelligence_evidence';

    protected $fillable = [
        'journal_id',
        'item_id',
        'stance',
        'reference_type',
        'reference_id',
        'reference_date',
        'source_label',
        'excerpt',
        'reference_url',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reference_date' => 'date',
            'metadata' => 'array',
        ];
    }

    /**
     * @return BelongsTo<OwnerIntelligenceItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(OwnerIntelligenceItem::class, 'item_id');
    }
}
