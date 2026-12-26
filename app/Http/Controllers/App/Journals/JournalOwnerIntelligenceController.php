<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Http\Controllers\Controller;
use App\Models\IntelligenceBehavioralExperiment;
use App\Models\IntelligenceModelEvaluation;
use App\Models\IntelligencePredictionRecord;
use App\Models\IntelligenceScenario;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\KnowledgeValidationIssue;
use App\Models\OwnerIntelligenceFeedback;
use App\Models\OwnerIntelligenceItem;
use App\Models\OwnerIntelligencePattern;
use App\Models\OwnerIntelligenceReport;
use App\Models\OwnerIntelligenceSnapshot;
use App\Services\Intelligence\AiProviderManager;
use App\Services\Intelligence\DecisionIntelligenceService;
use App\Services\Intelligence\KnowledgeValidationService;
use App\Services\Intelligence\LifeSimulationService;
use App\Services\Intelligence\TimelineHeadlineService;
use App\Services\OwnerIntelligence\BehavioralIntelligenceService;
use App\Services\OwnerIntelligence\LifePatternDiscoveryService;
use App\Services\OwnerIntelligence\OwnerDomainRegistry;
use App\Services\OwnerIntelligence\OwnerIntelligenceEngine;
use App\Services\OwnerIntelligence\OwnerKnowledgeStore;
use App\Services\OwnerIntelligence\PersonalEvolutionService;
use App\Services\OwnerIntelligence\PredictiveIntelligenceService;
use App\Services\OwnerIntelligence\RecommendationsService;
use App\Services\OwnerIntelligence\TheMirrorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class JournalOwnerIntelligenceController extends Controller
{
    public function index(Request $request, OwnerIntelligenceEngine $engine): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $overview = $engine->getOverview($journal);

        $comparison = null;
        $compareInputs = [
            'from_a' => is_string($request->query('from_a')) ? $request->query('from_a') : now()->subYears(1)->startOfYear()->toDateString(),
            'to_a' => is_string($request->query('to_a')) ? $request->query('to_a') : now()->subYears(1)->endOfYear()->toDateString(),
            'from_b' => is_string($request->query('from_b')) ? $request->query('from_b') : now()->startOfYear()->toDateString(),
            'to_b' => is_string($request->query('to_b')) ? $request->query('to_b') : now()->toDateString(),
        ];

        if ($request->filled('from_a') && $request->filled('to_a') && $request->filled('from_b') && $request->filled('to_b')) {
            $validated = $request->validate([
                'from_a' => ['required', 'date_format:Y-m-d'],
                'to_a' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_a'],
                'from_b' => ['required', 'date_format:Y-m-d'],
                'to_b' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_b'],
            ]);
            $comparison = $engine->comparePeriods(
                $journal,
                $validated['from_a'],
                $validated['to_a'],
                $validated['from_b'],
                $validated['to_b'],
            );
            $compareInputs = $validated;
        }

        return view('app.journal.owner-intelligence.index', [
            'journal' => $journal,
            'overview' => $overview,
            'comparison' => $comparison,
            'compareInputs' => $compareInputs,
        ]);
    }

    public function domain(Request $request, string $slug, string $domain, OwnerIntelligenceEngine $engine): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        if (!OwnerDomainRegistry::isValid($domain)) {
            abort(404);
        }

        $detail = $engine->getDomainDetail($journal, $domain);
        $overview = $engine->getOverview($journal);

        return view('app.journal.owner-intelligence.domain', [
            'journal' => $journal,
            'detail' => $detail,
            'allDomains' => $overview['domains'],
        ]);
    }

    public function mirror(Request $request, TheMirrorService $mirrorService): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $reports = OwnerIntelligenceReport::query()
            ->where('journal_id', $journal->id)
            ->where('report_type', 'the_mirror')
            ->orderByDesc('version')
            ->get();

        $selectedVersion = $request->query('version');
        $activeReport = $selectedVersion !== null && is_numeric($selectedVersion)
            ? $reports->firstWhere('version', (int) $selectedVersion) ?? $reports->first()
            : $reports->first();

        $compareVersion = $request->query('compare_version');
        $versionComparison = null;
        if ($activeReport !== null && $compareVersion !== null && is_numeric($compareVersion) && (int) $compareVersion !== $activeReport->version) {
            $compareReport = $reports->firstWhere('version', (int) $compareVersion);
            if ($compareReport !== null) {
                $versionComparison = $mirrorService->compareReportVersions($compareReport, $activeReport);
            }
        }

        $evidenceDetails = [];
        if ($activeReport !== null && is_array($activeReport->evidence_references) && $activeReport->evidence_references !== []) {
            $dates = [];
            foreach ($activeReport->evidence_references as $rawDate) {
                $cleanDate = mb_trim((string) $rawDate);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $cleanDate) === 1) {
                    $dates[] = $cleanDate;
                }
            }
            $dates = array_values(array_unique($dates));

            if ($dates !== []) {
                $patternsByDate = [];
                $allPatterns = OwnerIntelligencePattern::query()
                    ->where('journal_id', $journal->id)
                    ->get(['title', 'evidence_dates']);
                foreach ($allPatterns as $pat) {
                    foreach ((array) ($pat->evidence_dates ?? []) as $pd) {
                        if (is_string($pd) && in_array($pd, $dates, true)) {
                            $patternsByDate[$pd][] = $pat->title;
                        }
                    }
                }

                $headlineService = new TimelineHeadlineService();
                $ownerSelfNames = $headlineService->ownerSelfNames($journal);
                $dateTuples = array_map(static function (string $d): int {
                    return (int) str_replace('-', '', $d);
                }, $dates);

                $entriesByDate = JournalEntry::query()
                    ->where('journal_id', $journal->id)
                    ->whereRaw('(year * 10000 + month * 100 + day) IN (' . implode(',', array_fill(0, count($dateTuples), '?')) . ')', $dateTuples)
                    ->with(['richTextNotes', 'moduleMood', 'moduleWork', 'modulePhysicalActivity', 'moduleHobbies', 'moduleTravel', 'lifeEvents', 'tags', 'people'])
                    ->get()
                    ->keyBy(static fn(JournalEntry $e): string => sprintf('%04d-%02d-%02d', $e->year, $e->month, $e->day));

                foreach ($dates as $dStr) {
                    [$yy, $mm, $dd] = array_map('intval', explode('-', $dStr));
                    $entry = $entriesByDate->get($dStr);
                    $headline = null;
                    $excerpt = null;
                    $mood = null;

                    if ($entry !== null) {
                        $plainNote = $entry->richTextNotes !== null
                            ? mb_trim(strip_tags(html_entity_decode((string) ($entry->richTextNotes->body ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
                            : '';
                        $headline = $headlineService->extractEntryHeadline($entry, $plainNote, $ownerSelfNames);
                        $excerpt = $plainNote !== '' ? $headlineService->extractCleanExcerpt($plainNote, 200) : null;
                        $mood = $entry->moduleMood?->mood;
                    }

                    $evidenceDetails[$dStr] = [
                        'date' => $dStr,
                        'url' => route('journal.entry.show', ['slug' => $journal->slug, 'year' => $yy, 'month' => $mm, 'day' => $dd]),
                        'has_entry' => $entry !== null,
                        'headline' => $headline,
                        'excerpt' => $excerpt,
                        'mood' => $mood,
                        'patterns' => array_values(array_unique($patternsByDate[$dStr] ?? [])),
                    ];
                }
            }
        }

        return view('app.journal.owner-intelligence.mirror', [
            'journal' => $journal,
            'reports' => $reports,
            'activeReport' => $activeReport,
            'versionComparison' => $versionComparison,
            'evidenceDetails' => $evidenceDetails,
        ]);
    }

    public function destroyMirror(Request $request, string $slug, int $report): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        OwnerIntelligenceReport::query()
            ->where('journal_id', $journal->id)
            ->where('report_type', 'the_mirror')
            ->whereKey($report)
            ->firstOrFail()
            ->delete();

        return redirect()
            ->route('journal.owner-intelligence.mirror', ['slug' => $journal->slug])
            ->with('status', __('Self-Analysis Report deleted.'));
    }

    public function analyze(Request $request, OwnerIntelligenceEngine $engine): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $force = $request->boolean('force', false);
        $run = $engine->runAnalysis(
            journal: $journal,
            owner: $owner,
            runType: $force ? 'full' : 'incremental',
            force: $force,
        );

        return back()->with('status', __('Owner Intelligence analysis completed in :ms ms.', [
            'ms' => (int) ($run->duration_ms ?? 0),
        ]));
    }

    public function generateMirror(Request $request, TheMirrorService $mirrorService): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $validated = $request->validate([
            'period_type' => ['nullable', 'string', 'in:' . implode(',', TheMirrorService::PERIOD_TYPES)],
            'period_from' => ['nullable', 'date_format:Y-m-d'],
            'period_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $useAi = $request->boolean('use_ai', false);
        $report = $mirrorService->generate(
            journal: $journal,
            owner: $owner,
            useAi: $useAi,
            periodType: $validated['period_type'] ?? 'all_time',
            periodFrom: $validated['period_from'] ?? null,
            periodTo: $validated['period_to'] ?? null,
        );

        return redirect()
            ->route('journal.owner-intelligence.mirror', ['slug' => $journal->slug, 'version' => $report->version])
            ->with('status', __('Generated :title.', ['title' => $report->title]));
    }

    public function storeIdentity(Request $request, OwnerKnowledgeStore $store): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $validated = $request->validate([
            'category' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'value_text' => ['required', 'string', 'max:2000'],
            'attribute_key' => ['nullable', 'string', 'max:120'],
        ]);

        $attrKey = !empty($validated['attribute_key'])
            ? Str::slug($validated['attribute_key'], '_')
            : 'declared_' . Str::slug($validated['category'] . '_' . $validated['title'], '_');

        $store->declareIdentityAttribute(
            journal: $journal,
            owner: $owner,
            category: $validated['category'],
            attributeKey: mb_substr($attrKey, 0, 120),
            title: $validated['title'],
            valueText: $validated['value_text'],
            domainKey: 'identity',
        );

        return back()->with('status', __('Self-declared identity attribute saved.'));
    }

    public function feedback(
        Request $request,
        string $slug,
        int $item,
        OwnerKnowledgeStore $store,
    ): RedirectResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $record = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($item);

        $validated = $request->validate([
            'action' => ['required', 'string', 'in:' . implode(',', OwnerIntelligenceFeedback::ACTIONS)],
            'note' => ['nullable', 'string', 'max:2000'],
            'corrected_summary' => ['nullable', 'string', 'max:5000'],
            'corrected_title' => ['nullable', 'string', 'max:255'],
        ]);

        $correctedValue = null;
        if ($validated['action'] === 'correct') {
            $correctedValue = array_filter([
                'title' => $validated['corrected_title'] ?? null,
                'summary' => $validated['corrected_summary'] ?? null,
            ], static fn(?string $v): bool => $v !== null && mb_trim($v) !== '');
        }

        $store->recordFeedback(
            journal: $journal,
            owner: $owner,
            item: $record,
            action: $validated['action'],
            note: $validated['note'] ?? null,
            correctedValue: $correctedValue,
        );

        return back()->with('status', __('Feedback recorded (:action). Original provenance preserved.', ['action' => $validated['action']]));
    }

    public function destroyItem(
        Request $request,
        string $slug,
        int $item,
        OwnerKnowledgeStore $store,
    ): RedirectResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $record = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($item);

        $store->recordFeedback($journal, $owner, $record, 'delete', 'Deleted from Owner Intelligence UI');

        return back()->with('status', __('Intelligence item and its supporting evidence deleted.'));
    }

    public function validation(Request $request, KnowledgeValidationService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $status = is_string($request->query('status')) ? $request->query('status') : 'open';
        $type = is_string($request->query('type')) ? $request->query('type') : 'all';
        $severity = is_string($request->query('severity')) ? $request->query('severity') : 'all';

        $data = $service->dashboardData($journal, $status, $type, $severity);

        return view('app.journal.owner-intelligence.validation', [
            'journal' => $journal,
            'data' => $data,
            'filters' => [
                'status' => $status,
                'type' => $type,
                'severity' => $severity,
            ],
        ]);
    }

    public function scanValidation(Request $request, KnowledgeValidationService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $result = $service->scan($journal, $owner);

        return back()->with('status', __('Validation scan complete: :created new, :updated updated, :open open issues.', [
            'created' => $result['created'],
            'updated' => $result['updated'],
            'open' => $result['open_issues_count'],
        ]));
    }

    public function resolveValidation(
        Request $request,
        string $slug,
        int $issue,
        KnowledgeValidationService $service,
    ): RedirectResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $record = KnowledgeValidationIssue::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($issue);

        $validated = $request->validate([
            'action' => ['required', 'string', 'in:' . implode(',', KnowledgeValidationIssue::RESOLUTION_ACTIONS)],
            'note' => ['nullable', 'string', 'max:2000'],
            'winning_assertion_id' => ['nullable', 'integer'],
        ]);

        $service->resolveIssue(
            issue: $record,
            user: $owner,
            action: $validated['action'],
            note: $validated['note'] ?? null,
            winningAssertionId: isset($validated['winning_assertion_id']) ? (int) $validated['winning_assertion_id'] : null,
        );

        return back()->with('status', __('Validation issue updated (:action). Original evidence preserved.', [
            'action' => $validated['action'],
        ]));
    }

    public function patterns(Request $request): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $category = is_string($request->query('category')) ? $request->query('category') : 'all';
        $lifecycle = is_string($request->query('lifecycle')) ? $request->query('lifecycle') : 'all';

        $query = OwnerIntelligencePattern::query()->where('journal_id', $journal->id);
        if ($category !== 'all' && $category !== '') {
            $query->where('pattern_category', $category);
        }
        if ($lifecycle !== 'all' && $lifecycle !== '') {
            $query->where('lifecycle_status', $lifecycle);
        }

        $patterns = $query->orderByDesc('novelty_score')->orderByDesc('occurrences_count')->get();
        $counts = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->selectRaw('lifecycle_status, COUNT(*) as cnt')
            ->groupBy('lifecycle_status')
            ->pluck('cnt', 'lifecycle_status');

        return view('app.journal.owner-intelligence.patterns', [
            'journal' => $journal,
            'patterns' => $patterns,
            'counts' => $counts,
            'filters' => [
                'category' => $category,
                'lifecycle' => $lifecycle,
            ],
        ]);
    }

    public function discoverPatterns(Request $request, LifePatternDiscoveryService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $res = $service->discover($journal, $owner);

        return back()->with('status', __('Pattern discovery finished: :discovered new, :updated updated, :dormant dormant (:days days analyzed).', [
            'discovered' => $res['discovered_count'],
            'updated' => $res['updated_count'],
            'dormant' => $res['dormant_count'],
            'days' => $res['sample_days'],
        ]));
    }

    public function updatePatternStatus(
        Request $request,
        string $slug,
        int $pattern,
        LifePatternDiscoveryService $service,
    ): RedirectResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($pattern);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', OwnerIntelligencePattern::LIFECYCLE_STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $service->transitionLifecycle($record, $validated['status'], $validated['note'] ?? null);

        return back()->with('status', __('Pattern status updated to :status.', ['status' => $validated['status']]));
    }

    public function evolution(Request $request, PersonalEvolutionService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $inputs = [
            'from_a' => is_string($request->query('from_a')) ? $request->query('from_a') : now()->subYear()->startOfYear()->toDateString(),
            'to_a' => is_string($request->query('to_a')) ? $request->query('to_a') : now()->subYear()->endOfYear()->toDateString(),
            'from_b' => is_string($request->query('from_b')) ? $request->query('from_b') : now()->startOfYear()->toDateString(),
            'to_b' => is_string($request->query('to_b')) ? $request->query('to_b') : now()->toDateString(),
            'as_of' => is_string($request->query('as_of')) && $request->query('as_of') !== '' ? $request->query('as_of') : null,
        ];

        $comparison = $service->comparePeriods($journal, $inputs['from_a'], $inputs['to_a'], $inputs['from_b'], $inputs['to_b']);
        $beliefs = $service->getBeliefEvolution($journal, $inputs['as_of']);
        $snapshots = OwnerIntelligenceSnapshot::query()
            ->where('journal_id', $journal->id)
            ->where('snapshot_type', 'evolution_snapshot')
            ->orderByDesc('version')
            ->limit(20)
            ->get();

        return view('app.journal.owner-intelligence.evolution', [
            'journal' => $journal,
            'comparison' => $comparison,
            'beliefs' => $beliefs,
            'snapshots' => $snapshots,
            'inputs' => $inputs,
        ]);
    }

    public function captureEvolutionSnapshot(Request $request, PersonalEvolutionService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'label' => ['nullable', 'string', 'max:80'],
        ]);

        $snap = $service->captureSnapshot(
            $journal,
            $owner,
            $validated['from'] ?? null,
            $validated['to'] ?? null,
            $validated['label'] ?? null,
        );

        return back()->with('status', __('Captured Evolution Snapshot v:version.', ['version' => $snap->version]));
    }

    public function storeBelief(Request $request, PersonalEvolutionService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $validated = $request->validate([
            'category' => ['required', 'string', 'in:' . implode(',', PersonalEvolutionService::KNOWLEDGE_CATEGORIES)],
            'title' => ['required', 'string', 'max:200'],
            'statement' => ['required', 'string', 'max:2000'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'attribute_key' => ['nullable', 'string', 'max:120'],
        ]);

        $service->recordKnowledgeBelief(
            $journal,
            $owner,
            $validated['category'],
            $validated['title'],
            $validated['statement'],
            'declared',
            $validated['valid_from'] ?? null,
            $validated['attribute_key'] ?? null,
        );

        return back()->with('status', __('Declared personal belief/value saved with full version history.'));
    }

    public function predictions(Request $request): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $horizon = is_string($request->query('horizon')) ? $request->query('horizon') : 'medium';

        $records = IntelligencePredictionRecord::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('predicted_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $evaluations = IntelligenceModelEvaluation::query()
            ->where('journal_id', $journal->id)
            ->orderBy('domain_category')
            ->get();

        return view('app.journal.owner-intelligence.predictions', [
            'journal' => $journal,
            'records' => $records,
            'evaluations' => $evaluations,
            'horizon' => $horizon,
        ]);
    }

    public function generatePredictions(Request $request, PredictiveIntelligenceService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate([
            'horizon_type' => ['nullable', 'string', 'in:short,medium,long'],
        ]);
        $horizon = $validated['horizon_type'] ?? 'medium';
        $created = $service->generateForecasts($journal, $request->user(), $horizon);

        return back()->with('status', __('Generated :count immutable forecasts (:horizon horizon).', [
            'count' => $created->count(),
            'horizon' => $horizon,
        ]));
    }

    public function evaluatePredictions(Request $request, PredictiveIntelligenceService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $res = $service->evaluateMaturedPredictions($journal, $request->user());

        return back()->with('status', __('Evaluation complete: :eval evaluated, :insuff insufficient outcome data.', [
            'eval' => $res['evaluated'],
            'insuff' => $res['insufficient'],
        ]));
    }

    public function behavioral(
        Request $request,
        BehavioralIntelligenceService $service,
        DecisionIntelligenceService $decisionService,
    ): View {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        return view('app.journal.owner-intelligence.behavioral', [
            'journal' => $journal,
            'behavioral' => $service->analyze($journal, $request->user()),
            'decisionAnalysis' => $decisionService->analyzeQualityAndBiases($journal),
        ]);
    }

    public function analyzeBehavioral(Request $request, BehavioralIntelligenceService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $res = $service->analyze($journal, $request->user());

        return back()->with('status', __('Behavioral analysis updated: :loops loops, :exp experiments.', [
            'loops' => $res['loops']->count(),
            'exp' => $res['experiments']->count(),
        ]));
    }

    public function updateExperiment(
        Request $request,
        string $slug,
        int $experiment,
        BehavioralIntelligenceService $service,
    ): RedirectResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = IntelligenceBehavioralExperiment::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($experiment);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', IntelligenceBehavioralExperiment::STATUSES)],
            'actual_outcome' => ['nullable', 'string', 'max:2000'],
            'outcome_rating' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        $service->updateExperiment(
            $record,
            $validated['status'],
            $validated['actual_outcome'] ?? null,
            isset($validated['outcome_rating']) ? (int) $validated['outcome_rating'] : null,
        );

        return back()->with('status', __('Experiment updated (:status).', ['status' => $validated['status']]));
    }

    public function simulations(Request $request, LifeSimulationService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $scenarios = IntelligenceScenario::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $rawCompare = $request->query('compare', []);
        $selectedCompareIds = is_array($rawCompare)
            ? array_values(array_filter(array_map('intval', $rawCompare), static fn(int $id): bool => $id > 0))
            : [];

        $comparison = count($selectedCompareIds) >= 2
            ? $service->compareScenarios($journal, $selectedCompareIds)
            : null;

        return view('app.journal.owner-intelligence.simulations', [
            'journal' => $journal,
            'scenarios' => $scenarios,
            'comparison' => $comparison,
            'selectedCompareIds' => $selectedCompareIds,
        ]);
    }

    public function runSimulation(Request $request, LifeSimulationService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'scenario_type' => ['required', 'string', 'in:' . implode(',', LifeSimulationService::SCENARIO_TYPES)],
            'simulation_method' => ['nullable', 'string', 'in:' . implode(',', IntelligenceScenario::METHODS)],
            'title' => ['nullable', 'string', 'max:255'],
            'horizon_weeks' => ['nullable', 'integer', 'min:1', 'max:520'],
            'target_days_per_week' => ['nullable', 'integer', 'min:0', 'max:7'],
            'target_sleep_hours' => ['nullable', 'numeric', 'min:4.5', 'max:10'],
            'max_heavy_days_per_week' => ['nullable', 'integer', 'min:0', 'max:7'],
            'hours_per_week' => ['nullable', 'numeric', 'min:1', 'max:35'],
            'reduction_percent' => ['nullable', 'numeric', 'min:5', 'max:80'],
            'goal_title' => ['nullable', 'string', 'max:120'],
            'focus_area' => ['nullable', 'string', 'max:120'],
        ]);

        $params = array_filter([
            'horizon_weeks' => $validated['horizon_weeks'] ?? 12,
            'target_days_per_week' => $validated['target_days_per_week'] ?? null,
            'target_social_days_per_week' => $validated['target_days_per_week'] ?? null,
            'target_sleep_hours' => $validated['target_sleep_hours'] ?? null,
            'max_heavy_days_per_week' => $validated['max_heavy_days_per_week'] ?? null,
            'hours_per_week' => $validated['hours_per_week'] ?? null,
            'reduction_percent' => $validated['reduction_percent'] ?? null,
            'goal_title' => $validated['goal_title'] ?? null,
            'focus_area' => $validated['focus_area'] ?? null,
        ], static fn(mixed $v): bool => $v !== null);

        $scenario = $service->runAndPersist(
            journal: $journal,
            owner: $request->user(),
            scenarioType: $validated['scenario_type'],
            params: $params,
            title: $validated['title'] ?? null,
            method: $validated['simulation_method'] ?? 'statistical_model',
        );

        return redirect()
            ->route('journal.owner-intelligence.simulations', ['slug' => $journal->slug])
            ->with('status', __('Scenario saved: :title.', ['title' => $scenario->title]));
    }

    public function destroySimulation(Request $request, string $slug, int $scenario): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        IntelligenceScenario::query()
            ->where('journal_id', $journal->id)
            ->whereKey($scenario)
            ->firstOrFail()
            ->delete();

        return redirect()
            ->route('journal.owner-intelligence.simulations', ['slug' => $journal->slug])
            ->with('status', __('Saved scenario deleted.'));
    }

    public function recommendations(Request $request, RecommendationsService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $horizon = (int) $request->query('horizon', 30);

        return view('app.journal.owner-intelligence.recommendations', [
            'journal' => $journal,
            'report' => $service->generate($journal, $journal->user, $horizon, false),
        ]);
    }

    public function synthesizeRecommendations(
        Request $request,
        RecommendationsService $service,
        AiProviderManager $ai,
    ): View {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate([
            'horizon' => ['nullable', 'integer', 'in:7,30,90'],
        ]);

        return view('app.journal.owner-intelligence.recommendations', [
            'journal' => $journal,
            'report' => $service->generate($journal, $journal->user, (int) ($validated['horizon'] ?? 30), true, $ai),
        ]);
    }
}
