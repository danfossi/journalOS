<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property string $category
 * @property string $period_type
 * @property float $limit_amount
 * @property string $currency
 * @property Carbon|null $active_from
 * @property Carbon|null $active_to
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class FinancialBudget extends Model
{
    public const array PERIOD_TYPES = ['monthly', 'quarterly', 'yearly'];

    protected $table = 'financial_budgets';

    protected $fillable = [
        'journal_id',
        'category',
        'period_type',
        'limit_amount',
        'currency',
        'active_from',
        'active_to',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'limit_amount' => 'float',
            'active_from' => 'date',
            'active_to' => 'date',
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
