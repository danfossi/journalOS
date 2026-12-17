<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InferenceLevel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_id
 * @property int|null $journal_entry_id
 * @property string $transaction_type
 * @property float $amount
 * @property string $currency
 * @property string|null $category
 * @property string|null $merchant
 * @property string|null $payment_method
 * @property bool $is_recurring
 * @property bool $is_subscription
 * @property string $transaction_status
 * @property Carbon|null $transacted_at
 * @property string|null $description
 * @property int|null $source_record_id
 * @property float|null $confidence
 * @property InferenceLevel $inference_level
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class FinancialTransaction extends Model
{
    public const array TYPES = ['income', 'expense', 'saving', 'transfer'];

    public const array STATUSES = ['confirmed', 'pending', 'unverified'];

    public const array CONFIRMED_SOURCE_TYPES = ['bank', 'document', 'manual', 'email'];

    protected $table = 'financial_transactions';

    protected $fillable = [
        'journal_id',
        'journal_entry_id',
        'transaction_type',
        'amount',
        'currency',
        'category',
        'merchant',
        'payment_method',
        'is_recurring',
        'is_subscription',
        'transaction_status',
        'transacted_at',
        'description',
        'source_record_id',
        'confidence',
        'inference_level',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'is_recurring' => 'boolean',
            'is_subscription' => 'boolean',
            'transacted_at' => 'datetime',
            'confidence' => 'float',
            'inference_level' => InferenceLevel::class,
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
     * @return BelongsTo<JournalEntry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /**
     * @return BelongsTo<SourceRecord, $this>
     */
    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class, 'source_record_id');
    }
}
