<?php

declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Enums\InferenceLevel;
use App\Helpers\TextSanitizer;
use App\Models\FinancialTransaction;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\SourceRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

final readonly class LogFinancialTransaction
{
    public function __construct(
        private Journal $journal,
        private string $transactionType,
        private float $amount,
        private string $currency = 'EUR',
        private ?string $category = null,
        private ?string $merchant = null,
        private ?string $paymentMethod = null,
        private bool $isRecurring = false,
        private bool $isSubscription = false,
        private string $transactionStatus = 'unverified',
        private ?JournalEntry $entry = null,
        private Carbon|string|null $transactedAt = null,
        private ?string $description = null,
        private ?SourceRecord $sourceRecord = null,
        private ?float $confidence = null,
        private InferenceLevel|string $inferenceLevel = InferenceLevel::Observed,
    ) {}

    public function execute(): FinancialTransaction
    {
        $type = mb_strtolower(TextSanitizer::plainText($this->transactionType));
        if (!in_array($type, FinancialTransaction::TYPES, true)) {
            throw ValidationException::withMessages(['transaction_type' => 'Invalid transaction_type.']);
        }

        if ($this->amount < 0.0) {
            throw ValidationException::withMessages(['amount' => 'Amount must be non-negative.']);
        }

        $currency = mb_strtoupper(TextSanitizer::plainText($this->currency));
        if ($currency === '' || mb_strlen($currency) > 8) {
            throw ValidationException::withMessages(['currency' => 'Invalid currency code.']);
        }

        $status = mb_strtolower(TextSanitizer::plainText($this->transactionStatus));
        if (!in_array($status, FinancialTransaction::STATUSES, true)) {
            throw ValidationException::withMessages(['transaction_status' => 'Invalid transaction_status.']);
        }

        $inference = $this->inferenceLevel instanceof InferenceLevel
            ? $this->inferenceLevel
            : InferenceLevel::tryFrom(mb_strtolower(TextSanitizer::plainText($this->inferenceLevel)));
        if ($inference === null) {
            throw ValidationException::withMessages(['inference_level' => 'Invalid inference_level.']);
        }

        // Section 7.5 guardrail: Do NOT create confirmed financial transactions from speculative conversational references!
        if ($status === 'confirmed') {
            $hasVerifiedSource = $this->sourceRecord !== null
                && in_array($this->sourceRecord->source_type, FinancialTransaction::CONFIRMED_SOURCE_TYPES, true);
            $isDirectObservation = $inference === InferenceLevel::Observed && $this->sourceRecord === null;

            if ($inference === InferenceLevel::Inferred || (!$hasVerifiedSource && !$isDirectObservation)) {
                throw ValidationException::withMessages([
                    'transaction_status' => 'Confirmed financial transactions require direct observation or a bank/document/receipt source, not speculative conversational inference.',
                ]);
            }
        }

        $transactedAt = $this->transactedAt instanceof Carbon
            ? $this->transactedAt
            : (is_string($this->transactedAt) && mb_trim($this->transactedAt) !== '' ? Date::parse($this->transactedAt) : null);

        if ($transactedAt === null && $this->entry !== null) {
            $transactedAt = Date::create($this->entry->year, $this->entry->month, $this->entry->day, 12, 0, 0);
        }

        return FinancialTransaction::query()->create([
            'journal_id' => $this->journal->id,
            'journal_entry_id' => $this->entry?->id,
            'transaction_type' => $type,
            'amount' => round($this->amount, 2),
            'currency' => $currency,
            'category' => $this->category !== null ? TextSanitizer::nullablePlainText($this->category) : null,
            'merchant' => $this->merchant !== null ? TextSanitizer::nullablePlainText($this->merchant) : null,
            'payment_method' => $this->paymentMethod !== null ? TextSanitizer::nullablePlainText($this->paymentMethod) : null,
            'is_recurring' => $this->isRecurring,
            'is_subscription' => $this->isSubscription,
            'transaction_status' => $status,
            'transacted_at' => $transactedAt,
            'description' => $this->description !== null ? TextSanitizer::nullablePlainText($this->description) : null,
            'source_record_id' => $this->sourceRecord?->id,
            'confidence' => $this->confidence,
            'inference_level' => $inference,
        ]);
    }
}
