<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InferenceLevel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $journal_entry_id
 * @property string $category
 * @property int|null $screen_time_minutes
 * @property int|null $desktop_minutes
 * @property int|null $social_media_minutes
 * @property int|null $gaming_minutes
 * @property int|null $music_minutes
 * @property int|null $video_minutes
 * @property array<string, int>|null $app_usage
 * @property array<int, string>|null $browser_activity
 * @property array<int, string>|null $content_consumed
 * @property string $measurement_kind
 * @property int|null $source_record_id
 * @property float|null $confidence
 * @property InferenceLevel $inference_level
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class ModuleDigitalActivity extends Model
{
    public const array MEASUREMENT_KINDS = ['measured', 'estimated'];

    protected $table = 'module_digital_activity';

    protected $fillable = [
        'journal_entry_id',
        'category',
        'screen_time_minutes',
        'desktop_minutes',
        'social_media_minutes',
        'gaming_minutes',
        'music_minutes',
        'video_minutes',
        'app_usage',
        'browser_activity',
        'content_consumed',
        'measurement_kind',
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
            'screen_time_minutes' => 'integer',
            'desktop_minutes' => 'integer',
            'social_media_minutes' => 'integer',
            'gaming_minutes' => 'integer',
            'music_minutes' => 'integer',
            'video_minutes' => 'integer',
            'app_usage' => 'array',
            'browser_activity' => 'array',
            'content_consumed' => 'array',
            'confidence' => 'float',
            'inference_level' => InferenceLevel::class,
        ];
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
