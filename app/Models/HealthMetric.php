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
 * @property string $metric_type
 * @property float $value
 * @property string $unit
 * @property Carbon|null $measured_at
 * @property string|null $device
 * @property string|null $methodology
 * @property string $measurement_kind
 * @property float|null $confidence
 * @property InferenceLevel $inference_level
 * @property int|null $source_record_id
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class HealthMetric extends Model
{
    public const array METRIC_TYPES = [
        'resting_heart_rate',
        'hrv',
        'spo2',
        'bp_systolic',
        'bp_diastolic',
        'body_weight',
        'body_fat_pct',
        'muscle_mass',
        'body_measurement',
        'body_temp',
        'respiratory_rate',
    ];

    public const array MEASUREMENT_KINDS = ['measured', 'estimated'];

    protected $table = 'health_metrics';

    protected $fillable = [
        'journal_id',
        'journal_entry_id',
        'metric_type',
        'value',
        'unit',
        'measured_at',
        'device',
        'methodology',
        'measurement_kind',
        'confidence',
        'inference_level',
        'source_record_id',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'float',
            'measured_at' => 'datetime',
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
