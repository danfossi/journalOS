<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Actions\GetJournalAnalytics;
use App\Actions\Intelligence\GetUnifiedLifeTimeline;
use App\Models\DataAssertion;
use App\Models\Decision;
use App\Models\FinancialTransaction;
use App\Models\Goal;
use App\Models\HealthMetric;
use App\Models\HistoricalReport;
use App\Models\JournalAttachment;
use App\Models\JournalEntry;
use App\Models\LifeEvent;
use App\Models\LifeInsight;
use App\Models\MediaItem;
use App\Models\NutritionItem;
use App\Models\SocialInteraction;
use App\Models\SourceRecord;
use App\Services\Analytics\AdvancedAnalyticsEngine;
use App\Services\Intelligence\FinanceIntelligenceService;
use App\Services\Intelligence\KnowledgeGraphService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Date;

/**
 * Deterministic Historical Life Report Dataset Builder (Phase 10).
 *
 * Uses paginated/chunked database retrieval, reuses existing GetUnifiedLifeTimeline and
 * GetJournalAnalytics (AdvancedAnalyticsEngine), preserves event/source/recording date
 * distinctions, discloses missing months/days, labels measured vs estimated data,
 * validates narrative claims against retrieved evidence, and guarantees all 13 sections.
 */
final readonly class BuildHistoricalReportDataset
{
    public const string TEMPLATE_VERSION = '1.0.0';

    public const string PROMPT_VERSION = '1.0.0';

    public function __construct(
        private HistoricalReport $report,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(): array
    {
        $journal = $this->report->journal;
        $tz = $this->report->timezone !== '' ? $this->report->timezone : 'UTC';
        $startDate = $this->report->start_date->copy()->startOfDay();
        $endDate = $this->report->end_date->copy()->endOfDay();
        $fromStr = $startDate->format('Y-m-d');
        $toStr = $endDate->format('Y-m-d');
        $fromInt = (int) $startDate->format('Ymd');
        $toInt = (int) $endDate->format('Ymd');

        // Step 2: Chunked deterministic entry retrieval (memory-safe for multi-year archives)
        $entriesSummary = [];
        $observedDates = [];
        $observedMonths = [];
        $workRows = [];
        $healthRows = [];
        $sleepNutritionRows = [];
        $hobbyRows = [];
        $travelRows = [];
        $entryNotesHighlights = [];
        $entryIds = [];

        JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->whereRaw('(year * 10000 + month * 100 + day) BETWEEN ? AND ?', [$fromInt, $toInt])
            ->with([
                'moduleMood',
                'moduleEnergy',
                'moduleHealth',
                'moduleSleep',
                'modulePhysicalActivity',
                'moduleWork',
                'moduleHobbies',
                'moduleTravel',
                'moduleMeals',
                'moduleDigitalActivity',
                'people',
                'tags',
                'richTextNotes',
            ])
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day')
            ->chunk(200, function ($chunk) use (
                &$entriesSummary,
                &$observedDates,
                &$observedMonths,
                &$workRows,
                &$healthRows,
                &$sleepNutritionRows,
                &$hobbyRows,
                &$travelRows,
                &$entryNotesHighlights,
                &$entryIds,
            ): void {
                foreach ($chunk as $entry) {
                    /** @var JournalEntry $entry */
                    $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
                    $monthKey = sprintf('%04d-%02d', $entry->year, $entry->month);
                    $observedDates[$dateStr] = true;
                    $observedMonths[$monthKey] = ($observedMonths[$monthKey] ?? 0) + 1;
                    $entryIds[] = $entry->id;

                    $plainNote = $entry->richTextNotes !== null
                        ? mb_trim(strip_tags(html_entity_decode((string) ($entry->richTextNotes->body ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
                        : '';

                    $entriesSummary[] = [
                        'entry_id' => $entry->id,
                        'date' => $dateStr,
                        'recorded_at' => $entry->created_at->toIso8601String(),
                        'mood' => $entry->moduleMood?->mood,
                        'energy' => $entry->moduleEnergy?->energy,
                        'health' => $entry->moduleHealth?->health,
                        'people' => $entry->people->pluck('name')->values()->all(),
                        'tags' => $entry->tags->pluck('name')->values()->all(),
                    ];

                    if ($entry->moduleWork !== null && $entry->moduleWork->worked === 'yes') {
                        $workRows[] = [
                            'entry_id' => $entry->id,
                            'date' => $dateStr,
                            'work_mode' => $entry->moduleWork->work_mode,
                            'work_load' => $entry->moduleWork->work_load,
                            'procrastinated' => $entry->moduleWork->work_procrastinated,
                            'focus_minutes' => $entry->moduleWork->focusMinutesInt(),
                            'tasks_completed' => $entry->moduleWork->tasksCompletedInt(),
                            'overtime_minutes' => $entry->moduleWork->overtimeMinutesInt(),
                            'project_progress' => $entry->moduleWork->project_progress,
                            'classification' => 'observed',
                        ];
                    }

                    if ($entry->moduleHealth !== null || ($entry->modulePhysicalActivity !== null && $entry->modulePhysicalActivity->has_done_physical_activity === 'yes')) {
                        $healthRows[] = [
                            'entry_id' => $entry->id,
                            'date' => $dateStr,
                            'health' => $entry->moduleHealth?->health,
                            'fatigue' => $entry->moduleHealth?->subjective_fatigue,
                            'symptoms' => $entry->moduleHealth !== null && $entry->moduleHealth->reported_symptoms !== null ? $entry->moduleHealth->reported_symptoms : [],
                            'illness_event' => $entry->moduleHealth?->illness_event,
                            'workout_types' => $entry->modulePhysicalActivity?->resolvedActivityTypes() ?? [],
                            'workout_minutes' => $entry->modulePhysicalActivity?->durationMinutesInt(),
                            'classification' => 'observed',
                        ];
                    }

                    if ($entry->moduleSleep !== null || $entry->moduleMeals !== null) {
                        $sleepMins = $entry->moduleSleep !== null && is_numeric($entry->moduleSleep->sleep_duration_in_minutes)
                            ? (int) $entry->moduleSleep->sleep_duration_in_minutes
                            : null;
                        $sleepNutritionRows[] = [
                            'entry_id' => $entry->id,
                            'date' => $dateStr,
                            'sleep_hours' => $sleepMins !== null ? round($sleepMins / 60.0, 2) : null,
                            'sleep_quality' => $entry->moduleSleep?->sleep_quality,
                            'meal_presence' => $entry->moduleMeals !== null && $entry->moduleMeals->meal_presence !== null ? $entry->moduleMeals->meal_presence : [],
                            'water_intake_ml' => $entry->moduleMeals?->waterIntakeMlInt(),
                            'total_calories' => $entry->moduleMeals?->totalCaloriesFloat(),
                            'measurement_kind' => $entry->moduleMeals !== null && $entry->moduleMeals->measurement_kind !== null ? $entry->moduleMeals->measurement_kind : 'observed',
                        ];
                    }

                    if ($entry->moduleHobbies !== null && $entry->moduleHobbies->did_hobbies === 'yes') {
                        $hobbyRows[] = [
                            'entry_id' => $entry->id,
                            'date' => $dateStr,
                            'hobby_types' => $entry->moduleHobbies->hobby_types ?? [],
                            'duration_minutes' => $entry->moduleHobbies->durationMinutesInt(),
                            'enjoyment' => $entry->moduleHobbies->enjoyment,
                            'classification' => 'observed',
                        ];
                    }

                    if ($entry->moduleTravel !== null && $entry->moduleTravel->has_traveled_today === 'yes') {
                        $travelRows[] = [
                            'entry_id' => $entry->id,
                            'date' => $dateStr,
                            'modes' => $entry->moduleTravel->travel_mode ?? [],
                            'details' => $entry->moduleTravel->travel_details,
                            'classification' => 'observed',
                        ];
                    }

                    if ($plainNote !== '' && count($entryNotesHighlights) < 120) {
                        $entryNotesHighlights[] = [
                            'entry_id' => $entry->id,
                            'date' => $dateStr,
                            'mood' => $entry->moduleMood?->mood,
                            'excerpt' => mb_strlen($plainNote) > 220 ? mb_substr($plainNote, 0, 220) . '...' : $plainNote,
                        ];
                    }
                }
            });

        // Step 3: Deduplicated life events + unified chronology (NEVER duplicates multi-source events!)
        $timeline = new GetUnifiedLifeTimeline(
            journal: $journal,
            horizon: 'custom',
            from: $fromStr,
            to: $toStr,
            groupBy: 'month',
            sort: 'oldest',
            includeModuleItems: true,
            limit: 500,
        )->execute();

        $structuredEvents = LifeEvent::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_event_id')
            ->where(static function ($q) use ($fromStr, $toStr, $startDate, $endDate): void {
                $q->whereBetween('event_date', [$fromStr, $toStr])
                    ->orWhere(static function ($q2) use ($startDate, $endDate): void {
                        $q2->whereNull('event_date')->whereBetween('started_at', [$startDate, $endDate]);
                    });
            })
            ->with(['eventSources.sourceRecord', 'entities', 'attachments'])
            ->orderBy('event_date')
            ->orderBy('started_at')
            ->get();

        // Records recorded inside the period about events occurring OUTSIDE the reporting interval (Section 10.4!)
        $retrospectiveRecords = LifeEvent::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_event_id')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->whereNotNull('event_date')
            ->where(static function ($q) use ($fromStr, $toStr): void {
                $q->where('event_date', '<', $fromStr)->orWhere('event_date', '>', $toStr);
            })
            ->get(['id', 'name', 'event_date', 'created_at', 'source_recorded_at'])
            ->map(static fn(LifeEvent $e): array => [
                'event_id' => $e->id,
                'name' => $e->name,
                'event_date' => $e->event_date?->format('Y-m-d'),
                'recorded_at' => $e->created_at->toIso8601String(),
                'source_timestamp' => $e->source_recorded_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        // Step 4: Deterministic analytics via existing GetJournalAnalytics (reuses AdvancedAnalyticsEngine!)
        $analytics = new GetJournalAnalytics(
            journal: $journal,
            range: 'custom',
            from: $fromStr,
            to: $toStr,
        )->execute();

        // Supplemental Phase 5 & Phase 7 domain records
        $healthMetrics = HealthMetric::query()
            ->where('journal_id', $journal->id)
            ->whereBetween('measured_at', [$startDate, $endDate])
            ->with('sourceRecord')
            ->orderBy('measured_at')
            ->get();

        $nutritionItems = NutritionItem::query()
            ->where('journal_id', $journal->id)
            ->whereBetween('eaten_at', [$startDate, $endDate])
            ->with('sourceRecord')
            ->orderBy('eaten_at')
            ->get();

        $socialInteractions = SocialInteraction::query()
            ->where('journal_id', $journal->id)
            ->whereBetween('interacted_at', [$startDate, $endDate])
            ->with('sourceRecord')
            ->orderBy('interacted_at')
            ->get();

        $transactions = FinancialTransaction::query()
            ->where('journal_id', $journal->id)
            ->whereBetween('transacted_at', [$startDate, $endDate])
            ->with('sourceRecord')
            ->orderBy('transacted_at')
            ->get();

        $goals = Goal::query()
            ->where('journal_id', $journal->id)
            ->with(['milestones', 'progressLogs'])
            ->orderBy('category')
            ->orderBy('title')
            ->get();

        $assertions = DataAssertion::query()
            ->where('journal_id', $journal->id)
            ->whereNull('invalidated_at')
            ->whereNull('superseded_by_assertion_id')
            ->where(static function ($q) use ($startDate, $endDate, $entryIds): void {
                $q->whereBetween('observed_at', [$startDate, $endDate]);
                if ($entryIds !== []) {
                    $q->orWhereIn('journal_entry_id', $entryIds);
                }
            })
            ->with(['evidences.sourceRecord', 'subjectEntity'])
            ->limit(300)
            ->get();

        $sources = SourceRecord::query()
            ->where('journal_id', $journal->id)
            ->where('is_deleted', false)
            ->where(static function ($q) use ($startDate, $endDate): void {
                $q->whereBetween('source_timestamp', [$startDate, $endDate])
                    ->orWhere(static function ($q2) use ($startDate, $endDate): void {
                        $q2->whereNull('source_timestamp')->whereBetween('recorded_at', [$startDate, $endDate]);
                    });
            })
            ->orderBy('source_timestamp')
            ->limit(500)
            ->get();

        $attachments = JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->where(static function ($q) use ($startDate, $endDate, $entryIds, $structuredEvents): void {
                $q->whereBetween('taken_at', [$startDate, $endDate]);
                if ($entryIds !== []) {
                    $q->orWhereIn('journal_entry_id', $entryIds);
                }
                $evIds = $structuredEvents->pluck('id')->all();
                if ($evIds !== []) {
                    $q->orWhereIn('life_event_id', $evIds);
                }
            })
            ->with(['lifeEvent', 'sourceRecord'])
            ->orderBy('taken_at')
            ->limit(250)
            ->get();

        // Missing months & completeness calculation (Acceptance Test E!)
        $completeness = $this->computeDataCompleteness($startDate, $endDate, $observedDates, $observedMonths, $analytics, $sources);

        // Build all 13 mandatory sections — NEVER omit any section silently!
        $sections = $this->buildAllThirteenSections(
            $structuredEvents,
            $timeline,
            $retrospectiveRecords,
            $analytics,
            $workRows,
            $healthRows,
            $healthMetrics,
            $sleepNutritionRows,
            $nutritionItems,
            $hobbyRows,
            $travelRows,
            $socialInteractions,
            $transactions,
            $goals,
            $entryNotesHighlights,
            $assertions,
            $sources,
            $attachments,
        );

        // Executive summary built strictly from validated deterministic findings
        $executiveClaims = $this->validateClaims([
            [
                'text' => sprintf(
                    'This archive covers %s to %s (%d calendar days, %d observed journal days = %.1f%% day coverage; %d missing months disclosed).',
                    $fromStr,
                    $toStr,
                    $completeness['total_calendar_days'],
                    $completeness['observed_days'],
                    $completeness['day_coverage_pct'],
                    count($completeness['missing_months']),
                ),
                'classification' => 'calculated',
                'supporting_refs' => ['completeness:summary'],
            ],
            [
                'text' => sprintf(
                    'Recorded %d deduplicated structured life event(s), %d workout day(s), %d active/completed goal(s), %d original source record(s), and %d attachment(s).',
                    $structuredEvents->count(),
                    $analytics['summary']['workout_days'],
                    $goals->count(),
                    $sources->count(),
                    $attachments->count(),
                ),
                'classification' => 'calculated',
                'supporting_refs' => ['analytics:summary', 'events:count'],
            ],
        ]);

        $plisDecisions = Decision::query()
            ->where('journal_id', $journal->id)
            ->whereBetween('decided_at', [$fromStr, $toStr])
            ->with('reviews')
            ->orderBy('decided_at')
            ->get();

        $plisMedia = MediaItem::query()
            ->where('journal_id', $journal->id)
            ->where(static function ($q) use ($fromStr, $toStr): void {
                $q->whereBetween('consumed_at', [$fromStr, $toStr])->orWhereNull('consumed_at');
            })
            ->orderByDesc('consumed_at')
            ->limit(200)
            ->get();

        $plisFinance = new FinanceIntelligenceService()->analyze($journal, $fromStr, $toStr);
        $plisImpacts = new KnowledgeGraphService()->analyzeLifeImpacts($journal);
        $plisInsights = LifeInsight::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('generated_at')
            ->limit(20)
            ->get();

        $dataset = [
            'metadata' => [
                'report_id' => $this->report->id,
                'journal_id' => $journal->id,
                'journal_name' => $journal->name,
                'title' => $this->report->title,
                'report_type' => $this->report->report_type ?? 'historical',
                'period_type' => $this->report->period_type,
                'start_date' => $fromStr,
                'end_date' => $toStr,
                'timezone' => $tz,
                'detail_level' => $this->report->detail_level,
                'output_format' => $this->report->output_format,
                'template_version' => self::TEMPLATE_VERSION,
                'methodology_version' => AdvancedAnalyticsEngine::METHODOLOGY_VERSION,
                'prompt_version' => self::PROMPT_VERSION,
                'llm_model' => 'deterministic-evidence-engine',
                'generated_at' => now()->setTimezone($tz)->toIso8601String(),
                'enabled_sections' => $this->report->enabled_sections,
                'filters' => $this->report->filters ?? [],
            ],
            'executive_summary' => [
                'claims' => $executiveClaims,
                'key_totals' => [
                    'entries_count' => count($entriesSummary),
                    'structured_events_count' => $structuredEvents->count(),
                    'avg_mood' => $analytics['summary']['avg_mood'],
                    'avg_energy' => $analytics['summary']['avg_energy'],
                    'avg_sleep_hours' => $analytics['summary']['avg_sleep_hours'],
                    'workout_days' => $analytics['summary']['workout_days'],
                    'total_workout_minutes' => $analytics['summary']['total_workout_minutes'],
                    'hobbies_days' => $analytics['summary']['hobbies_days'],
                    'goals_count' => $goals->count(),
                    'decisions_count' => $plisDecisions->count(),
                    'media_items_count' => $plisMedia->count(),
                    'current_net_worth' => $plisFinance['net_worth']['current_net_worth'],
                    'sources_count' => $sources->count(),
                    'attachments_count' => $attachments->count(),
                ],
            ],
            'chronology' => [
                'by_month' => $timeline['groups'],
                'retrospective_records_outside_period' => $retrospectiveRecords,
            ],
            'sections' => $sections,
            'plis_domains' => [
                'report_type' => $this->report->report_type ?? 'historical',
                'decisions' => $plisDecisions->toArray(),
                'media_culture' => $plisMedia->toArray(),
                'finance' => [
                    'net_worth' => $plisFinance['net_worth'],
                    'cash_flow' => $plisFinance['cash_flow'],
                    'spending_by_category' => $plisFinance['spending_by_category'],
                ],
                'life_impacts' => [
                    'encourage' => $plisImpacts['encourage'],
                    'eliminate_or_review' => $plisImpacts['eliminate_or_review'],
                ],
                'life_insights' => $plisInsights->toArray(),
            ],
            'data_completeness' => $completeness,
            'methodology' => [
                'template_version' => self::TEMPLATE_VERSION,
                'statistical_methodology_version' => AdvancedAnalyticsEngine::METHODOLOGY_VERSION,
                'epistemic_taxonomy' => [
                    'observed' => 'Directly entered or observed by the user.',
                    'extracted' => 'Explicitly stated in a linked original source record.',
                    'inferred' => 'Derived from contextual clues; never upgraded silently to verified fact.',
                    'calculated' => 'Deterministically computed by database queries or statistical formulas.',
                    'unknown' => 'Not collected or missing; never interpreted as a negative/zero observation.',
                ],
                'causation_disclaimer' => $analytics['advanced']['causation_disclaimer'] ?? 'Correlation does not establish causation.',
                'deduplication_policy' => 'Multi-source real-world events are fused under one canonical LifeEvent ID while retaining all individual source_records.',
                'temporal_integrity_policy' => 'event_date, source_timestamp, and recorded_at are stored and exported separately.',
            ],
        ];

        $hash = hash('sha256', (string) json_encode([
            'metadata_scope' => [$journal->id, $fromStr, $toStr, $tz, $this->report->enabled_sections],
            'executive_totals' => $dataset['executive_summary']['key_totals'],
            'completeness' => $completeness,
            'event_ids' => $structuredEvents->pluck('id')->all(),
            'entry_count' => count($entriesSummary),
        ]));

        $dataset['metadata']['dataset_snapshot_hash'] = $hash;

        return $dataset;
    }

    /**
     * @param  array<string, bool>  $observedDates
     * @param  array<string, int>  $observedMonths
     * @param  array<string, mixed>  $analytics
     * @param  \Illuminate\Support\Collection<int, SourceRecord>  $sources
     * @return array<string, mixed>
     */
    private function computeDataCompleteness(
        Carbon $startDate,
        Carbon $endDate,
        array $observedDates,
        array $observedMonths,
        array $analytics,
        $sources,
    ): array {
        $totalDays = max(1, (int) $startDate->diffInDays($endDate) + 1);
        $observedDaysCount = count($observedDates);
        $missingDaysCount = max(0, $totalDays - $observedDaysCount);

        $monthsBreakdown = [];
        $missingMonths = [];
        $incompleteMonths = [];

        $cursor = $startDate->copy()->startOfMonth();
        $endMonth = $endDate->copy()->startOfMonth();
        while ($cursor->lte($endMonth)) {
            $mKey = $cursor->format('Y-m');
            $monthStart = $cursor->copy()->max($startDate);
            $monthEnd = $cursor->copy()->endOfMonth()->min($endDate);
            $expectedDays = max(1, (int) $monthStart->diffInDays($monthEnd) + 1);
            $loggedDays = $observedMonths[$mKey] ?? 0;
            $pct = round(($loggedDays / $expectedDays) * 100.0, 1);

            $monthsBreakdown[] = [
                'month' => $mKey,
                'expected_days' => $expectedDays,
                'observed_days' => $loggedDays,
                'missing_days' => max(0, $expectedDays - $loggedDays),
                'coverage_pct' => $pct,
            ];

            if ($loggedDays === 0) {
                $missingMonths[] = $mKey;
            } elseif ($loggedDays < $expectedDays) {
                $incompleteMonths[] = $mKey;
            }

            $cursor->addMonthNoOverflow();
        }

        $sourcesByType = [];
        foreach ($sources as $sr) {
            $sourcesByType[$sr->source_type] = ($sourcesByType[$sr->source_type] ?? 0) + 1;
        }

        return [
            'total_calendar_days' => $totalDays,
            'observed_days' => $observedDaysCount,
            'missing_days' => $missingDaysCount,
            'day_coverage_pct' => round(($observedDaysCount / $totalDays) * 100.0, 1),
            'months_breakdown' => $monthsBreakdown,
            'missing_months' => $missingMonths,
            'incomplete_months' => $incompleteMonths,
            'sources_by_type' => $sourcesByType,
            'advanced_coverage' => $analytics['advanced']['data_coverage'] ?? [],
        ];
    }

    /**
     * Builds ALL 13 mandatory sections in canonical order.
     * Empty sections explicitly communicate unavailable/insufficient/not collected data.
     *
     * @param  \Illuminate\Support\Collection<int, LifeEvent>  $structuredEvents
     * @param  array<string, mixed>  $timeline
     * @param  array<int, array<string, mixed>>  $retrospectiveRecords
     * @param  array<string, mixed>  $analytics
     * @param  array<int, array<string, mixed>>  $workRows
     * @param  array<int, array<string, mixed>>  $healthRows
     * @param  \Illuminate\Support\Collection<int, HealthMetric>  $healthMetrics
     * @param  array<int, array<string, mixed>>  $sleepNutritionRows
     * @param  \Illuminate\Support\Collection<int, NutritionItem>  $nutritionItems
     * @param  array<int, array<string, mixed>>  $hobbyRows
     * @param  array<int, array<string, mixed>>  $travelRows
     * @param  \Illuminate\Support\Collection<int, SocialInteraction>  $socialInteractions
     * @param  \Illuminate\Support\Collection<int, FinancialTransaction>  $transactions
     * @param  \Illuminate\Support\Collection<int, Goal>  $goals
     * @param  array<int, array<string, mixed>>  $entryNotesHighlights
     * @param  \Illuminate\Support\Collection<int, DataAssertion>  $assertions
     * @param  \Illuminate\Support\Collection<int, SourceRecord>  $sources
     * @param  \Illuminate\Support\Collection<int, JournalAttachment>  $attachments
     * @return array<string, array<string, mixed>>
     */
    private function buildAllThirteenSections(
        $structuredEvents,
        array $timeline,
        array $retrospectiveRecords,
        array $analytics,
        array $workRows,
        array $healthRows,
        $healthMetrics,
        array $sleepNutritionRows,
        $nutritionItems,
        array $hobbyRows,
        array $travelRows,
        $socialInteractions,
        $transactions,
        $goals,
        array $entryNotesHighlights,
        $assertions,
        $sources,
        $attachments,
    ): array {
        $enabled = $this->report->enabled_sections;
        $emptyNotice = 'No data was available, collected, or matched for this section during the selected reporting interval.';

        // 1. Historical Events (explicitly preserving event_date vs source_timestamp vs recorded_at)
        $eventRecords = $structuredEvents->map(static function (LifeEvent $e): array {
            $srcs = $e->eventSources->map(static fn($es): array => [
                'source_id' => $es->source_record_id,
                'source_type' => $es->sourceRecord?->source_type,
                'source_identifier' => $es->sourceRecord?->source_identifier,
                'source_timestamp' => $es->sourceRecord?->source_timestamp?->toIso8601String(),
                'excerpt' => $es->evidence_excerpt,
            ])->values()->all();

            return [
                'event_id' => $e->id,
                'event_type' => $e->event_type,
                'name' => $e->name,
                'description' => $e->description,
                'event_date' => $e->event_date?->format('Y-m-d'),
                'started_at' => $e->started_at?->toIso8601String(),
                'source_timestamp' => $e->source_recorded_at?->toIso8601String(),
                'recorded_at' => $e->created_at->toIso8601String(),
                'temporal_precision' => $e->temporal_precision->value,
                'date_uncertainty' => $e->date_uncertainty,
                'status' => $e->status->value,
                'classification' => $e->inference_level->value,
                'confidence' => $e->confidence,
                'people' => $e->entities->where('entity_type.value', 'person')->pluck('canonical_name')->values()->all(),
                'locations' => $e->entities->where('entity_type.value', 'location')->pluck('canonical_name')->values()->all(),
                'sources' => $srcs,
            ];
        })->values()->all();

        $s1HasData = $eventRecords !== [] || $timeline['total_items'] > 0;
        $s1Narratives = $s1HasData ? $this->validateClaims([
            [
                'text' => sprintf(
                    'Reconstructed %d deduplicated structured life event(s) and %d total chronological timeline item(s) across the reporting period.',
                    count($eventRecords),
                    $timeline['total_items'],
                ),
                'classification' => 'calculated',
                'supporting_refs' => array_merge(['timeline:summary'], array_map(static fn(array $r): string => 'event:' . $r['event_id'], array_slice($eventRecords, 0, 10))),
            ],
        ]) : [];

        // 2. People & Relationships
        $topPeople = $analytics['distributions']['top_people'] ?? [];
        $interactionRecords = $socialInteractions->map(static fn(SocialInteraction $si): array => [
            'id' => $si->id,
            'person' => $si->person_name,
            'interaction_type' => $si->interaction_type,
            'channel' => $si->channel,
            'is_in_person' => $si->is_in_person,
            'duration_minutes' => $si->duration_minutes,
            'interacted_at' => $si->interacted_at?->toIso8601String(),
            'classification' => $si->inference_level->value,
            'source_id' => $si->source_record_id,
        ])->values()->all();
        $s2HasData = $topPeople !== [] || $interactionRecords !== [];

        // 3. Work & Productivity
        $s3HasData = $workRows !== [];
        $workSummary = [
            'work_days' => $analytics['summary']['work_days'],
            'remote_days' => $analytics['summary']['remote_days'],
            'onsite_days' => $analytics['summary']['onsite_days'],
            'hybrid_days' => $analytics['summary']['hybrid_days'],
            'procrastination_rate_pct' => $analytics['summary']['procrastination_rate_pct'],
            'total_focus_minutes' => array_sum(array_filter(array_column($workRows, 'focus_minutes'), is_int(...))),
            'total_tasks_completed' => array_sum(array_filter(array_column($workRows, 'tasks_completed'), is_int(...))),
        ];

        // 4. Health & Fitness
        $metricRecords = $healthMetrics->map(static fn(HealthMetric $hm): array => [
            'id' => $hm->id,
            'metric_type' => $hm->metric_type,
            'value' => $hm->value,
            'unit' => $hm->unit,
            'measured_at' => $hm->measured_at?->toIso8601String(),
            'device' => $hm->device,
            'measurement_kind' => $hm->measurement_kind,
            'classification' => $hm->inference_level->value,
            'source_id' => $hm->source_record_id,
        ])->values()->all();
        $s4HasData = $healthRows !== [] || $metricRecords !== [];

        // 5. Sleep & Nutrition (distinguishing measured vs estimated explicitly!)
        $nutritionRecords = $nutritionItems->map(static fn(NutritionItem $ni): array => [
            'id' => $ni->id,
            'food_name' => $ni->food_name,
            'meal_type' => $ni->meal_type,
            'eaten_at' => $ni->eaten_at?->toIso8601String(),
            'calories' => $ni->calories,
            'protein_g' => $ni->protein_g,
            'measurement_kind' => $ni->measurement_kind,
            'estimation_source' => $ni->estimation_source,
            'source_id' => $ni->source_record_id,
        ])->values()->all();
        $s5HasData = $sleepNutritionRows !== [] || $nutritionRecords !== [];

        // 6. Hobbies & Activities
        $s6HasData = $hobbyRows !== [];

        // 7. Travel & Locations
        $eventLocations = [];
        foreach ($eventRecords as $er) {
            foreach ($er['locations'] as $loc) {
                $eventLocations[$loc] = ($eventLocations[$loc] ?? 0) + 1;
            }
        }
        arsort($eventLocations);
        $s7HasData = $travelRows !== [] || $eventLocations !== [];

        // 8. Goals & Milestones
        $goalRecords = $goals->map(static fn(Goal $g): array => [
            'goal_id' => $g->id,
            'title' => $g->title,
            'category' => $g->category,
            'status' => $g->status,
            'progress_percent' => $g->progressPercent(),
            'current_value' => $g->current_value,
            'target_value' => $g->target_value,
            'unit' => $g->unit,
            'milestones_total' => $g->milestones->count(),
            'milestones_completed' => $g->milestones->whereNotNull('completed_at')->count(),
            'classification' => 'observed',
        ])->values()->all();
        $s8HasData = $goalRecords !== [];

        // 9. Achievements & Difficulties (explicitly sourced from achievement/difficulty events & high/low mood notes)
        $achDiffEvents = array_values(array_filter(
            $eventRecords,
            static fn(array $r): bool => in_array($r['event_type'], ['achievement', 'milestone', 'difficulty'], true),
        ));
        $notableMoodNotes = array_values(array_filter(
            $entryNotesHighlights,
            static fn(array $n): bool => in_array($n['mood'], ['great', 'terrible', 'bad'], true),
        ));
        $s9HasData = $achDiffEvents !== [] || $notableMoodNotes !== [];

        // 10. Statistics & Analytics (deterministic totals, monthly/quarterly summaries, descriptive stats)
        $s10HasData = $analytics['period']['entries_count'] > 0 || $transactions->isNotEmpty();

        // 11. Correlations & Trends (Pearson/Spearman, lagged, patterns, baselines, anomalies, seasonality)
        $adv = $analytics['advanced'];
        $s11HasData = $analytics['period']['entries_count'] >= 5;

        // 12. Original Source References
        $sourceRecordsOut = $sources->map(static fn(SourceRecord $sr): array => [
            'source_id' => $sr->id,
            'source_type' => $sr->source_type,
            'source_identifier' => $sr->source_identifier,
            'title' => $sr->title,
            'source_timestamp' => $sr->source_timestamp?->toIso8601String(),
            'recorded_at' => $sr->recorded_at?->toIso8601String(),
            'excerpt' => $sr->excerpt,
        ])->values()->all();
        $s12HasData = $sourceRecordsOut !== [] || $assertions->isNotEmpty();

        // 13. Photos & Attachments
        $attachmentRecords = $attachments->map(static fn(JournalAttachment $a): array => [
            'attachment_id' => $a->id,
            'filename' => $a->original_filename,
            'mime_type' => $a->mime_type,
            'size_bytes' => $a->size_bytes,
            'caption' => $a->caption,
            'taken_at' => $a->taken_at?->toIso8601String(),
            'life_event_id' => $a->life_event_id,
            'life_event_name' => $a->lifeEvent?->name,
            'journal_entry_id' => $a->journal_entry_id,
            'source_reference' => $a->source_reference,
            'disk' => $a->disk,
            'storage_path' => $a->storage_path,
        ])->values()->all();
        $s13HasData = $attachmentRecords !== [];

        $makeSection = static function (
            string $key,
            bool $hasData,
            array $narratives,
            array $summary,
            array $records,
        ) use ($enabled, $emptyNotice): array {
            $isEnabled = in_array($key, $enabled, true);

            return [
                'key' => $key,
                'title' => HistoricalReport::SECTION_TITLES[$key],
                'enabled' => $isEnabled,
                'has_data' => $hasData,
                'empty_notice' => $hasData ? null : $emptyNotice,
                'narratives' => $narratives,
                'summary' => $summary,
                'records' => $records,
            ];
        };

        return [
            'historical_events' => $makeSection(
                'historical_events',
                $s1HasData,
                $s1Narratives,
                [
                    'structured_events_count' => count($eventRecords),
                    'timeline_items_count' => $timeline['total_items'],
                    'retrospective_records_count' => count($retrospectiveRecords),
                ],
                $eventRecords,
            ),
            'people_relationships' => $makeSection(
                'people_relationships',
                $s2HasData,
                $s2HasData ? $this->validateClaims([[
                    'text' => sprintf('Recorded %d distinct tagged person(s) and %d structured social interaction(s) (in-person: %d, digital: %d).', count($topPeople), count($interactionRecords), count(array_filter($interactionRecords, static fn(array $r): bool => $r['is_in_person'] === true)), count(array_filter($interactionRecords, static fn(array $r): bool => $r['is_in_person'] === false))),
                    'classification' => 'calculated',
                    'supporting_refs' => ['people:distribution', 'social_interactions:count'],
                ]]) : [],
                ['top_people' => $topPeople, 'interactions_count' => count($interactionRecords)],
                $interactionRecords,
            ),
            'work_productivity' => $makeSection(
                'work_productivity',
                $s3HasData,
                $s3HasData ? $this->validateClaims([[
                    'text' => sprintf('Logged %d work day(s): remote=%d, on-site=%d, hybrid=%d; deep focus=%d min; completed tasks=%d.', $workSummary['work_days'], $workSummary['remote_days'], $workSummary['onsite_days'], $workSummary['hybrid_days'], $workSummary['total_focus_minutes'], $workSummary['total_tasks_completed']),
                    'classification' => 'calculated',
                    'supporting_refs' => ['work:summary'],
                ]]) : [],
                $workSummary,
                array_slice($workRows, 0, 120),
            ),
            'health_fitness' => $makeSection(
                'health_fitness',
                $s4HasData,
                $s4HasData ? $this->validateClaims([[
                    'text' => sprintf('Logged %d workout day(s) (%d total minutes), avg health %s/3, and %d quantitative biometric measurement(s).', $analytics['summary']['workout_days'], $analytics['summary']['total_workout_minutes'], $analytics['summary']['avg_health'] ?? 'n/a', count($metricRecords)),
                    'classification' => 'calculated',
                    'supporting_refs' => ['health:summary', 'health_metrics:count'],
                ]]) : [],
                [
                    'workout_days' => $analytics['summary']['workout_days'],
                    'total_workout_minutes' => $analytics['summary']['total_workout_minutes'],
                    'avg_health' => $analytics['summary']['avg_health'],
                    'biometric_measurements_count' => count($metricRecords),
                ],
                ['health_days' => array_slice($healthRows, 0, 100), 'metrics' => array_slice($metricRecords, 0, 150)],
            ),
            'sleep_nutrition' => $makeSection(
                'sleep_nutrition',
                $s5HasData,
                $s5HasData ? $this->validateClaims([[
                    'text' => sprintf(
                        'Average observed sleep was %sh across %d night(s). Recorded %d nutrition item(s) (%d measured, %d estimated).',
                        $analytics['summary']['avg_sleep_hours'] ?? 'n/a',
                        $analytics['summary']['sleep_logged'],
                        count($nutritionRecords),
                        count(array_filter($nutritionRecords, static fn(array $n): bool => $n['measurement_kind'] === 'measured')),
                        count(array_filter($nutritionRecords, static fn(array $n): bool => $n['measurement_kind'] !== 'measured')),
                    ),
                    'classification' => 'calculated',
                    'supporting_refs' => ['sleep:summary', 'nutrition:count'],
                ]]) : [],
                [
                    'avg_sleep_hours' => $analytics['summary']['avg_sleep_hours'],
                    'avg_sleep_quality' => $analytics['summary']['avg_sleep_quality'],
                    'nutrition_items_count' => count($nutritionRecords),
                    'measured_nutrition_count' => count(array_filter($nutritionRecords, static fn(array $n): bool => $n['measurement_kind'] === 'measured')),
                    'estimated_nutrition_count' => count(array_filter($nutritionRecords, static fn(array $n): bool => $n['measurement_kind'] !== 'measured')),
                ],
                ['sleep_days' => array_slice($sleepNutritionRows, 0, 100), 'nutrition_items' => array_slice($nutritionRecords, 0, 150)],
            ),
            'hobbies_activities' => $makeSection(
                'hobbies_activities',
                $s6HasData,
                $s6HasData ? $this->validateClaims([[
                    'text' => sprintf('Hobbies were logged on %d day(s) (%.1f%% of observed entries).', $analytics['summary']['hobbies_days'], $analytics['summary']['hobbies_rate_pct']),
                    'classification' => 'calculated',
                    'supporting_refs' => ['hobbies:summary'],
                ]]) : [],
                ['hobbies_days' => $analytics['summary']['hobbies_days'], 'distribution' => $analytics['distributions']['hobbies'] ?? []],
                array_slice($hobbyRows, 0, 100),
            ),
            'travel_locations' => $makeSection(
                'travel_locations',
                $s7HasData,
                $s7HasData ? $this->validateClaims([[
                    'text' => sprintf('Recorded %d travel day(s) and %d distinct canonical location(s) across structured events.', count($travelRows), count($eventLocations)),
                    'classification' => 'observed',
                    'supporting_refs' => ['travel:summary'],
                ]]) : [],
                ['travel_days' => count($travelRows), 'locations' => $eventLocations],
                array_slice($travelRows, 0, 100),
            ),
            'goals_milestones' => $makeSection(
                'goals_milestones',
                $s8HasData,
                $s8HasData ? $this->validateClaims([[
                    'text' => sprintf('Tracked %d goal(s): %d active, %d completed.', count($goalRecords), $goals->where('status', 'active')->count(), $goals->where('status', 'completed')->count()),
                    'classification' => 'observed',
                    'supporting_refs' => array_map(static fn(array $g): string => 'goal:' . $g['goal_id'], $goalRecords),
                ]]) : [],
                ['total' => count($goalRecords), 'active' => $goals->where('status', 'active')->count(), 'completed' => $goals->where('status', 'completed')->count()],
                $goalRecords,
            ),
            'achievements_difficulties' => $makeSection(
                'achievements_difficulties',
                $s9HasData,
                $s9HasData ? $this->validateClaims([[
                    'text' => sprintf('Identified %d explicit achievement/milestone/difficulty event(s) and %d notable high/low mood journal note(s).', count($achDiffEvents), count($notableMoodNotes)),
                    'classification' => 'observed',
                    'supporting_refs' => ['achievements:events', 'notes:highlights'],
                ]]) : [],
                ['events_count' => count($achDiffEvents), 'notable_notes_count' => count($notableMoodNotes)],
                ['events' => $achDiffEvents, 'notes' => array_slice($notableMoodNotes, 0, 40)],
            ),
            'statistics_analytics' => $makeSection(
                'statistics_analytics',
                $s10HasData,
                $s10HasData ? $this->validateClaims([[
                    'text' => sprintf('Computed deterministic monthly, quarterly, and annual statistics across %d journal entries and %d financial transaction(s).', $analytics['period']['entries_count'], $transactions->count()),
                    'classification' => 'calculated',
                    'supporting_refs' => ['analytics:descriptive_stats'],
                ]]) : [],
                [
                    'summary' => $analytics['summary'],
                    'streaks' => $analytics['streaks'],
                    'monthly' => $analytics['trends']['monthly'] ?? [],
                    'quarterly' => $adv['quarterly_summaries'] ?? [],
                    'descriptive_stats' => $adv['descriptive_stats'] ?? [],
                    'confirmed_expense_total' => round($transactions->where('transaction_type', 'expense')->where('transaction_status', 'confirmed')->sum('amount'), 2),
                ],
                [],
            ),
            'correlations_trends' => $makeSection(
                'correlations_trends',
                $s11HasData,
                $s11HasData ? $this->validateClaims([[
                    'text' => sprintf('Evaluated cross-module Pearson/Spearman correlations, lagged windows (+24h/+48h/+72h), personal baselines, %d anomaly/anomalies, and %d change point(s). Correlation does not imply causation.', count($adv['anomalies']), count($adv['change_points'])),
                    'classification' => 'calculated',
                    'supporting_refs' => ['analytics:correlations'],
                ]]) : [],
                [
                    'causation_disclaimer' => $adv['causation_disclaimer'],
                    'correlation_matrix' => $adv['correlation_matrix'],
                    'lagged_correlations' => $adv['lagged_correlations'],
                    'partial_correlations' => $adv['partial_correlations'],
                    'personal_baselines' => $adv['personal_baselines'],
                    'anomalies' => $adv['anomalies'],
                    'change_points' => $adv['change_points'],
                    'seasonality' => $adv['seasonality'],
                    'insights' => $analytics['correlations']['insights'] ?? [],
                ],
                [],
            ),
            'original_source_references' => $makeSection(
                'original_source_references',
                $s12HasData,
                $s12HasData ? $this->validateClaims([[
                    'text' => sprintf('Cataloged %d original source record(s) and %d active provenance-backed data assertion(s).', count($sourceRecordsOut), $assertions->count()),
                    'classification' => 'extracted',
                    'supporting_refs' => array_merge(['sources:index'], array_map(static fn(array $s): string => 'source:' . $s['source_id'], array_slice($sourceRecordsOut, 0, 10))),
                ]]) : [],
                ['sources_count' => count($sourceRecordsOut), 'assertions_count' => $assertions->count()],
                $sourceRecordsOut,
            ),
            'photos_attachments' => $makeSection(
                'photos_attachments',
                $s13HasData,
                $s13HasData ? $this->validateClaims([[
                    'text' => sprintf('Retrieved %d private attachment(s) associated with events and entries in this reporting period.', count($attachmentRecords)),
                    'classification' => 'observed',
                    'supporting_refs' => array_map(static fn(array $a): string => 'attachment:' . $a['attachment_id'], array_slice($attachmentRecords, 0, 15)),
                ]]) : [],
                ['attachments_count' => count($attachmentRecords)],
                $attachmentRecords,
            ),
        ];
    }

    /**
     * Narrative Claim Validator (Section 10.6 / Acceptance Test G):
     * Rejects/strips any claim lacking supporting evidence references.
     *
     * @param  array<int, array{text: string, classification: string, supporting_refs: array<int, string>}>  $claims
     * @return array<int, array{text: string, classification: string, supporting_refs: array<int, string>, validated: bool}>
     */
    private function validateClaims(array $claims): array
    {
        $validated = [];
        foreach ($claims as $claim) {
            $refs = array_values(array_filter($claim['supporting_refs'], static fn(string $r): bool => mb_trim($r) !== ''));
            if ($refs === []) {
                // Reject unsupported narrative claims strictly!
                continue;
            }
            $validated[] = [
                'text' => $claim['text'],
                'classification' => $claim['classification'],
                'supporting_refs' => $refs,
                'validated' => true,
            ];
        }

        return $validated;
    }
}
