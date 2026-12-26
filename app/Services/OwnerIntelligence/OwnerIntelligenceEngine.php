<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

use App\Models\IntelligenceBehavioralExperiment;
use App\Models\IntelligencePredictionRecord;
use App\Models\IntelligenceScenario;
use App\Models\Journal;
use App\Models\KnowledgeQualitySnapshot;
use App\Models\KnowledgeValidationIssue;
use App\Models\OwnerIntelligenceAnomaly;
use App\Models\OwnerIntelligenceCorrelation;
use App\Models\OwnerIntelligenceDomain;
use App\Models\OwnerIntelligenceItem;
use App\Models\OwnerIntelligenceModelRun;
use App\Models\OwnerIntelligencePattern;
use App\Models\OwnerIntelligencePrediction;
use App\Models\OwnerIntelligenceReport;
use App\Models\OwnerIntelligenceSnapshot;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Core orchestrator for the Owner Intelligence subsystem.
 * Consumes existing Analytics via OwnerAnalyticsBridge, runs all 12 domain analyzers,
 * persists versioned knowledge + Personal DNA snapshots, and serves dashboard/API queries.
 */
final readonly class OwnerIntelligenceEngine
{
    public const string MODEL_IDENTIFIER = 'deterministic-owner-intelligence';

    public const string MODEL_VERSION = '1.0.0';

    public function __construct(
        private OwnerAnalyticsBridge $bridge = new OwnerAnalyticsBridge(),
        private OwnerDomainAnalyzers $analyzers = new OwnerDomainAnalyzers(),
        private OwnerKnowledgeStore $store = new OwnerKnowledgeStore(),
    ) {}

    public function runAnalysis(
        Journal $journal,
        User $owner,
        string $runType = 'incremental',
        ?string $from = null,
        ?string $to = null,
        bool $force = false,
    ): OwnerIntelligenceModelRun {
        $prevLocale = app()->getLocale();
        $ownerLocale = is_string($owner->locale) && $owner->locale !== '' ? $owner->locale : null;
        if ($ownerLocale !== null && in_array($ownerLocale, (array) config('app.supported_locales', ['en', 'it', 'fr']), true)) {
            app()->setLocale($ownerLocale);
        }

        try {
            $signature = $this->bridge->computeInputSignature($journal, $from, $to);

            if (!$force && $runType === 'incremental') {
                $latestSame = OwnerIntelligenceModelRun::query()
                    ->where('journal_id', $journal->id)
                    ->where('input_signature', $signature)
                    ->where('status', 'completed')
                    ->latest('id')
                    ->first();

                if ($latestSame !== null) {
                    return $latestSame;
                }
            }

            $t0 = microtime(true);
            $run = OwnerIntelligenceModelRun::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'run_type' => $runType,
                'status' => 'running',
                'model_identifier' => self::MODEL_IDENTIFIER,
                'model_version' => self::MODEL_VERSION,
                'analysis_version' => '1.0.0',
                'input_signature' => $signature,
                'period_from' => $from,
                'period_to' => $to,
                'parameters' => ['force' => $force],
                'started_at' => now(),
            ]);

            try {
                $bridgeData = $this->bridge->gather($journal, $from, $to);
                $analyzed = $this->analyzers->analyze($journal, $owner, $bridgeData);

                $periodFrom = $bridgeData['analytics']['period']['from'] ?? $from;
                $periodTo = $bridgeData['analytics']['period']['to'] ?? $to;

                DB::transaction(function () use ($journal, $owner, $run, $analyzed, $bridgeData, $periodFrom, $periodTo): void {
                    // 1. Upsert versioned intelligence items
                    foreach ($analyzed['items'] as $itemData) {
                        $this->store->upsertItem($journal, $owner, $itemData, $run);
                    }

                    // 2. Upsert cross-domain patterns (preserving user lifecycle decisions)
                    foreach ($analyzed['patterns'] as $pat) {
                        $existingPat = OwnerIntelligencePattern::query()
                            ->where('journal_id', $journal->id)
                            ->where('pattern_key', $pat['pattern_key'])
                            ->first();
                        if ($existingPat !== null) {
                            $existingPat->update(array_merge($pat, [
                                'user_id' => $owner->id,
                                'model_run_id' => $run->id,
                                'verification_status' => $existingPat->verification_status,
                                'lifecycle_status' => $existingPat->lifecycle_status,
                            ]));
                        } else {
                            OwnerIntelligencePattern::query()->create(array_merge($pat, [
                                'journal_id' => $journal->id,
                                'user_id' => $owner->id,
                                'model_run_id' => $run->id,
                            ]));
                        }
                    }

                    // 2b. Run autonomous Life Patterns Discovery Engine
                    app(LifePatternDiscoveryService::class)->discover($journal, $owner, $run);

                    // 3. Upsert correlation references from AdvancedAnalyticsEngine
                    foreach ($analyzed['correlations'] as $corr) {
                        OwnerIntelligenceCorrelation::query()->updateOrCreate(
                            [
                                'journal_id' => $journal->id,
                                'correlation_key' => $corr['correlation_key'],
                            ],
                            array_merge($corr, [
                                'user_id' => $owner->id,
                                'model_run_id' => $run->id,
                            ]),
                        );
                    }

                    // 4. Upsert anomalies
                    foreach ($analyzed['anomalies'] as $anom) {
                        OwnerIntelligenceAnomaly::query()->updateOrCreate(
                            [
                                'journal_id' => $journal->id,
                                'anomaly_key' => $anom['anomaly_key'],
                            ],
                            array_merge($anom, [
                                'user_id' => $owner->id,
                                'model_run_id' => $run->id,
                            ]),
                        );
                    }

                    // 5. Upsert predictions
                    foreach ($analyzed['predictions'] as $pred) {
                        OwnerIntelligencePrediction::query()->updateOrCreate(
                            [
                                'journal_id' => $journal->id,
                                'prediction_key' => $pred['prediction_key'],
                            ],
                            array_merge($pred, [
                                'user_id' => $owner->id,
                                'model_run_id' => $run->id,
                                'recalculated_at' => now(),
                            ]),
                        );
                    }

                    // 6. Recompute domain coverage registry rows
                    $domainSummaries = [];
                    $totalCoverageSum = 0.0;
                    $registry = OwnerDomainRegistry::all();

                    foreach ($registry as $domainKey => $def) {
                        $domItems = OwnerIntelligenceItem::query()
                            ->where('journal_id', $journal->id)
                            ->where('domain_key', $domainKey)
                            ->where('is_current', true)
                            ->where('is_hidden', false)
                            ->get();

                        $counts = [
                            'observed' => 0,
                            'declared' => 0,
                            'inferred' => 0,
                            'calculated' => 0,
                            'validated' => 0,
                            'unknown' => 0,
                            'pending_review' => 0,
                        ];
                        $knownCount = 0;

                        foreach ($domItems as $it) {
                            $cls = $it->classification;
                            if (isset($counts[$cls])) {
                                $counts[$cls]++;
                            }
                            if ($it->missing_state === 'true' && $cls !== 'unknown') {
                                $knownCount++;
                            }
                            if ($cls === 'inferred' && $it->verification_status === 'unverified') {
                                $counts['pending_review']++;
                            }
                        }

                        $coveragePct = round(min(100.0, ($knownCount / max(1, $def['expected_attributes'])) * 100.0), 1);
                        $totalCoverageSum += $coveragePct;
                        $leadItem = $domItems->first(static fn(OwnerIntelligenceItem $i): bool => $i->classification !== 'unknown');
                        $leadSummary = $leadItem !== null && is_string($leadItem->summary)
                            ? $leadItem->summary
                            : (string) __('Insufficient journal evidence for this domain yet.');

                        OwnerIntelligenceDomain::query()->updateOrCreate(
                            [
                                'journal_id' => $journal->id,
                                'domain_key' => $domainKey,
                            ],
                            [
                                'user_id' => $owner->id,
                                'label' => $def['label'],
                                'item_count' => $domItems->count(),
                                'observed_count' => $counts['observed'],
                                'declared_count' => $counts['declared'],
                                'inferred_count' => $counts['inferred'],
                                'calculated_count' => $counts['calculated'],
                                'validated_count' => $counts['validated'],
                                'unknown_count' => $counts['unknown'],
                                'pending_review_count' => $counts['pending_review'],
                                'data_coverage_pct' => $coveragePct,
                                'summary_text' => $leadSummary,
                                'metadata' => $analyzed['domain_meta'][$domainKey] ?? null,
                                'last_analyzed_at' => now(),
                            ],
                        );

                        $domainSummaries[$domainKey] = [
                            'label' => $def['label'],
                            'coverage_pct' => $coveragePct,
                            'summary' => $leadSummary,
                            'item_count' => $domItems->count(),
                        ];
                    }

                    // 7. Persist versioned Personal DNA Snapshot
                    $prevSnap = OwnerIntelligenceSnapshot::query()
                        ->where('journal_id', $journal->id)
                        ->where('snapshot_type', 'personal_dna')
                        ->latest('version')
                        ->first();

                    $strengthsItem = OwnerIntelligenceItem::query()
                        ->where('journal_id', $journal->id)
                        ->where('attribute_key', 'observed_strengths')
                        ->where('is_current', true)
                        ->first();
                    $vulnItem = OwnerIntelligenceItem::query()
                        ->where('journal_id', $journal->id)
                        ->where('attribute_key', 'observed_vulnerabilities')
                        ->where('is_current', true)
                        ->first();

                    OwnerIntelligenceSnapshot::query()->create([
                        'journal_id' => $journal->id,
                        'user_id' => $owner->id,
                        'model_run_id' => $run->id,
                        'snapshot_type' => 'personal_dna',
                        'period_label' => ($periodFrom && $periodTo) ? "{$periodFrom} → {$periodTo}" : (string) __('All-time'),
                        'period_from' => $periodFrom,
                        'period_to' => $periodTo,
                        'version' => $prevSnap !== null ? ($prevSnap->version + 1) : 1,
                        'overall_coverage_pct' => round($totalCoverageSum / max(1, count($registry)), 1),
                        'domain_summaries' => $domainSummaries,
                        'key_characteristics' => array_slice(array_column($domainSummaries, 'summary'), 0, 5),
                        'recurring_patterns' => array_values(array_column($analyzed['patterns'], 'title')),
                        'strengths' => $strengthsItem?->structured_value['strengths'] ?? [],
                        'vulnerabilities' => $vulnItem?->structured_value['vulnerabilities'] ?? [],
                        'behavioral_tendencies' => [
                            'life_phase' => $analyzed['domain_meta']['personal_evolution']['life_phase'] ?? 'Stability',
                        ],
                        'important_changes' => is_array($bridgeData['analytics']['multi_year'] ?? null) ? array_slice($bridgeData['analytics']['multi_year'], -2) : [],
                    ]);
                });

                $run->update([
                    'status' => 'completed',
                    'period_from' => $periodFrom,
                    'period_to' => $periodTo,
                    'duration_ms' => (int) round((microtime(true) - $t0) * 1000),
                    'result_summary' => [
                        'items_processed' => count($analyzed['items']),
                        'patterns_count' => count($analyzed['patterns']),
                        'correlations_count' => count($analyzed['correlations']),
                        'anomalies_count' => count($analyzed['anomalies']),
                        'predictions_count' => count($analyzed['predictions']),
                    ],
                    'completed_at' => now(),
                ]);
            } catch (Throwable $e) {
                $run->update([
                    'status' => 'failed',
                    'duration_ms' => (int) round((microtime(true) - $t0) * 1000),
                    'error_message' => mb_substr($e->getMessage(), 0, 1000),
                    'completed_at' => now(),
                ]);

                throw $e;
            }

            return $run->fresh() ?? $run;
        } finally {
            app()->setLocale($prevLocale);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getOverview(Journal $journal): array
    {
        $domains = OwnerIntelligenceDomain::query()
            ->where('journal_id', $journal->id)
            ->get()
            ->keyBy('domain_key');

        $domainCards = [];
        foreach (OwnerDomainRegistry::all() as $key => $def) {
            $row = $domains->get($key);
            $domainCards[] = [
                'domain_key' => $key,
                'order' => $def['order'],
                'label' => $def['label'],
                'short_description' => $def['short_description'],
                'color' => $def['color'],
                'disclaimer' => $def['disclaimer'],
                'item_count' => (int) ($row ? $row->item_count : 0),
                'pending_review_count' => (int) ($row ? $row->pending_review_count : 0),
                'data_coverage_pct' => (float) ($row ? $row->data_coverage_pct : 0.0),
                'summary_text' => ($row !== null && $row->summary_text !== null) ? $row->summary_text : __('Not analyzed yet — click Run Analysis.'),
                'last_analyzed_at' => $row?->last_analyzed_at?->toIso8601String(),
                'url' => route('journal.owner-intelligence.domain', ['slug' => $journal->slug, 'domain' => $key]),
                'analytics_url' => route('journal.analytics.index', ['slug' => $journal->slug]) . '#' . $def['analytics_anchor'],
            ];
        }

        $latestDna = OwnerIntelligenceSnapshot::query()
            ->where('journal_id', $journal->id)
            ->where('snapshot_type', 'personal_dna')
            ->latest('version')
            ->first();

        $latestRun = OwnerIntelligenceModelRun::query()
            ->where('journal_id', $journal->id)
            ->where('status', 'completed')
            ->latest('id')
            ->first();

        $itemsQuery = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('is_current', true)
            ->where('is_hidden', false);

        $latestQuality = KnowledgeQualitySnapshot::query()
            ->where('journal_id', $journal->id)
            ->where('scope_type', 'knowledge_base')
            ->latest('computed_at')
            ->first();

        return [
            'kpis' => [
                'overall_coverage_pct' => (float) ($latestDna !== null ? $latestDna->overall_coverage_pct : 0.0),
                'items_count' => (clone $itemsQuery)->count(),
                'pending_hypotheses_count' => (clone $itemsQuery)->where('classification', 'inferred')->where('verification_status', 'unverified')->count(),
                'patterns_count' => OwnerIntelligencePattern::query()->where('journal_id', $journal->id)->count(),
                'correlations_count' => OwnerIntelligenceCorrelation::query()->where('journal_id', $journal->id)->count(),
                'anomalies_count' => OwnerIntelligenceAnomaly::query()->where('journal_id', $journal->id)->count(),
                'predictions_count' => OwnerIntelligencePrediction::query()->where('journal_id', $journal->id)->count(),
                'mirror_reports_count' => OwnerIntelligenceReport::query()->where('journal_id', $journal->id)->where('report_type', 'the_mirror')->count(),
            ],
            'predictive_summary' => [
                'quality_overall_score' => $latestQuality?->overall_quality_score,
                'open_validation_issues_count' => KnowledgeValidationIssue::query()->where('journal_id', $journal->id)->where('status', 'open')->count(),
                'discovered_patterns_count' => OwnerIntelligencePattern::query()->where('journal_id', $journal->id)->where('lifecycle_status', 'discovered')->count(),
                'validated_patterns_count' => OwnerIntelligencePattern::query()->where('journal_id', $journal->id)->whereIn('lifecycle_status', ['validated', 'active'])->count(),
                'active_predictions_count' => IntelligencePredictionRecord::query()->where('journal_id', $journal->id)->where('validation_status', 'pending')->where('is_sufficient_evidence', true)->count(),
                'evaluated_predictions_count' => IntelligencePredictionRecord::query()->where('journal_id', $journal->id)->where('validation_status', 'evaluated')->count(),
                'active_experiments_count' => IntelligenceBehavioralExperiment::query()->where('journal_id', $journal->id)->whereIn('status', ['suggested', 'adopted'])->count(),
                'saved_scenarios_count' => IntelligenceScenario::query()->where('journal_id', $journal->id)->count(),
            ],
            'personal_dna' => $latestDna,
            'last_run' => $latestRun,
            'domains' => $domainCards,
            'patterns' => OwnerIntelligencePattern::query()->where('journal_id', $journal->id)->orderByDesc('occurrences_count')->limit(15)->get(),
            'correlations' => OwnerIntelligenceCorrelation::query()->where('journal_id', $journal->id)->orderByDesc('sample_size')->limit(16)->get(),
            'anomalies' => OwnerIntelligenceAnomaly::query()->where('journal_id', $journal->id)->orderByDesc('detected_date')->limit(12)->get(),
            'predictions' => OwnerIntelligencePrediction::query()->where('journal_id', $journal->id)->orderByDesc('is_sufficient_evidence')->get(),
            'latest_insights' => (clone $itemsQuery)->with('evidence')->latest('updated_at')->limit(8)->get(),
            'latest_mirror' => OwnerIntelligenceReport::query()->where('journal_id', $journal->id)->where('report_type', 'the_mirror')->latest('version')->first(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getDomainDetail(Journal $journal, string $domainKey): array
    {
        $def = OwnerDomainRegistry::get($domainKey);
        if ($def === null) {
            throw new InvalidArgumentException(sprintf('Unknown domain: %s', $domainKey));
        }

        $domainRow = OwnerIntelligenceDomain::query()
            ->where('journal_id', $journal->id)
            ->where('domain_key', $domainKey)
            ->first();

        $items = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('domain_key', $domainKey)
            ->where('is_current', true)
            ->with(['evidence', 'feedback', 'previousVersions'])
            ->orderBy('is_hidden')
            ->orderByDesc('sample_size')
            ->get();

        $patterns = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->get()
            ->filter(static fn(OwnerIntelligencePattern $p): bool => in_array($domainKey, (array) ($p->related_domains ?? []), true))
            ->values();

        return [
            'domain_key' => $domainKey,
            'definition' => $def,
            'record' => $domainRow,
            'items' => $items,
            'patterns' => $patterns,
            'analytics_url' => route('journal.analytics.index', ['slug' => $journal->slug]) . '#' . $def['analytics_anchor'],
        ];
    }

    /**
     * THEN VS. NOW comparator across two arbitrary historical periods using existing Analytics.
     *
     * @return array<string, mixed>
     */
    public function comparePeriods(Journal $journal, string $fromA, string $toA, string $fromB, string $toB): array
    {
        $periodA = $this->bridge->gatherPeriodSummary($journal, $fromA, $toA);
        $periodB = $this->bridge->gatherPeriodSummary($journal, $fromB, $toB);

        $diff = static function (mixed $a, mixed $b): ?float {
            if (!is_numeric($a) || !is_numeric($b)) {
                return null;
            }

            return round((float) $b - (float) $a, 2);
        };

        $sA = $periodA['summary'];
        $sB = $periodB['summary'];

        return [
            'then' => $periodA,
            'now' => $periodB,
            'deltas' => [
                'mood' => $diff($sA['avg_mood'] ?? null, $sB['avg_mood'] ?? null),
                'energy' => $diff($sA['avg_energy'] ?? null, $sB['avg_energy'] ?? null),
                'sleep_hours' => $diff($sA['avg_sleep_hours'] ?? null, $sB['avg_sleep_hours'] ?? null),
                'workout_days' => (int) ($sB['workout_days'] ?? 0) - (int) ($sA['workout_days'] ?? 0),
                'hobbies_days' => (int) ($sB['hobbies_days'] ?? 0) - (int) ($sA['hobbies_days'] ?? 0),
                'procrastination_rate_pct' => $diff($sA['procrastination_rate_pct'] ?? null, $sB['procrastination_rate_pct'] ?? null),
            ],
            'missing_data_note' => ($periodA['entries_count'] === 0 || $periodB['entries_count'] === 0)
                ? __('One or both periods have zero recorded entries — missing periods are never imputed as zero/negative.')
                : null,
        ];
    }
}
