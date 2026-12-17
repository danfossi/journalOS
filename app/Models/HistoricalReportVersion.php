<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable snapshot version of a generated HistoricalReport.
 *
 * @property int $id
 * @property int $historical_report_id
 * @property int $version_number
 * @property string $status
 * @property int $progress_pct
 * @property string|null $error_message
 * @property string|null $dataset_snapshot_hash
 * @property string $template_version
 * @property string $methodology_version
 * @property string|null $llm_model
 * @property string $prompt_version
 * @property array<string, mixed>|null $source_coverage
 * @property string $pdf_disk
 * @property string|null $pdf_path
 * @property int|null $pdf_size_bytes
 * @property string $json_disk
 * @property string|null $json_path
 * @property int|null $json_size_bytes
 * @property Carbon|null $generated_at
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class HistoricalReportVersion extends Model
{
    public const string STATUS_PENDING = 'pending';

    public const string STATUS_PROCESSING = 'processing';

    public const string STATUS_COMPLETED = 'completed';

    public const string STATUS_FAILED = 'failed';

    protected $table = 'historical_report_versions';

    protected $fillable = [
        'historical_report_id',
        'version_number',
        'status',
        'progress_pct',
        'error_message',
        'dataset_snapshot_hash',
        'template_version',
        'methodology_version',
        'llm_model',
        'prompt_version',
        'source_coverage',
        'pdf_disk',
        'pdf_path',
        'pdf_size_bytes',
        'json_disk',
        'json_path',
        'json_size_bytes',
        'generated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'progress_pct' => 'integer',
            'source_coverage' => 'array',
            'pdf_size_bytes' => 'integer',
            'json_size_bytes' => 'integer',
            'generated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<HistoricalReport, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(HistoricalReport::class, 'historical_report_id');
    }
}
