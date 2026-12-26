<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class OwnerIntelligenceFeedback extends Model
{
    public const array ACTIONS = [
        'confirm',
        'reject',
        'correct',
        'mark_outdated',
        'request_evidence',
        'hide',
        'delete',
    ];

    protected $table = 'owner_intelligence_feedback';

    protected $fillable = [
        'journal_id',
        'user_id',
        'item_id',
        'action',
        'previous_value',
        'corrected_value',
        'note',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'previous_value' => 'array',
            'corrected_value' => 'array',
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
