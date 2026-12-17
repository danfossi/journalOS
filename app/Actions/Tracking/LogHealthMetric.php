<?php

declare(strict_types=1);

namespace App\Actions\Tracking;

use App\Enums\InferenceLevel;
use App\Helpers\TextSanitizer;
use App\Models\HealthMetric;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\SourceRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;

final readonly class LogHealthMetric
{
    public function __construct(
        private Journal $journal,
        private string $metricType,
        private float $value,
        private string $unit,
        private ?JournalEntry $entry = null,
        private Carbon|string|null $measuredAt = null,
        private ?string $device = null,
        private ?string $methodology = null,
        private string $measurementKind = 'measured',
        private ?float $confidence = null,
        private InferenceLevel|string $inferenceLevel = InferenceLevel::Observed,
        private ?SourceRecord $sourceRecord = null,
        private ?string $notes = null,
    ) {}

    public function execute(): HealthMetric
    {
        $type = mb_strtolower(TextSanitizer::plainText($this->metricType));
        if (!in_array($type, HealthMetric::METRIC_TYPES, true)) {
            throw ValidationException::withMessages([
                'metric_type' => sprintf('Invalid metric_type. Allowed: %s.', implode(', ', HealthMetric::METRIC_TYPES)),
            ]);
        }

        $unit = TextSanitizer::nullablePlainText($this->unit);
        if ($unit === null || mb_strlen($unit) > 32) {
            throw ValidationException::withMessages(['unit' => 'Unit is required (max 32 characters).']);
        }

        $kind = mb_strtolower(TextSanitizer::plainText($this->measurementKind));
        if (!in_array($kind, HealthMetric::MEASUREMENT_KINDS, true)) {
            throw ValidationException::withMessages(['measurement_kind' => 'measurement_kind must be measured or estimated.']);
        }

        $inference = $this->inferenceLevel instanceof InferenceLevel
            ? $this->inferenceLevel
            : InferenceLevel::tryFrom(mb_strtolower(TextSanitizer::plainText($this->inferenceLevel)));
        if ($inference === null) {
            throw ValidationException::withMessages(['inference_level' => 'Invalid inference_level.']);
        }

        if ($this->confidence !== null && ($this->confidence < 0.0 || $this->confidence > 1.0)) {
            throw ValidationException::withMessages(['confidence' => 'Confidence must be between 0 and 1.']);
        }

        $measuredAt = $this->measuredAt instanceof Carbon
            ? $this->measuredAt
            : (is_string($this->measuredAt) && mb_trim($this->measuredAt) !== '' ? Date::parse($this->measuredAt) : null);

        if ($measuredAt === null && $this->entry !== null) {
            $measuredAt = Date::create($this->entry->year, $this->entry->month, $this->entry->day, 8, 0, 0);
        }

        return HealthMetric::query()->create([
            'journal_id' => $this->journal->id,
            'journal_entry_id' => $this->entry?->id,
            'metric_type' => $type,
            'value' => $this->value,
            'unit' => $unit,
            'measured_at' => $measuredAt,
            'device' => $this->device !== null ? TextSanitizer::nullablePlainText($this->device) : null,
            'methodology' => $this->methodology !== null ? TextSanitizer::nullablePlainText($this->methodology) : null,
            'measurement_kind' => $kind,
            'confidence' => $this->confidence,
            'inference_level' => $inference,
            'source_record_id' => $this->sourceRecord?->id,
            'notes' => $this->notes !== null ? TextSanitizer::nullablePlainText($this->notes) : null,
        ]);
    }
}
