<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $journal_id
 * @property int|null $user_id
 * @property string $title
 * @property string $report_type
 * @property string $period_type
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property string $timezone
 * @property string $output_format
 * @property string $detail_level
 * @property bool $include_evidence
 * @property bool $include_statistics
 * @property bool $include_charts
 * @property bool $include_photos
 * @property bool $include_sources
 * @property array<int, string> $enabled_sections
 * @property array<string, mixed>|null $filters
 * @property int $latest_version
 * @property Carbon $created_at
 * @property Carbon|null $updated_at
 */
final class HistoricalReport extends Model
{
    public const array ALL_SECTIONS = [
        'historical_events',
        'people_relationships',
        'work_productivity',
        'health_fitness',
        'sleep_nutrition',
        'hobbies_activities',
        'travel_locations',
        'goals_milestones',
        'achievements_difficulties',
        'statistics_analytics',
        'correlations_trends',
        'original_source_references',
        'photos_attachments',
    ];

    public const array SECTION_TITLES = [
        'historical_events' => '1. Historical Events',
        'people_relationships' => '2. People & Relationships',
        'work_productivity' => '3. Work & Productivity',
        'health_fitness' => '4. Health & Fitness',
        'sleep_nutrition' => '5. Sleep & Nutrition',
        'hobbies_activities' => '6. Hobbies & Activities',
        'travel_locations' => '7. Travel & Locations',
        'goals_milestones' => '8. Goals & Milestones',
        'achievements_difficulties' => '9. Achievements & Difficulties',
        'statistics_analytics' => '10. Statistics & Analytics',
        'correlations_trends' => '11. Correlations & Trends',
        'original_source_references' => '12. Original Source References',
        'photos_attachments' => '13. Photos & Attachments',
    ];

    public const array OUTPUT_FORMATS = ['pdf', 'json', 'both'];

    public const array DETAIL_LEVELS = ['complete', 'summary'];

    public const array PERIOD_TYPES = ['custom', 'year', 'quarter', 'month', 'all'];

    public const array REPORT_TYPES = [
        'historical',
        'daily',
        'weekly',
        'monthly',
        'annual',
        'domain',
        'relationship',
        'career',
        'financial',
        'personal_evolution',
        'decision_history',
        'custom',
    ];

    protected $table = 'historical_reports';

    protected $fillable = [
        'journal_id',
        'user_id',
        'title',
        'report_type',
        'period_type',
        'start_date',
        'end_date',
        'timezone',
        'output_format',
        'detail_level',
        'include_evidence',
        'include_statistics',
        'include_charts',
        'include_photos',
        'include_sources',
        'enabled_sections',
        'filters',
        'latest_version',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'include_evidence' => 'boolean',
            'include_statistics' => 'boolean',
            'include_charts' => 'boolean',
            'include_photos' => 'boolean',
            'include_sources' => 'boolean',
            'enabled_sections' => 'array',
            'filters' => 'array',
            'latest_version' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<HistoricalReportVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(HistoricalReportVersion::class, 'historical_report_id')->orderByDesc('version_number');
    }
}
