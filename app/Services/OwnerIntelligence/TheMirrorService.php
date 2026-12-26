<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

use App\Models\IntelligenceBehavioralExperiment;
use App\Models\IntelligenceBehavioralLoop;
use App\Models\IntelligenceModelEvaluation;
use App\Models\IntelligencePredictionRecord;
use App\Models\IntelligenceScenario;
use App\Models\Journal;
use App\Models\KnowledgeQualitySnapshot;
use App\Models\KnowledgeValidationIssue;
use App\Models\OwnerIntelligenceItem;
use App\Models\OwnerIntelligencePattern;
use App\Models\OwnerIntelligenceReport;
use App\Models\OwnerIntelligenceSnapshot;
use App\Models\User;
use App\Services\Intelligence\AiProviderManager;
use App\Services\Intelligence\DecisionIntelligenceService;
use App\Services\Ml\Domains\OwnerMlIntegrationService;
use Illuminate\Support\Carbon;

/**
 * Generates immutable 20-section Self-Analysis Reports consuming verified outputs from
 * Owner Intelligence, Knowledge Validation, Life Patterns Discovery, Personal Evolution,
 * Predictive Intelligence, Behavioral & Decision Intelligence, and Life Simulations.
 * Strictly separates Observations, Interpretations, Hypotheses, and Recommendations.
 *
 * Legacy internal class name and report_type (`the_mirror`) are retained for API compatibility (ADR-003).
 */
final readonly class TheMirrorService
{
    public const array PERIOD_TYPES = [
        'daily',
        'weekly',
        'monthly',
        'quarterly',
        'annual',
        'multi_year',
        'all_time',
        'custom',
    ];

    public function __construct(
        private AiProviderManager $ai = new AiProviderManager(),
        private DecisionIntelligenceService $decisionService = new DecisionIntelligenceService(),
        private OwnerMlIntegrationService $mlIntegration = new OwnerMlIntegrationService(),
    ) {}

    public function generate(
        Journal $journal,
        User $owner,
        bool $useAi = false,
        string $periodType = 'all_time',
        ?string $periodFrom = null,
        ?string $periodTo = null,
    ): OwnerIntelligenceReport {
        $prevLocale = app()->getLocale();
        $ownerLocale = is_string($owner->locale) && $owner->locale !== '' ? $owner->locale : null;
        if ($ownerLocale !== null && in_array($ownerLocale, (array) config('app.supported_locales', ['en', 'it', 'fr']), true)) {
            app()->setLocale($ownerLocale);
        }

        try {
            $resolvedPeriodType = in_array($periodType, self::PERIOD_TYPES, true) ? $periodType : 'all_time';
            [$resolvedFrom, $resolvedTo] = $this->resolvePeriodWindow($resolvedPeriodType, $periodFrom, $periodTo);

            $dna = OwnerIntelligenceSnapshot::query()
                ->where('journal_id', $journal->id)
                ->where('snapshot_type', 'personal_dna')
                ->latest('version')
                ->first();

            $evolutionSnap = OwnerIntelligenceSnapshot::query()
                ->where('journal_id', $journal->id)
                ->where('snapshot_type', 'evolution_snapshot')
                ->latest('version')
                ->first();

            $items = OwnerIntelligenceItem::query()
                ->where('journal_id', $journal->id)
                ->where('is_current', true)
                ->where('is_hidden', false)
                ->get()
                ->keyBy('attribute_key');

            $patterns = OwnerIntelligencePattern::query()
                ->where('journal_id', $journal->id)
                ->get();

            $qualitySnap = KnowledgeQualitySnapshot::query()
                ->where('journal_id', $journal->id)
                ->where('scope_type', 'knowledge_base')
                ->latest('computed_at')
                ->first();
            $openIssuesCount = KnowledgeValidationIssue::query()
                ->where('journal_id', $journal->id)
                ->where('status', 'open')
                ->count();

            $predictions = IntelligencePredictionRecord::query()
                ->where('journal_id', $journal->id)
                ->orderByDesc('predicted_at')
                ->limit(40)
                ->get();
            $modelEvals = IntelligenceModelEvaluation::query()
                ->where('journal_id', $journal->id)
                ->get();

            $loops = IntelligenceBehavioralLoop::query()
                ->where('journal_id', $journal->id)
                ->orderByDesc('frequency_count')
                ->limit(20)
                ->get();
            $experiments = IntelligenceBehavioralExperiment::query()
                ->where('journal_id', $journal->id)
                ->orderByDesc('id')
                ->limit(15)
                ->get();

            $scenarios = IntelligenceScenario::query()
                ->where('journal_id', $journal->id)
                ->orderByDesc('created_at')
                ->limit(5)
                ->get();

            $decisionAnalysis = $this->decisionService->analyzeQualityAndBiases($journal);
            $mlSummary = $this->mlIntegration->summarizeForSelfAnalysis($journal);

            /** @var array<int, string> $strengths */
            $strengths = array_values((array) ($items->get('observed_strengths')?->structured_value['strengths'] ?? []));
            /** @var array<int, string> $vulnerabilities */
            $vulnerabilities = array_values((array) ($items->get('observed_vulnerabilities')?->structured_value['vulnerabilities'] ?? []));
            $contradictions = $patterns->where('pattern_type', 'self_contradiction')->values();
            $blindSpots = $patterns->where('pattern_type', 'blind_spot')->values();
            $chains = $patterns->whereIn('pattern_type', ['behavioral_chain', 'emotional_sequence'])->values();
            $discovered = $patterns->where('lifecycle_status', 'discovered')->values();
            $evolution = $items->get('latest_year_shift');
            $goals = $items->get('goals_portfolio_summary');
            $identityItems = OwnerIntelligenceItem::query()
                ->where('journal_id', $journal->id)
                ->where('domain_key', 'identity')
                ->where('is_current', true)
                ->where('is_hidden', false)
                ->limit(10)
                ->get();
            $emotionalItem = $items->get('emotional_overview') ?? OwnerIntelligenceItem::query()
                ->where('journal_id', $journal->id)
                ->where('domain_key', 'emotional')
                ->where('is_current', true)
                ->first();
            $socialItem = OwnerIntelligenceItem::query()
                ->where('journal_id', $journal->id)
                ->where('domain_key', 'social')
                ->where('is_current', true)
                ->first();
            $productivityItem = OwnerIntelligenceItem::query()
                ->where('journal_id', $journal->id)
                ->where('domain_key', 'productivity')
                ->where('is_current', true)
                ->first();
            $physicalItem = OwnerIntelligenceItem::query()
                ->where('journal_id', $journal->id)
                ->where('domain_key', 'physical')
                ->where('is_current', true)
                ->first();
            $posHabits = $items->filter(static fn(OwnerIntelligenceItem $i): bool => $i->category === 'positive_habit' && $i->missing_state === 'true')->values();
            $negHabits = $items->filter(static fn(OwnerIntelligenceItem $i): bool => $i->category === 'negative_habit_watch' && $i->missing_state === 'true')->values();

            $coveragePct = $dna !== null ? (float) $dna->overall_coverage_pct : 0.0;
            $baseConf = $coveragePct >= 60.0 ? 'high' : ($coveragePct >= 25.0 ? 'moderate' : ($coveragePct > 0.0 ? 'low' : 'insufficient'));

            $decisionObs = [];
            if ($decisionAnalysis['total_decisions'] > 0) {
                $decisionObs[] = (string) __(':total decisions tracked (:reviewed reviewed, :overdue overdue reviews).', [
                    'total' => $decisionAnalysis['total_decisions'],
                    'reviewed' => $decisionAnalysis['reviewed_count'],
                    'overdue' => $decisionAnalysis['overdue_reviews_count'],
                ]);
                if ($decisionAnalysis['expectation_accuracy_pct'] !== null) {
                    $decisionObs[] = (string) __('Expectation accuracy: :pct% · Avg outcome score: :score.', [
                        'pct' => $decisionAnalysis['expectation_accuracy_pct'],
                        'score' => $decisionAnalysis['avg_outcome_score'] ?? '—',
                    ]);
                }
            }
            $decisionHyp = array_map(
                static fn(array $b): string => (string) ($b['hypothesis_statement'] ?? $b['title'] ?? ''),
                (array) ($decisionAnalysis['bias_hypotheses'] ?? []),
            );

            $predObs = $predictions->map(static function (IntelligencePredictionRecord $p): string {
                if (!$p->is_sufficient_evidence) {
                    return "{$p->category} / {$p->subject_metric}: " . (string) __('Insufficient historical evidence to generate a reliable prediction.');
                }

                return "{$p->category} / {$p->subject_metric} ({$p->horizon_type}): {$p->statement} [{$p->validation_status}]";
            })->take(8)->all();
            $driftFlagged = $modelEvals->where('drift_detected', true)->count();

            $sections = [
                $this->section(
                    1,
                    'identity_profile',
                    (string) __('Identity & current profile'),
                    $identityItems->map(static fn(OwnerIntelligenceItem $i): string => "{$i->title}: {$i->summary}")->all()
                        ?: [(string) __('No self-declared or verified identity attributes recorded yet.')],
                    [],
                    [],
                    [(string) __('Record explicit personal values, priorities, and goals under Personal Evolution to strengthen baseline context.')],
                    $identityItems->isNotEmpty() ? 'moderate' : 'insufficient',
                ),
                $this->section(
                    2,
                    'psychological_emotional_trends',
                    (string) __('Psychological & emotional trends'),
                    $emotionalItem !== null && is_string($emotionalItem->summary) ? [$emotionalItem->summary] : [(string) __('Insufficient emotional records for trend summary.')],
                    [],
                    [(string) __('Mood and energy baselines reflect observational self-reports, never clinical diagnoses.')],
                    [(string) __('Review seasonal and weekly swings in Analytics to identify recurring emotional triggers.')],
                    $emotionalItem !== null ? $baseConf : 'insufficient',
                ),
                $this->section(
                    3,
                    'behavioral_patterns',
                    (string) __('Behavioral patterns & loops'),
                    array_merge(
                        $loops->map(static fn(IntelligenceBehavioralLoop $l): string => "{$l->title} ({$l->habit_status}): {$l->trigger_description} → {$l->behavior_description}")->take(6)->all(),
                        $chains->map(static fn(OwnerIntelligencePattern $p): string => "{$p->title}: {$p->description}")->take(4)->all(),
                    ) ?: [(string) __('No behavioral loops or recurring sequences surfaced yet.')],
                    [],
                    array_merge(
                        [(string) __('Interrupting the earliest trigger step is typically easier than correcting downstream mood or energy dips.')],
                        $mlSummary['behavioral_hypotheses'],
                    ),
                    [(string) __('Open Behavioral & Decisions to inspect full trigger → context → behavior → consequence chains.')],
                    ($loops->isNotEmpty() || $chains->isNotEmpty()) ? 'moderate' : 'insufficient',
                ),
                $this->section(
                    4,
                    'strengths',
                    (string) __('Strengths'),
                    $strengths !== [] ? $strengths : [(string) __('Insufficient longitudinal evidence to identify clear strengths yet.')],
                    $strengths !== [] ? [(string) __('Repeated consistency across tracked periods suggests durable baseline habits.')] : [],
                    [],
                    [(string) __('Protect the routines underpinning these observed strengths during high-stress weeks.')],
                    $strengths !== [] ? $baseConf : 'insufficient',
                ),
                $this->section(
                    5,
                    'vulnerabilities',
                    (string) __('Vulnerabilities'),
                    $vulnerabilities !== [] ? $vulnerabilities : [(string) __('No persistent vulnerability surpassed evidentiary thresholds in the current window.')],
                    [],
                    $vulnerabilities !== [] ? [(string) __('Observed vulnerabilities may compound when sleep debt and high workload coincide.')] : [],
                    $vulnerabilities !== [] ? [(string) __('Address the highest-frequency bottleneck with one small, measurable adjustment before adding new goals.')] : [],
                    $vulnerabilities !== [] ? $baseConf : 'low',
                ),
                $this->section(
                    6,
                    'recurring_problems',
                    (string) __('Recurring problems'),
                    $negHabits->map(static fn(OwnerIntelligenceItem $i): string => "{$i->title}: {$i->summary}")->all()
                        ?: [(string) __('No recurring negative habit watch items flagged.')],
                    [],
                    [(string) __('Higher frequency on watch-list behaviors warrants checking next-day energy/mood impacts rather than assuming harm.')],
                    [(string) __('Use lagged correlations in Analytics to verify next-day impacts objectively.')],
                    $negHabits->isNotEmpty() ? 'moderate' : 'low',
                ),
                $this->section(
                    7,
                    'positive_developments',
                    (string) __('Positive developments'),
                    array_merge(
                        $posHabits->map(static fn(OwnerIntelligenceItem $i): string => "{$i->title}: {$i->summary}")->all(),
                        $evolution !== null && (($evolution->structured_value['mood_delta'] ?? 0) > 0) ? [(string) $evolution->summary] : [],
                    ) ?: [(string) __('Insufficient comparative evidence showing clear positive shifts yet.')],
                    [],
                    [(string) __('Sustained positive habits tend to stabilize energy and mood baselines (observational).')],
                    [(string) __('Review trend charts in Analytics to identify days where positive habits held firm.')],
                    $posHabits->isNotEmpty() ? 'moderate' : 'low',
                ),
                $this->section(
                    8,
                    'negative_developments',
                    (string) __('Negative developments'),
                    $evolution !== null && (($evolution->structured_value['mood_delta'] ?? 0) < 0)
                        ? [(string) $evolution->summary]
                        : [(string) __('No clear year-over-year regression flagged on headline wellbeing metrics.')],
                    [],
                    [],
                    [(string) __('Check Personal Anomalies to isolate when any downward shift began.')],
                    $evolution !== null ? 'moderate' : 'low',
                ),
                $this->section(
                    9,
                    'intentions_vs_actions',
                    (string) __('Intentions vs actions'),
                    $contradictions->map(static fn(OwnerIntelligencePattern $p): string => "{$p->title} — {$p->description}")->all()
                        ?: ($goals !== null && is_string($goals->summary) ? [$goals->summary] : [(string) __('No intent-vs-action contradictions detected with current evidence.')]),
                    [],
                    [(string) __('Divergences between declared ratings and written notes often reflect fatigue, politeness bias, or shifting priorities.')],
                    [(string) __('Re-read dated evidence entries referenced in Self-Contradiction patterns before resetting goals.')],
                    $contradictions->isNotEmpty() ? 'moderate' : 'low',
                ),
                $this->section(
                    10,
                    'personal_evolution',
                    (string) __('Personal evolution'),
                    $evolutionSnap !== null
                        ? [(string) __('Latest evolution snapshot v:v (:label).', ['v' => $evolutionSnap->version, 'label' => $evolutionSnap->period_label])]
                        : [(string) __('No longitudinal evolution snapshots captured yet.')],
                    [],
                    [(string) __('Compare tracking coverage across periods before interpreting metric deltas as true personal change.')],
                    [(string) __('Use Personal Evolution to inspect two historical windows side by side with methodology warnings.')],
                    $evolutionSnap !== null ? 'moderate' : 'insufficient',
                ),
                $this->section(
                    11,
                    'social_relational_evolution',
                    (string) __('Social & relational evolution'),
                    $socialItem !== null && is_string($socialItem->summary) ? [$socialItem->summary] : [(string) __('Insufficient social interaction data for relational trend summary.')],
                    [],
                    [(string) __('Associations measure your reported mood/energy context only and never judge other people.')],
                    [(string) __('Review People Intelligence for documented interaction timelines.')],
                    $socialItem !== null ? $baseConf : 'insufficient',
                ),
                $this->section(
                    12,
                    'productivity_professional_evolution',
                    (string) __('Productivity & professional evolution'),
                    $productivityItem !== null && is_string($productivityItem->summary) ? [$productivityItem->summary] : [(string) __('Insufficient work/focus data recorded yet.')],
                    [],
                    [],
                    [(string) __('Cap consecutive heavy-load days where feasible and inspect procrastination correlations in Analytics.')],
                    $productivityItem !== null ? $baseConf : 'insufficient',
                ),
                $this->section(
                    13,
                    'health_lifestyle_trends',
                    (string) __('Health & lifestyle trends'),
                    $physicalItem !== null && is_string($physicalItem->summary) ? [$physicalItem->summary] : [(string) __('Insufficient physical activity and sleep data recorded yet.')],
                    [],
                    [],
                    [(string) __('Track sleep duration and workouts consistently to improve predictive reliability.')],
                    $physicalItem !== null ? $baseConf : 'insufficient',
                ),
                $this->section(
                    14,
                    'goal_progress',
                    (string) __('Goal progress'),
                    $goals !== null && is_string($goals->summary) ? [$goals->summary] : [(string) __('No active or historical goals tracked yet.')],
                    [],
                    [],
                    [(string) __('Pair each active goal with one weekly time-allocation scenario in Life Simulations.')],
                    $goals !== null ? 'moderate' : 'insufficient',
                ),
                $this->section(
                    15,
                    'decisions_and_outcomes',
                    (string) __('Decisions & outcomes'),
                    $decisionObs !== [] ? $decisionObs : [(string) __('No reviewed decisions available to evaluate expectation accuracy yet.')],
                    [],
                    $decisionHyp,
                    [(string) __('Complete overdue 30/90/180-day decision reviews to calibrate confidence.')],
                    $decisionAnalysis['reviewed_count'] >= 3 ? 'moderate' : ($decisionAnalysis['total_decisions'] > 0 ? 'low' : 'insufficient'),
                ),
                $this->section(
                    16,
                    'newly_discovered_patterns',
                    (string) __('Newly discovered patterns'),
                    $discovered->map(static fn(OwnerIntelligencePattern $p): string => "[{$p->pattern_category}] {$p->title} — {$p->description}")->take(8)->all()
                        ?: [(string) __('No newly discovered patterns awaiting review.')],
                    [],
                    [(string) __('Newly discovered patterns remain provisional until reviewed and validated.')],
                    [(string) __('Open Life Patterns to validate, reject, or inspect contradictory observations.')],
                    $discovered->isNotEmpty() ? 'moderate' : 'low',
                ),
                $this->section(
                    17,
                    'predictive_insights',
                    (string) __('Predictive insights'),
                    $predObs !== [] ? $predObs : [(string) __('Insufficient historical evidence to generate a reliable prediction.')],
                    $driftFlagged > 0 ? [(string) __(':count predictive evaluation(s) flagged potential drift.', ['count' => $driftFlagged])] : [],
                    array_merge(
                        [(string) __('Statistical forecasts reflect historical continuity and are evaluated automatically after each horizon matures.')],
                        $mlSummary['predictive_hypotheses'],
                    ),
                    [(string) __('Review Predictions to compare forecasts against actual outcomes.')],
                    $predictions->where('is_sufficient_evidence', true)->isNotEmpty() ? 'moderate' : 'insufficient',
                ),
                $this->section(
                    18,
                    'blind_spots_overlooked',
                    (string) __('Blind spots & overlooked issues'),
                    array_merge(
                        $blindSpots->map(static fn(OwnerIntelligencePattern $p): string => "{$p->title}: {$p->description}")->all(),
                        $openIssuesCount > 0 ? [(string) __(':count open knowledge validation issue(s) pending review.', ['count' => $openIssuesCount])] : [],
                    ) ?: [(string) __('No unaddressed blind spots or critical validation gaps flagged.')],
                    [],
                    array_merge(
                        [(string) __('Repeatedly draining contexts can normalize over time without objective baseline comparisons.')],
                        $mlSummary['anomaly_hypotheses'],
                    ),
                    [(string) __('Resolve open validation conflicts before relying on derived forecasts.')],
                    ($blindSpots->isNotEmpty() || $openIssuesCount > 0) ? 'moderate' : 'low',
                ),
                $this->section(
                    19,
                    'contradictions',
                    (string) __('Contradictions'),
                    $contradictions->map(static fn(OwnerIntelligencePattern $p): string => "{$p->title}: {$p->description}")->all()
                        ?: [(string) __('No explicit contradictions flagged in the current evidence window.')],
                    [],
                    [],
                    [(string) __('Check Knowledge Validation for conflicting assertions across multiple sources.')],
                    $contradictions->isNotEmpty() ? 'moderate' : 'low',
                ),
                $this->section(
                    20,
                    'recommended_attention',
                    (string) __('Recommended areas of attention'),
                    array_filter([
                        $vulnerabilities !== [] ? $vulnerabilities[0] : null,
                        $qualitySnap !== null ? (string) __('Data Quality — Completeness: :c% · Validation: :v% · Consistency: :s%.', [
                            'c' => number_format($qualitySnap->completeness_score, 1),
                            'v' => number_format($qualitySnap->validation_score, 1),
                            's' => number_format($qualitySnap->consistency_score, 1),
                        ]) : null,
                        $scenarios->isNotEmpty() ? (string) __(':n saved What-If scenario(s) available for side-by-side comparison.', ['n' => $scenarios->count()]) : null,
                    ]) ?: [(string) __('Focus on increasing domain tracking coverage so higher-confidence assessments become possible.')],
                    [],
                    [],
                    array_values(array_filter([
                        (string) __('Pick one concrete behavioral experiment for the next 14 days and generate a new Self-Analysis Report afterwards to compare.'),
                        $experiments->where('status', 'suggested')->isNotEmpty()
                            ? (string) __(':n suggested experiment(s) await your adoption or dismissal in Behavioral & Decisions.', ['n' => $experiments->where('status', 'suggested')->count()])
                            : null,
                    ])),
                    $baseConf,
                ),
            ];

            $generationMode = 'deterministic';
            $modelIdentifier = OwnerIntelligenceEngine::MODEL_IDENTIFIER;
            $narrativeSummary = (string) __('Generated deterministically from verified journal analytics, validation quality scores, discovered patterns, evolution snapshots, predictions, behavioral loops, and saved scenarios. Every section strictly separates observations from hypotheses.');

            if ($useAi && $journal->local_llm_enabled) {
                $aiLang = app()->getLocale() === 'it' ? ' ALWAYS write in Italian.' : '';
                $sys = 'You are an honest, direct, non-judgmental, evidence-grounded executive self-analysis analyst. Never invent data or numbers. Never give clinical diagnoses.' . $aiLang;
                $prompt = "Write a concise, unfiltered executive reflection (max 250 words) strictly based on these precomputed sections:\n" . json_encode($sections, JSON_UNESCAPED_UNICODE);
                $aiRes = $this->ai->generate($journal, $sys, $prompt, 'report_generation', false, $owner->id);
                if ($aiRes['ok'] && $aiRes['text'] !== null && mb_trim($aiRes['text']) !== '') {
                    $narrativeSummary = mb_trim($aiRes['text']);
                    $generationMode = 'hybrid_ai';
                    $modelIdentifier = $aiRes['provider'] . ':' . $aiRes['model'];
                }
            }

            $prev = OwnerIntelligenceReport::query()
                ->where('journal_id', $journal->id)
                ->where('report_type', 'the_mirror')
                ->latest('version')
                ->first();

            $newVersion = $prev !== null ? ($prev->version + 1) : 1;

            return OwnerIntelligenceReport::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'model_run_id' => $dna?->model_run_id,
                'report_type' => 'the_mirror',
                'title' => (string) __('Self-Analysis Report v:version', ['version' => $newVersion]),
                'period_from' => $resolvedFrom ?? $dna?->period_from,
                'period_to' => $resolvedTo ?? $dna?->period_to,
                'version' => $newVersion,
                'generation_mode' => $generationMode,
                'model_identifier' => $modelIdentifier,
                'sections' => $sections,
                'evidence_references' => $patterns->pluck('evidence_dates')->flatten()->filter()->unique()->values()->take(30)->all(),
                'narrative_summary' => $narrativeSummary,
                'metadata' => [
                    'period_type' => $resolvedPeriodType,
                    'overall_coverage_pct' => $coveragePct,
                    'data_quality_overall' => $qualitySnap?->overall_quality_score,
                    'open_validation_issues_count' => $openIssuesCount,
                    'discovered_patterns_count' => $discovered->count(),
                    'active_predictions_count' => $predictions->where('is_sufficient_evidence', true)->count(),
                    'ml_active_models_count' => $mlSummary['active_models'],
                    'sections_count' => count($sections),
                ],
                'generated_at' => now(),
            ]);
        } finally {
            app()->setLocale($prevLocale);
        }
    }

    /**
     * Compare two immutable Self-Analysis Report versions belonging to the same journal.
     *
     * @return array<string, mixed>
     */
    public function compareReportVersions(OwnerIntelligenceReport $reportA, OwnerIntelligenceReport $reportB): array
    {
        $covA = (float) ($reportA->metadata['overall_coverage_pct'] ?? 0.0);
        $covB = (float) ($reportB->metadata['overall_coverage_pct'] ?? 0.0);

        $mapA = [];
        foreach ((array) ($reportA->sections ?? []) as $sec) {
            $k = (string) ($sec['key'] ?? ('sec_' . ($sec['number'] ?? '0')));
            $mapA[$k] = $sec;
        }

        $changes = [];
        foreach ((array) ($reportB->sections ?? []) as $secB) {
            $k = (string) ($secB['key'] ?? ('sec_' . ($secB['number'] ?? '0')));
            $secA = $mapA[$k] ?? null;

            $obsA = array_values(array_map('strval', (array) ($secA['observations'] ?? [])));
            $obsB = array_values(array_map('strval', (array) ($secB['observations'] ?? [])));
            $added = array_values(array_diff($obsB, $obsA));
            $removed = array_values(array_diff($obsA, $obsB));
            $confA = $secA['confidence'] ?? null;
            $confB = $secB['confidence'] ?? null;

            if ($added !== [] || $removed !== [] || $confA !== $confB) {
                $changes[] = [
                    'number' => $secB['number'] ?? null,
                    'key' => $k,
                    'question' => (string) ($secB['question'] ?? $k),
                    'confidence_from' => $confA,
                    'confidence_to' => $confB,
                    'added_observations' => $added,
                    'removed_observations' => $removed,
                ];
            }
        }

        return [
            'from_version' => $reportA->version,
            'to_version' => $reportB->version,
            'coverage_from' => $covA,
            'coverage_to' => $covB,
            'coverage_delta' => round($covB - $covA, 1),
            'changed_sections_count' => count($changes),
            'changed_sections' => $changes,
        ];
    }

    /**
     * @param  array<int, string>  $observations
     * @param  array<int, string>  $interpretations
     * @param  array<int, string>  $hypotheses
     * @param  array<int, string>  $recommendations
     * @return array<string, mixed>
     */
    private function section(
        int $number,
        string $key,
        string $question,
        array $observations,
        array $interpretations,
        array $hypotheses,
        array $recommendations,
        string $confidence,
    ): array {
        return [
            'number' => $number,
            'key' => $key,
            'question' => $question,
            'confidence' => $confidence,
            'observations' => array_values($observations),
            'interpretations' => array_values($interpretations),
            'hypotheses' => array_values($hypotheses),
            'recommendations' => array_values($recommendations),
        ];
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function resolvePeriodWindow(string $periodType, ?string $periodFrom, ?string $periodTo): array
    {
        if ($periodType === 'custom' && $periodFrom !== null && $periodTo !== null) {
            return [$periodFrom, $periodTo];
        }

        $today = Carbon::today()->toDateString();

        return match ($periodType) {
            'daily' => [$today, $today],
            'weekly' => [Carbon::today()->subDays(6)->toDateString(), $today],
            'monthly' => [Carbon::today()->subDays(29)->toDateString(), $today],
            'quarterly' => [Carbon::today()->subDays(89)->toDateString(), $today],
            'annual' => [Carbon::today()->subDays(364)->toDateString(), $today],
            default => [$periodFrom, $periodTo],
        };
    }
}
