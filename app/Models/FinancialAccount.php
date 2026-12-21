<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property string $name
 * @property string $account_type
 * @property bool $is_liability
 * @property string $currency
 * @property float $current_balance
 * @property string|null $institution
 * @property string|null $notes
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class FinancialAccount extends Model
{
    public const array ACCOUNT_TYPES = [
        'checking',
        'savings',
        'investment',
        'retirement',
        'property',
        'crypto',
        'cash',
        'credit_card',
        'loan',
        'mortgage',
        'other',
    ];

    protected $table = 'financial_accounts';

    protected $fillable = [
        'journal_id',
        'name',
        'account_type',
        'is_liability',
        'currency',
        'current_balance',
        'institution',
        'notes',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_liability' => 'boolean',
            'current_balance' => 'float',
            'is_active' => 'boolean',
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
