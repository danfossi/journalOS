<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\RecalculateOwnerIntelligenceJob;
use App\Models\IntelligenceBehavioralExperiment;
use App\Models\IntelligenceModelEvaluation;
use App\Models\IntelligencePredictionRecord;
use App\Models\IntelligenceScenario;
use App\Models\Journal;
use App\Models\KnowledgeValidationIssue;
use App\Models\OwnerIntelligenceAnomaly;
use App\Models\OwnerIntelligenceCorrelation;
use App\Models\OwnerIntelligenceDomain;
use App\Models\OwnerIntelligenceFeedback;
use App\Models\OwnerIntelligenceItem;
use App\Models\OwnerIntelligencePattern;
use App\Models\OwnerIntelligencePrediction;
use App\Models\OwnerIntelligenceReport;
use App\Models\OwnerIntelligenceSnapshot;
use App\Services\Intelligence\DecisionIntelligenceService;
use App\Services\Intelligence\KnowledgeValidationService;
use App\Services\Intelligence\LifeSimulationService;
use App\Services\OwnerIntelligence\BehavioralIntelligenceService;
use App\Services\OwnerIntelligence\LifePatternDiscoveryService;
use App\Services\OwnerIntelligence\OwnerDomainRegistry;
use App\Services\OwnerIntelligence\OwnerIntelligenceEngine;
use App\Services\OwnerIntelligence\OwnerKnowledgeStore;
use App\Services\OwnerIntelligence\PersonalEvolutionService;
use App\Services\OwnerIntelligence\PredictiveIntelligenceService;
use App\Services\OwnerIntelligence\TheMirrorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class OwnerIntelligenceApiController extends Controller
{
    public function overview(Request $request, OwnerIntelligenceEngine $engine): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        return response()->json([
            'journal_id' => $journal->id,
            'data' => $engine->getOverview($journal),
        ]);
    }

    public function profile(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        $dna = OwnerIntelligenceSnapshot::query()
            ->where('journal_id', $journal->id)
            ->where('snapshot_type', 'personal_dna')
            ->latest('version')
            ->first();

        $identityItems = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('domain_key', 'identity')
            ->where('is_current', true)
            ->where('is_hidden', false)
            ->with('evidence')
            ->orderBy('category')
            ->get();

        return response()->json([
            'journal_id' => $journal->id,
            'personal_dna' => $dna,
            'identity_items' => $identityItems,
        ]);
    }

    public function domains(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        $rows = OwnerIntelligenceDomain::query()
            ->where('journal_id', $journal->id)
            ->get()
            ->keyBy('domain_key');

        $domains = [];
        foreach (OwnerDomainRegistry::all() as $key => $def) {
            $row = $rows->get($key);
            $domains[] = array_merge($def, [
                'domain_key' => $key,
                'item_count' => (int) ($row ? $row->item_count : 0),
                'pending_review_count' => (int) ($row ? $row->pending_review_count : 0),
                'data_coverage_pct' => (float) ($row ? $row->data_coverage_pct : 0.0),
                'summary_text' => $row?->summary_text,
                'last_analyzed_at' => $row?->last_analyzed_at?->toIso8601String(),
            ]);
        }

        return response()->json([
            'journal_id' => $journal->id,
            'domains' => $domains,
        ]);
    }

    public function domainShow(Request $request, OwnerIntelligenceEngine $engine, ?string $domain = null): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $domainKey = $domain ?? (string) $request->route('domain');

        try {
            $detail = $engine->getDomainDetail($journal, $domainKey);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        }

        return response()->json([
            'journal_id' => $journal->id,
            'data' => $detail,
        ]);
    }

    public function items(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        $query = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('is_current', true)
            ->with('evidence');

        if (!$request->boolean('include_hidden', false)) {
            $query->where('is_hidden', false);
        }
        if (is_string($request->query('domain')) && $request->query('domain') !== '') {
            $query->where('domain_key', $request->query('domain'));
        }
        if (is_string($request->query('classification')) && $request->query('classification') !== '') {
            $query->where('classification', $request->query('classification'));
        }
        if (is_string($request->query('verification_status')) && $request->query('verification_status') !== '') {
            $query->where('verification_status', $request->query('verification_status'));
        }
        if (is_numeric($request->query('min_confidence'))) {
            $query->where('confidence', '>=', (float) $request->query('min_confidence'));
        }
        if (is_string($request->query('from')) && $request->query('from') !== '') {
            $query->whereDate('last_observed_at', '>=', $request->query('from'));
        }
        if (is_string($request->query('to')) && $request->query('to') !== '') {
            $query->whereDate('last_observed_at', '<=', $request->query('to'));
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));
        $paginator = $query->orderByDesc('updated_at')->paginate($perPage);

        return response()->json([
            'journal_id' => $journal->id,
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function itemShow(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $itemId = (int) $request->route('item');

        $item = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->with(['evidence', 'feedback', 'previousVersions', 'supersededBy'])
            ->findOrFail($itemId);

        return response()->json([
            'journal_id' => $journal->id,
            'data' => $item,
        ]);
    }

    public function patterns(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        $query = OwnerIntelligencePattern::query()->where('journal_id', $journal->id);
        if (is_string($request->query('type')) && $request->query('type') !== '') {
            $query->where('pattern_type', $request->query('type'));
        }
        if (is_string($request->query('category')) && $request->query('category') !== '') {
            $query->where('pattern_category', $request->query('category'));
        }
        if (is_string($request->query('lifecycle_status')) && $request->query('lifecycle_status') !== '') {
            $query->where('lifecycle_status', $request->query('lifecycle_status'));
        }
        if (is_numeric($request->query('min_confidence'))) {
            $query->where('confidence', '>=', (float) $request->query('min_confidence'));
        }

        return response()->json([
            'journal_id' => $journal->id,
            'data' => $query->orderByDesc('novelty_score')->orderByDesc('occurrences_count')->get(),
        ]);
    }

    public function discoverPatterns(Request $request, LifePatternDiscoveryService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $owner = $request->user();

        return response()->json([
            'journal_id' => $journal->id,
            'result' => $service->discover($journal, $owner),
        ]);
    }

    public function updatePatternStatus(Request $request, LifePatternDiscoveryService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $patternId = (int) $request->route('pattern');

        $record = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($patternId);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', OwnerIntelligencePattern::LIFECYCLE_STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json([
            'journal_id' => $journal->id,
            'pattern' => $service->transitionLifecycle($record, $validated['status'], $validated['note'] ?? null),
        ]);
    }

    public function correlations(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        $query = OwnerIntelligenceCorrelation::query()->where('journal_id', $journal->id);
        if (is_numeric($request->query('min_sample'))) {
            $query->where('sample_size', '>=', (int) $request->query('min_sample'));
        }

        return response()->json([
            'journal_id' => $journal->id,
            'data' => $query->orderByDesc('sample_size')->get(),
        ]);
    }

    public function anomalies(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        $query = OwnerIntelligenceAnomaly::query()->where('journal_id', $journal->id);
        if (is_string($request->query('from')) && $request->query('from') !== '') {
            $query->whereDate('detected_date', '>=', $request->query('from'));
        }
        if (is_string($request->query('to')) && $request->query('to') !== '') {
            $query->whereDate('detected_date', '<=', $request->query('to'));
        }

        return response()->json([
            'journal_id' => $journal->id,
            'data' => $query->orderByDesc('detected_date')->get(),
        ]);
    }

    public function predictions(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        $query = OwnerIntelligencePrediction::query()->where('journal_id', $journal->id);
        if ($request->boolean('only_sufficient', false)) {
            $query->where('is_sufficient_evidence', true);
        }

        return response()->json([
            'journal_id' => $journal->id,
            'data' => $query->orderByDesc('is_sufficient_evidence')->get(),
            'records' => IntelligencePredictionRecord::query()
                ->where('journal_id', $journal->id)
                ->orderByDesc('predicted_at')
                ->limit(100)
                ->get(),
            'evaluations' => IntelligenceModelEvaluation::query()
                ->where('journal_id', $journal->id)
                ->get(),
        ]);
    }

    public function generatePredictions(Request $request, PredictiveIntelligenceService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $validated = $request->validate(['horizon_type' => ['nullable', 'string', 'in:short,medium,long']]);

        return response()->json([
            'journal_id' => $journal->id,
            'records' => $service->generateForecasts($journal, $request->user(), $validated['horizon_type'] ?? 'medium'),
        ], 201);
    }

    public function evaluatePredictions(Request $request, PredictiveIntelligenceService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        return response()->json([
            'journal_id' => $journal->id,
            'result' => $service->evaluateMaturedPredictions($journal, $request->user()),
        ]);
    }

    public function behavioral(
        Request $request,
        BehavioralIntelligenceService $service,
        DecisionIntelligenceService $decisionService,
    ): JsonResponse {
        $journal = $this->resolveJournal($request);

        return response()->json([
            'journal_id' => $journal->id,
            'behavioral' => $service->analyze($journal, $request->user()),
            'decision_analysis' => $decisionService->analyzeQualityAndBiases($journal),
        ]);
    }

    public function analyzeBehavioral(Request $request, BehavioralIntelligenceService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        return response()->json([
            'journal_id' => $journal->id,
            'behavioral' => $service->analyze($journal, $request->user()),
        ]);
    }

    public function updateExperiment(Request $request, BehavioralIntelligenceService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $expId = (int) $request->route('experiment');

        $record = IntelligenceBehavioralExperiment::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($expId);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', IntelligenceBehavioralExperiment::STATUSES)],
            'actual_outcome' => ['nullable', 'string', 'max:2000'],
            'outcome_rating' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        return response()->json([
            'journal_id' => $journal->id,
            'experiment' => $service->updateExperiment(
                $record,
                $validated['status'],
                $validated['actual_outcome'] ?? null,
                isset($validated['outcome_rating']) ? (int) $validated['outcome_rating'] : null,
            ),
        ]);
    }

    public function evolution(Request $request, PersonalEvolutionService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $asOf = is_string($request->query('as_of')) && $request->query('as_of') !== '' ? $request->query('as_of') : null;

        $snapshots = OwnerIntelligenceSnapshot::query()
            ->where('journal_id', $journal->id)
            ->whereIn('snapshot_type', ['personal_dna', 'evolution_snapshot'])
            ->orderByDesc('version')
            ->limit(20)
            ->get();

        $items = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('domain_key', 'personal_evolution')
            ->where('is_current', true)
            ->with('evidence')
            ->get();

        return response()->json([
            'journal_id' => $journal->id,
            'snapshots' => $snapshots,
            'items' => $items,
            'beliefs' => $service->getBeliefEvolution($journal, $asOf),
        ]);
    }

    public function comparisons(Request $request, PersonalEvolutionService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        $validated = $request->validate([
            'from_a' => ['required', 'date_format:Y-m-d'],
            'to_a' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_a'],
            'from_b' => ['required', 'date_format:Y-m-d'],
            'to_b' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_b'],
        ]);

        return response()->json([
            'journal_id' => $journal->id,
            'comparison' => $service->comparePeriods(
                $journal,
                $validated['from_a'],
                $validated['to_a'],
                $validated['from_b'],
                $validated['to_b'],
            ),
        ]);
    }

    public function captureEvolutionSnapshot(Request $request, PersonalEvolutionService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $owner = $request->user();
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'label' => ['nullable', 'string', 'max:80'],
        ]);

        return response()->json([
            'journal_id' => $journal->id,
            'snapshot' => $service->captureSnapshot($journal, $owner, $validated['from'] ?? null, $validated['to'] ?? null, $validated['label'] ?? null),
        ], 201);
    }

    public function storeBelief(Request $request, PersonalEvolutionService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $owner = $request->user();
        $validated = $request->validate([
            'category' => ['required', 'string', 'in:' . implode(',', PersonalEvolutionService::KNOWLEDGE_CATEGORIES)],
            'title' => ['required', 'string', 'max:200'],
            'statement' => ['required', 'string', 'max:2000'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'attribute_key' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json([
            'journal_id' => $journal->id,
            'belief' => $service->recordKnowledgeBelief(
                $journal,
                $owner,
                $validated['category'],
                $validated['title'],
                $validated['statement'],
                'declared',
                $validated['valid_from'] ?? null,
                $validated['attribute_key'] ?? null,
            ),
        ], 201);
    }

    public function scenarios(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        return response()->json([
            'journal_id' => $journal->id,
            'scenarios' => IntelligenceScenario::query()
                ->where('journal_id', $journal->id)
                ->orderByDesc('created_at')
                ->limit(50)
                ->get(),
        ]);
    }

    public function runScenario(Request $request, LifeSimulationService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $validated = $request->validate([
            'scenario_type' => ['required', 'string', 'in:' . implode(',', LifeSimulationService::SCENARIO_TYPES)],
            'simulation_method' => ['nullable', 'string', 'in:' . implode(',', IntelligenceScenario::METHODS)],
            'title' => ['nullable', 'string', 'max:255'],
            'parameters' => ['nullable', 'array'],
        ]);

        $scenario = $service->runAndPersist(
            journal: $journal,
            owner: $request->user(),
            scenarioType: $validated['scenario_type'],
            params: $validated['parameters'] ?? [],
            title: $validated['title'] ?? null,
            method: $validated['simulation_method'] ?? 'statistical_model',
        );

        return response()->json([
            'journal_id' => $journal->id,
            'scenario' => $scenario,
        ], 201);
    }

    public function compareScenarios(Request $request, LifeSimulationService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $rawIds = $request->query('ids', []);
        $ids = is_string($rawIds) ? explode(',', $rawIds) : (is_array($rawIds) ? $rawIds : []);

        return response()->json([
            'journal_id' => $journal->id,
            'comparison' => $service->compareScenarios($journal, $ids),
        ]);
    }

    public function mirror(Request $request, TheMirrorService $mirrorService): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        $reports = OwnerIntelligenceReport::query()
            ->where('journal_id', $journal->id)
            ->where('report_type', 'the_mirror')
            ->orderByDesc('version')
            ->get();

        if ($request->boolean('generate', false)) {
            $owner = $request->user();
            $generated = $mirrorService->generate($journal, $owner, $request->boolean('use_ai', false));
            $reports->prepend($generated);
        }

        return response()->json([
            'journal_id' => $journal->id,
            'latest' => $reports->first(),
            'reports' => $reports->values(),
        ]);
    }

    public function generateSelfAnalysis(Request $request, TheMirrorService $mirrorService): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $validated = $request->validate([
            'period_type' => ['nullable', 'string', 'in:' . implode(',', TheMirrorService::PERIOD_TYPES)],
            'period_from' => ['nullable', 'date_format:Y-m-d'],
            'period_to' => ['nullable', 'date_format:Y-m-d'],
            'use_ai' => ['nullable', 'boolean'],
        ]);

        $report = $mirrorService->generate(
            journal: $journal,
            owner: $request->user(),
            useAi: (bool) ($validated['use_ai'] ?? false),
            periodType: $validated['period_type'] ?? 'all_time',
            periodFrom: $validated['period_from'] ?? null,
            periodTo: $validated['period_to'] ?? null,
        );

        return response()->json(['journal_id' => $journal->id, 'report' => $report], 201);
    }

    public function compareSelfAnalysis(Request $request, TheMirrorService $mirrorService): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $validated = $request->validate([
            'from_version' => ['required', 'integer', 'min:1'],
            'to_version' => ['required', 'integer', 'min:1'],
        ]);

        $reportA = OwnerIntelligenceReport::query()
            ->where('journal_id', $journal->id)
            ->where('report_type', 'the_mirror')
            ->where('version', (int) $validated['from_version'])
            ->firstOrFail();

        $reportB = OwnerIntelligenceReport::query()
            ->where('journal_id', $journal->id)
            ->where('report_type', 'the_mirror')
            ->where('version', (int) $validated['to_version'])
            ->firstOrFail();

        return response()->json([
            'journal_id' => $journal->id,
            'comparison' => $mirrorService->compareReportVersions($reportA, $reportB),
        ]);
    }

    public function analyze(Request $request, OwnerIntelligenceEngine $engine): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $owner = $request->user();

        $validated = $request->validate([
            'run_type' => ['nullable', 'string', 'in:incremental,full'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'force' => ['nullable', 'boolean'],
            'async' => ['nullable', 'boolean'],
        ]);

        if (!empty($validated['async'])) {
            RecalculateOwnerIntelligenceJob::dispatch(
                $journal->id,
                $validated['run_type'] ?? 'incremental',
                (bool) ($validated['force'] ?? false),
                $validated['from'] ?? null,
                $validated['to'] ?? null,
            );

            return response()->json([
                'journal_id' => $journal->id,
                'status' => 'queued',
            ], 202);
        }

        $run = $engine->runAnalysis(
            journal: $journal,
            owner: $owner,
            runType: $validated['run_type'] ?? 'incremental',
            from: $validated['from'] ?? null,
            to: $validated['to'] ?? null,
            force: (bool) ($validated['force'] ?? false),
        );

        return response()->json([
            'journal_id' => $journal->id,
            'run' => $run,
        ]);
    }

    public function recalculate(Request $request, OwnerIntelligenceEngine $engine): JsonResponse
    {
        $request->merge(['run_type' => 'full', 'force' => true]);

        return $this->analyze($request, $engine);
    }

    public function feedback(Request $request, OwnerKnowledgeStore $store): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $owner = $request->user();

        $validated = $request->validate([
            'item_id' => ['required', 'integer'],
            'action' => ['required', 'string', 'in:' . implode(',', OwnerIntelligenceFeedback::ACTIONS)],
            'note' => ['nullable', 'string', 'max:2000'],
            'corrected_value' => ['nullable', 'array'],
        ]);

        $item = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->findOrFail((int) $validated['item_id']);

        $fb = $store->recordFeedback(
            journal: $journal,
            owner: $owner,
            item: $item,
            action: $validated['action'],
            note: $validated['note'] ?? null,
            correctedValue: $validated['corrected_value'] ?? null,
        );

        return response()->json([
            'journal_id' => $journal->id,
            'feedback' => $fb,
            'item' => OwnerIntelligenceItem::query()->withTrashed()->find($fb->item_id),
        ]);
    }

    public function updateItem(Request $request, OwnerKnowledgeStore $store): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $owner = $request->user();
        $itemId = (int) $request->route('item');

        $item = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($itemId);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'structured_value' => ['nullable', 'array'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $fb = $store->recordFeedback(
            journal: $journal,
            owner: $owner,
            item: $item,
            action: 'correct',
            note: $validated['note'] ?? null,
            correctedValue: array_filter([
                'title' => $validated['title'] ?? null,
                'summary' => $validated['summary'] ?? null,
                'structured_value' => $validated['structured_value'] ?? null,
            ], static fn(mixed $v): bool => $v !== null),
        );

        return response()->json([
            'journal_id' => $journal->id,
            'item' => OwnerIntelligenceItem::query()->with(['evidence', 'previousVersions'])->find($fb->item_id),
        ]);
    }

    public function destroyItem(Request $request, OwnerKnowledgeStore $store): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $owner = $request->user();
        $itemId = (int) $request->route('item');

        $item = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($itemId);

        $store->recordFeedback($journal, $owner, $item, 'delete', 'Deleted via API');

        return response()->json([
            'journal_id' => $journal->id,
            'deleted' => true,
            'item_id' => $itemId,
        ]);
    }

    public function quality(Request $request, KnowledgeValidationService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $status = is_string($request->query('status')) ? $request->query('status') : 'open';
        $type = is_string($request->query('type')) ? $request->query('type') : 'all';
        $severity = is_string($request->query('severity')) ? $request->query('severity') : 'all';

        return response()->json([
            'journal_id' => $journal->id,
            'data' => $service->dashboardData($journal, $status, $type, $severity),
        ]);
    }

    public function scanQuality(Request $request, KnowledgeValidationService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $owner = $request->user();

        return response()->json([
            'journal_id' => $journal->id,
            'result' => $service->scan($journal, $owner),
        ]);
    }

    public function resolveQualityIssue(Request $request, KnowledgeValidationService $service): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $owner = $request->user();
        $issueId = (int) $request->route('issue');

        $record = KnowledgeValidationIssue::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($issueId);

        $validated = $request->validate([
            'action' => ['required', 'string', 'in:' . implode(',', KnowledgeValidationIssue::RESOLUTION_ACTIONS)],
            'note' => ['nullable', 'string', 'max:2000'],
            'winning_assertion_id' => ['nullable', 'integer'],
        ]);

        $resolved = $service->resolveIssue(
            issue: $record,
            user: $owner,
            action: $validated['action'],
            note: $validated['note'] ?? null,
            winningAssertionId: isset($validated['winning_assertion_id']) ? (int) $validated['winning_assertion_id'] : null,
        );

        return response()->json([
            'journal_id' => $journal->id,
            'issue' => $resolved,
        ]);
    }

    private function resolveJournal(Request $request): Journal
    {
        $bound = $request->attributes->get('journal');
        if ($bound instanceof Journal) {
            return $bound;
        }

        $user = $request->user();
        $requestedId = $request->query('journal_id', $request->input('journal_id'));

        if ($requestedId !== null && $requestedId !== '') {
            return Journal::query()
                ->where('user_id', $user->id)
                ->whereKey((int) $requestedId)
                ->firstOrFail();
        }

        return Journal::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->firstOrFail();
    }
}
