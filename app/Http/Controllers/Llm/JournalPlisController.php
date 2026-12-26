<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\LogJournalLlmAccess;
use App\Enums\LlmAccessAction;
use App\Http\Controllers\Controller;
use App\Models\Decision;
use App\Models\IntelligenceModelEvaluation;
use App\Models\IntelligencePredictionRecord;
use App\Models\IntelligenceScenario;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\KnowledgeGraphEdge;
use App\Models\KnowledgeValidationIssue;
use App\Models\LifeInsight;
use App\Models\MediaItem;
use App\Models\MlFeedback;
use App\Models\MlModel;
use App\Models\MlPrediction;
use App\Models\OwnerIntelligencePattern;
use App\Models\OwnerIntelligenceReport;
use App\Models\RawEvidence;
use App\Services\Intelligence\DecisionIntelligenceService;
use App\Services\Intelligence\FinanceIntelligenceService;
use App\Services\Intelligence\KnowledgeGraphService;
use App\Services\Intelligence\KnowledgeValidationService;
use App\Services\Intelligence\LifeInsightsEngine;
use App\Services\Intelligence\LifeSimulationService;
use App\Services\Intelligence\MediaIntelligenceService;
use App\Services\Intelligence\PersonalAiMemoryService;
use App\Services\Ml\Domains\AnalyticsMlService;
use App\Services\Ml\Domains\DomainMlService;
use App\Services\Ml\MlEngine;
use App\Services\MobileAgent\DailyLifeSynthesizer;
use App\Services\OwnerIntelligence\BehavioralIntelligenceService;
use App\Services\OwnerIntelligence\LifePatternDiscoveryService;
use App\Services\OwnerIntelligence\OwnerDomainRegistry;
use App\Services\OwnerIntelligence\OwnerIntelligenceEngine;
use App\Services\OwnerIntelligence\PersonalEvolutionService;
use App\Services\OwnerIntelligence\PredictiveIntelligenceService;
use App\Services\OwnerIntelligence\RecommendationsService;
use App\Services\OwnerIntelligence\TheMirrorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class JournalPlisController extends Controller
{
    public function graph(Request $request, KnowledgeGraphService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $snapshot = $service->getGraphSnapshot(
            journal: $journal,
            nodeType: is_string($request->query('type')) ? $request->query('type') : null,
            asOfDate: is_string($request->query('as_of')) ? $request->query('as_of') : null,
            search: is_string($request->query('q')) ? $request->query('q') : null,
            limit: min(300, max(10, (int) $request->query('limit', 140))),
        );

        $traversal = null;
        if (is_string($request->query('focus')) && $request->query('focus') !== '') {
            $traversal = $service->traverse($journal, $request->query('focus'), 2);
        }

        return response()->json([
            'graph' => $snapshot,
            'traversal' => $traversal,
        ]);
    }

    public function impacts(Request $request, KnowledgeGraphService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'impacts' => $service->analyzeLifeImpacts($journal, max(1, (int) $request->query('min_samples', 3))),
        ]);
    }

    public function storeGraphEdge(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'source_node_type' => ['required', 'string', 'in:' . implode(',', KnowledgeGraphEdge::NODE_TYPES)],
            'source_label' => ['required', 'string', 'max:200'],
            'relation_type' => ['required', 'string', 'max:64'],
            'target_node_type' => ['required', 'string', 'in:' . implode(',', KnowledgeGraphEdge::NODE_TYPES)],
            'target_label' => ['required', 'string', 'max:200'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
        ]);

        $edge = KnowledgeGraphEdge::query()->create([
            'journal_id' => $journal->id,
            'source_node_type' => $validated['source_node_type'],
            'source_node_id' => crc32(mb_strtolower($validated['source_label'])),
            'source_label' => $validated['source_label'],
            'relation_type' => mb_strtolower(str_replace(' ', '_', $validated['relation_type'])),
            'target_node_type' => $validated['target_node_type'],
            'target_node_id' => crc32(mb_strtolower($validated['target_label'])),
            'target_label' => $validated['target_label'],
            'weight' => 1.0,
            'valid_from' => $validated['valid_from'] ?? null,
            'valid_until' => $validated['valid_until'] ?? null,
            'inference_level' => 'extracted',
            'verification_status' => 'verified',
            'confidence' => 1.0,
        ]);

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['edge' => $edge], 201);
    }

    public function decisions(Request $request, DecisionIntelligenceService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json($service->retrospectiveSummary($journal));
    }

    public function storeDecision(Request $request, DecisionIntelligenceService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'decided_at' => ['nullable', 'date'],
            'domain' => ['nullable', 'string', 'in:' . implode(',', Decision::DOMAINS)],
            'context' => ['nullable', 'string'],
            'problem' => ['nullable', 'string'],
            'alternatives' => ['nullable', 'array'],
            'selected_option' => ['nullable', 'string'],
            'reasoning' => ['nullable', 'string'],
            'expected_outcomes' => ['nullable', 'string'],
            'risks' => ['nullable', 'string'],
            'related_people' => ['nullable', 'array'],
            'related_project' => ['nullable', 'string', 'max:160'],
            'review_intervals_days' => ['nullable', 'array'],
        ]);

        $decision = $service->createDecision($journal, $validated);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['decision' => $decision], 201);
    }

    public function reviewDecision(Request $request, string $accessKey, int $decision, DecisionIntelligenceService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = Decision::query()->where('journal_id', $journal->id)->findOrFail($decision);
        $validated = $request->validate([
            'actual_outcome' => ['required', 'string'],
            'outcome_score' => ['nullable', 'integer', 'min:1', 'max:10'],
            'lessons_learned' => ['nullable', 'string'],
            'would_decide_again' => ['nullable', 'boolean'],
        ]);

        $review = $service->submitReview($record, $validated);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['decision' => $record->fresh(), 'review' => $review]);
    }

    public function media(Request $request, MediaIntelligenceService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $rawType = $request->query('media_type');
        if (!is_string($rawType) || mb_trim($rawType) === '') {
            $rawType = $request->query('type');
        }
        $type = is_string($rawType) && mb_trim($rawType) !== '' ? mb_trim($rawType) : null;

        $rawTopic = $request->query('topic');
        if (!is_string($rawTopic) || mb_trim($rawTopic) === '') {
            $rawTopic = $request->query('interest');
        }
        $topic = is_string($rawTopic) && mb_trim($rawTopic) !== '' ? mb_trim($rawTopic) : null;

        return response()->json($service->analyze($journal, $type, $topic));
    }

    public function storeMedia(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'media_type' => ['required', 'string', 'in:' . implode(',', MediaItem::MEDIA_TYPES)],
            'title' => ['required', 'string', 'max:255'],
            'creator' => ['nullable', 'string', 'max:200'],
            'consumed_at' => ['nullable', 'date'],
            'completion_status' => ['nullable', 'string', 'in:' . implode(',', MediaItem::COMPLETION_STATUSES)],
            'rating' => ['nullable', 'integer', 'min:1', 'max:10'],
            'notes' => ['nullable', 'string'],
            'topics' => ['nullable', 'array'],
            'interests' => ['nullable', 'array'],
            'related_people' => ['nullable', 'array'],
        ]);

        $item = MediaItem::query()->create([
            'journal_id' => $journal->id,
            'media_type' => $validated['media_type'],
            'title' => $validated['title'],
            'creator' => $validated['creator'] ?? null,
            'consumed_at' => $validated['consumed_at'] ?? now()->toDateString(),
            'completion_status' => $validated['completion_status'] ?? 'completed',
            'rating' => $validated['rating'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'topics' => $validated['topics'] ?? null,
            'interests' => $validated['interests'] ?? null,
            'related_people' => $validated['related_people'] ?? null,
        ]);

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['media_item' => $item], 201);
    }

    public function finance(Request $request, FinanceIntelligenceService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        if (!$journal->allow_finance_in_external_ai) {
            return response()->json([
                'error' => 'Financial domain access for external AI integrations is disabled on this journal. Enable allow_finance_in_external_ai in LLM settings to grant consent.',
            ], 403);
        }

        $from = is_string($request->query('from')) ? $request->query('from') : null;
        $to = is_string($request->query('to')) ? $request->query('to') : null;

        return response()->json($service->analyze($journal, $from, $to));
    }

    public function memories(Request $request, PersonalAiMemoryService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $query = is_string($request->query('q')) ? $request->query('q') : '';
        $items = $service->retrieve($journal, $query, [
            'domain' => is_string($request->query('domain')) ? $request->query('domain') : null,
            'memory_type' => is_string($request->query('memory_type')) ? $request->query('memory_type') : null,
            'entity' => is_string($request->query('entity')) ? $request->query('entity') : null,
            'from' => is_string($request->query('from')) ? $request->query('from') : null,
            'to' => is_string($request->query('to')) ? $request->query('to') : null,
        ], min(50, max(1, (int) $request->query('limit', 15))));

        return response()->json(['memories' => $items]);
    }

    public function insights(Request $request, LifeInsightsEngine $engine): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        if (LifeInsight::query()->where('journal_id', $journal->id)->count() === 0 || $request->boolean('refresh')) {
            $engine->generateAndPersist($journal);
        }

        $insights = LifeInsight::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('generated_at')
            ->limit(30)
            ->get();

        return response()->json(['insights' => $insights]);
    }

    public function simulate(Request $request, LifeSimulationService $simulator): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $validated = $request->validate([
            'scenario_type' => ['required', 'string', 'in:' . implode(',', LifeSimulationService::SCENARIO_TYPES)],
            'parameters' => ['nullable', 'array'],
        ]);

        return response()->json([
            'simulation' => $simulator->simulate($journal, $validated['scenario_type'], $validated['parameters'] ?? []),
        ]);
    }

    public function rawMobileEvidence(Request $request, DailyLifeSynthesizer $synthesizer): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $date = is_string($request->query('date')) && mb_trim($request->query('date')) !== ''
            ? mb_trim($request->query('date'))
            : null;

        if ($date !== null) {
            return response()->json([
                'mobile_synthesis_mode' => $journal->mobile_synthesis_mode ?? 'review_required',
                'dossier' => $synthesizer->collectRawDossierForDate(
                    journal: $journal,
                    dateStr: $date,
                    onlyUnsynthesized: $request->boolean('only_unsynthesized', false),
                ),
            ]);
        }

        return response()->json([
            'mobile_synthesis_mode' => $journal->mobile_synthesis_mode ?? 'review_required',
            'pending_dates' => $synthesizer->pendingDates(
                journal: $journal,
                limitDays: min(120, max(1, (int) $request->query('limit', 30))),
            ),
        ]);
    }

    public function storeMobileSynthesis(Request $request, DailyLifeSynthesizer $synthesizer): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:50000'],
            'modules' => ['nullable', 'array'],
            'events' => ['nullable', 'array'],
            'decisions' => ['nullable', 'array'],
            'media' => ['nullable', 'array'],
            'assertions' => ['nullable', 'array'],
            'evidence_ids' => ['nullable', 'array'],
            'confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'auto_apply' => ['nullable', 'boolean'],
            'agent_label' => ['nullable', 'string', 'max:120'],
        ]);

        $synthesis = $synthesizer->submitExternalSynthesis(
            journal: $journal,
            dateStr: $validated['date'],
            proposal: $validated,
            forceAutoApply: array_key_exists('auto_apply', $validated) && $validated['auto_apply'] !== null
                ? (bool) $validated['auto_apply']
                : null,
            agentLabel: is_string($validated['agent_label'] ?? null) ? $validated['agent_label'] : 'external_llm_api',
        );

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['synthesis' => $synthesis], 201);
    }

    public function triggerAiMobileSynthesis(Request $request, DailyLifeSynthesizer $synthesizer): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'auto_apply' => ['nullable', 'boolean'],
        ]);

        $synthesis = $synthesizer->synthesizeDate(
            journal: $journal,
            dateStr: $validated['date'],
            forceAutoApply: array_key_exists('auto_apply', $validated) && $validated['auto_apply'] !== null
                ? (bool) $validated['auto_apply']
                : null,
        );

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['synthesis' => $synthesis], 201);
    }

    public function ownerIntelligence(Request $request, OwnerIntelligenceEngine $engine): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $domain = is_string($request->query('domain')) && mb_trim($request->query('domain')) !== ''
            ? mb_trim($request->query('domain'))
            : null;

        if ($domain !== null) {
            if (!OwnerDomainRegistry::isValid($domain)) {
                return response()->json([
                    'error' => sprintf('Unknown Owner Intelligence domain: %s', $domain),
                    'allowed_domains' => OwnerDomainRegistry::keys(),
                ], 404);
            }

            try {
                return response()->json([
                    'domain' => $engine->getDomainDetail($journal, $domain),
                ]);
            } catch (InvalidArgumentException $e) {
                return response()->json(['error' => $e->getMessage()], 404);
            }
        }

        return response()->json([
            'owner_intelligence' => $engine->getOverview($journal),
        ]);
    }

    public function indexRawEvidence(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $query = RawEvidence::query()->where('journal_id', $journal->id);

        if (is_string($request->query('date')) && $request->query('date') !== '') {
            $query->whereDate('entry_date', $request->query('date'));
        }
        if (is_string($request->query('from')) && $request->query('from') !== '') {
            $query->whereDate('entry_date', '>=', $request->query('from'));
        }
        if (is_string($request->query('to')) && $request->query('to') !== '') {
            $query->whereDate('entry_date', '<=', $request->query('to'));
        }
        if (is_string($request->query('source_type')) && $request->query('source_type') !== '') {
            $query->where('source_type', $request->query('source_type'));
        }
        if (is_string($request->query('q')) && mb_trim($request->query('q')) !== '') {
            $term = '%' . mb_trim($request->query('q')) . '%';
            $query->where(static function ($q) use ($term): void {
                $q->where('raw_excerpt_or_transcript', 'like', $term)
                    ->orWhere('source_identifier', 'like', $term);
            });
        }

        $limit = max(1, min(200, (int) $request->query('limit', 50)));
        $paginator = $query->orderByDesc('entry_date')->orderByDesc('id')->paginate($limit);

        return response()->json([
            'data' => array_map(static fn(RawEvidence $e): array => [
                'id' => $e->id,
                'date' => $e->entry_date->toDateString(),
                'journal_entry_id' => $e->journal_entry_id,
                'source_type' => $e->source_type,
                'source_identifier' => $e->source_identifier,
                'sha256' => $e->sha256,
                'raw_excerpt_or_transcript' => $e->raw_excerpt_or_transcript,
                'metadata_json' => $e->metadata_json,
                'created_at' => $e->created_at?->toIso8601String(),
            ], $paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function storeRawEvidence(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $payloadItems = $request->has('items') && is_array($request->input('items'))
            ? $request->validate([
                'items' => ['required', 'array', 'min:1', 'max:100'],
                'items.*.date' => ['required', 'date_format:Y-m-d'],
                'items.*.source_type' => ['required', 'string', 'in:' . implode(',', RawEvidence::SOURCE_TYPES)],
                'items.*.source_identifier' => ['required', 'string', 'max:255'],
                'items.*.raw_excerpt_or_transcript' => ['required', 'string', 'max:200000'],
                'items.*.sha256' => ['nullable', 'string', 'size:64'],
                'items.*.metadata_json' => ['nullable', 'array'],
            ])['items']
            : [$request->validate([
                'date' => ['required', 'date_format:Y-m-d'],
                'source_type' => ['required', 'string', 'in:' . implode(',', RawEvidence::SOURCE_TYPES)],
                'source_identifier' => ['required', 'string', 'max:255'],
                'raw_excerpt_or_transcript' => ['required', 'string', 'max:200000'],
                'sha256' => ['nullable', 'string', 'size:64'],
                'metadata_json' => ['nullable', 'array'],
            ])];

        $created = 0;
        $deduplicated = 0;
        $stored = [];

        foreach ($payloadItems as $item) {
            $dateStr = $item['date'];
            [$y, $m, $d] = array_map('intval', explode('-', $dateStr));
            $entry = JournalEntry::query()
                ->where('journal_id', $journal->id)
                ->where('year', $y)
                ->where('month', $m)
                ->where('day', $d)
                ->first();

            $sha = isset($item['sha256']) && $item['sha256'] !== ''
                ? mb_strtolower($item['sha256'])
                : RawEvidence::computeSha256(
                    $item['source_type'],
                    $item['source_identifier'],
                    $dateStr,
                    $item['raw_excerpt_or_transcript'],
                );

            $record = RawEvidence::query()->firstOrCreate(
                [
                    'journal_id' => $journal->id,
                    'sha256' => $sha,
                ],
                [
                    'journal_entry_id' => $entry?->id,
                    'entry_date' => $dateStr,
                    'source_type' => $item['source_type'],
                    'source_identifier' => $item['source_identifier'],
                    'raw_excerpt_or_transcript' => $item['raw_excerpt_or_transcript'],
                    'metadata_json' => $item['metadata_json'] ?? null,
                ],
            );

            if ($record->wasRecentlyCreated) {
                $created++;
            } else {
                $deduplicated++;
            }

            $stored[] = [
                'id' => $record->id,
                'date' => $record->entry_date->toDateString(),
                'journal_entry_id' => $record->journal_entry_id,
                'source_type' => $record->source_type,
                'source_identifier' => $record->source_identifier,
                'sha256' => $record->sha256,
                'raw_excerpt_or_transcript' => $record->raw_excerpt_or_transcript,
                'metadata_json' => $record->metadata_json,
                'created_at' => $record->created_at?->toIso8601String(),
                'was_created' => $record->wasRecentlyCreated,
            ];
        }

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json([
            'created' => $created,
            'deduplicated' => $deduplicated,
            'items' => $stored,
        ], 201);
    }

    public function quality(Request $request, KnowledgeValidationService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $status = is_string($request->query('status')) ? $request->query('status') : 'open';
        $type = is_string($request->query('type')) ? $request->query('type') : 'all';
        $severity = is_string($request->query('severity')) ? $request->query('severity') : 'all';

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'data' => $service->dashboardData($journal, $status, $type, $severity),
        ]);
    }

    public function scanQuality(Request $request, KnowledgeValidationService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $journal->user;

        $result = $service->scan($journal, $owner);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'result' => $result,
        ]);
    }

    public function resolveQualityIssue(Request $request, string $accessKey, int $issue, KnowledgeValidationService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $journal->user;

        $record = KnowledgeValidationIssue::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($issue);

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

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'issue' => $resolved,
        ]);
    }

    public function patterns(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $query = OwnerIntelligencePattern::query()->where('journal_id', $journal->id);

        if (is_string($request->query('category')) && $request->query('category') !== '') {
            $query->where('pattern_category', $request->query('category'));
        }
        if (is_string($request->query('lifecycle_status')) && $request->query('lifecycle_status') !== '') {
            $query->where('lifecycle_status', $request->query('lifecycle_status'));
        }
        if (is_numeric($request->query('min_confidence'))) {
            $query->where('confidence', '>=', (float) $request->query('min_confidence'));
        }

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'data' => $query->orderByDesc('novelty_score')->orderByDesc('occurrences_count')->get(),
        ]);
    }

    public function discoverPatterns(Request $request, LifePatternDiscoveryService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $res = $service->discover($journal, $journal->user);

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'result' => $res,
        ]);
    }

    public function updatePatternStatus(Request $request, string $accessKey, int $pattern, LifePatternDiscoveryService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $record = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($pattern);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', OwnerIntelligencePattern::LIFECYCLE_STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $service->transitionLifecycle($record, $validated['status'], $validated['note'] ?? null);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'pattern' => $updated,
        ]);
    }

    public function evolution(Request $request, PersonalEvolutionService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $asOf = is_string($request->query('as_of')) && $request->query('as_of') !== '' ? $request->query('as_of') : null;

        $comparison = null;
        if ($request->filled(['from_a', 'to_a', 'from_b', 'to_b'])) {
            $comparison = $service->comparePeriods(
                $journal,
                (string) $request->query('from_a'),
                (string) $request->query('to_a'),
                (string) $request->query('from_b'),
                (string) $request->query('to_b'),
            );
        }

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'comparison' => $comparison,
            'beliefs' => $service->getBeliefEvolution($journal, $asOf),
        ]);
    }

    public function captureEvolutionSnapshot(Request $request, PersonalEvolutionService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'label' => ['nullable', 'string', 'max:80'],
        ]);

        $snap = $service->captureSnapshot($journal, $journal->user, $validated['from'] ?? null, $validated['to'] ?? null, $validated['label'] ?? null);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['journal_id' => $journal->id, 'snapshot' => $snap], 201);
    }

    public function storeBelief(Request $request, PersonalEvolutionService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate([
            'category' => ['required', 'string', 'in:' . implode(',', PersonalEvolutionService::KNOWLEDGE_CATEGORIES)],
            'title' => ['required', 'string', 'max:200'],
            'statement' => ['required', 'string', 'max:2000'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'attribute_key' => ['nullable', 'string', 'max:120'],
        ]);

        $belief = $service->recordKnowledgeBelief(
            $journal,
            $journal->user,
            $validated['category'],
            $validated['title'],
            $validated['statement'],
            'declared',
            $validated['valid_from'] ?? null,
            $validated['attribute_key'] ?? null,
        );
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['journal_id' => $journal->id, 'belief' => $belief], 201);
    }

    public function predictions(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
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
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate(['horizon_type' => ['nullable', 'string', 'in:short,medium,long']]);
        $records = $service->generateForecasts($journal, $journal->user, $validated['horizon_type'] ?? 'medium');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['journal_id' => $journal->id, 'records' => $records], 201);
    }

    public function evaluatePredictions(Request $request, PredictiveIntelligenceService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $res = $service->evaluateMaturedPredictions($journal, $journal->user);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['journal_id' => $journal->id, 'result' => $res]);
    }

    public function behavioral(
        Request $request,
        BehavioralIntelligenceService $service,
        DecisionIntelligenceService $decisionService,
    ): JsonResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'behavioral' => $service->analyze($journal, $journal->user),
            'decision_analysis' => $decisionService->analyzeQualityAndBiases($journal),
        ]);
    }

    public function analyzeBehavioral(Request $request, BehavioralIntelligenceService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $res = $service->analyze($journal, $journal->user);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['journal_id' => $journal->id, 'behavioral' => $res]);
    }

    public function decisionAnalysis(Request $request, DecisionIntelligenceService $decisionService): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'analysis' => $decisionService->analyzeQualityAndBiases($journal),
        ]);
    }

    public function scenarios(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'scenarios' => IntelligenceScenario::query()
                ->where('journal_id', $journal->id)
                ->orderByDesc('created_at')
                ->limit(50)
                ->get(),
        ]);
    }

    public function storeScenario(Request $request, LifeSimulationService $simulator): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate([
            'scenario_type' => ['required', 'string', 'in:' . implode(',', LifeSimulationService::SCENARIO_TYPES)],
            'simulation_method' => ['nullable', 'string', 'in:' . implode(',', IntelligenceScenario::METHODS)],
            'title' => ['nullable', 'string', 'max:255'],
            'parameters' => ['nullable', 'array'],
        ]);

        $scenario = $simulator->runAndPersist(
            journal: $journal,
            owner: $journal->user,
            scenarioType: $validated['scenario_type'],
            params: $validated['parameters'] ?? [],
            title: $validated['title'] ?? null,
            method: $validated['simulation_method'] ?? 'statistical_model',
        );
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['journal_id' => $journal->id, 'scenario' => $scenario], 201);
    }

    public function compareScenarios(Request $request, LifeSimulationService $simulator): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $rawIds = $request->query('ids', []);
        $ids = is_string($rawIds) ? explode(',', $rawIds) : (is_array($rawIds) ? $rawIds : []);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'comparison' => $simulator->compareScenarios($journal, $ids),
        ]);
    }

    public function selfAnalysis(Request $request, TheMirrorService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $reports = OwnerIntelligenceReport::query()
            ->where('journal_id', $journal->id)
            ->where('report_type', 'the_mirror')
            ->orderByDesc('version')
            ->get();

        $version = $request->query('version');
        $active = is_numeric($version) ? $reports->firstWhere('version', (int) $version) : $reports->first();
        $compareVersion = $request->query('compare_version');
        $comparison = null;
        if ($active !== null && is_numeric($compareVersion) && (int) $compareVersion !== $active->version) {
            $other = $reports->firstWhere('version', (int) $compareVersion);
            if ($other !== null) {
                $comparison = $service->compareReportVersions($other, $active);
            }
        }

        return response()->json([
            'journal_id' => $journal->id,
            'latest' => $active,
            'comparison' => $comparison,
            'reports' => $reports->values(),
        ]);
    }

    public function generateSelfAnalysis(Request $request, TheMirrorService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate([
            'period_type' => ['nullable', 'string', 'in:' . implode(',', TheMirrorService::PERIOD_TYPES)],
            'period_from' => ['nullable', 'date_format:Y-m-d'],
            'period_to' => ['nullable', 'date_format:Y-m-d'],
            'use_ai' => ['nullable', 'boolean'],
        ]);

        $report = $service->generate(
            journal: $journal,
            owner: $journal->user,
            useAi: (bool) ($validated['use_ai'] ?? false),
            periodType: $validated['period_type'] ?? 'all_time',
            periodFrom: $validated['period_from'] ?? null,
            periodTo: $validated['period_to'] ?? null,
        );
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['journal_id' => $journal->id, 'report' => $report], 201);
    }

    public function compareSelfAnalysis(Request $request, TheMirrorService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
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
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'comparison' => $service->compareReportVersions($reportA, $reportB),
        ]);
    }

    public function mlStatus(Request $request, MlEngine $engine, DomainMlService $domains): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'status' => $engine->status($journal),
            'domains' => $domains->domainReadinessAndInsights($journal, $journal->user),
        ]);
    }

    public function mlModels(Request $request, MlEngine $engine): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $engine->registerDefaultModels($journal, $journal->user);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'models' => MlModel::query()->where('journal_id', $journal->id)->with('activeVersion')->orderBy('model_key')->get(),
        ]);
    }

    public function mlPredictions(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'predictions' => MlPrediction::query()->where('journal_id', $journal->id)->orderByDesc('predicted_at')->limit(50)->get(),
        ]);
    }

    public function mlOverlay(Request $request, AnalyticsMlService $overlay): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'overlay' => $overlay->analyzeOverlay($journal, $journal->user),
        ]);
    }

    public function recommendations(Request $request, RecommendationsService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $horizon = (int) $request->query('horizon', 30);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        return response()->json([
            'journal_id' => $journal->id,
            'recommendations' => $service->generate($journal, $journal->user, $horizon, false),
        ]);
    }

    public function mlTrain(Request $request, MlEngine $engine): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate([
            'model_key' => ['required', 'string', 'max:80'],
            'auto_promote' => ['nullable', 'boolean'],
        ]);
        $run = $engine->trainModel($journal, $journal->user, $validated['model_key'], 'llm_rest', (bool) ($validated['auto_promote'] ?? true));
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['journal_id' => $journal->id, 'training_run' => $run], 201);
    }

    public function mlInfer(Request $request, MlEngine $engine): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate([
            'model_key' => ['required', 'string', 'max:80'],
            'input' => ['nullable', 'array'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'persist' => ['nullable', 'boolean'],
        ]);
        $res = $engine->infer($journal, $journal->user, $validated['model_key'], $validated['input'] ?? [], $validated['target_date'] ?? null, (bool) ($validated['persist'] ?? true));
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['journal_id' => $journal->id, 'result' => $res]);
    }

    public function mlFeedback(Request $request, MlEngine $engine): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate([
            'feedback_type' => ['required', 'string', 'in:' . implode(',', MlFeedback::FEEDBACK_TYPES)],
            'prediction_id' => ['nullable', 'integer'],
            'model_id' => ['nullable', 'integer'],
            'corrected_label' => ['nullable', 'string', 'max:120'],
            'corrected_value' => ['nullable', 'numeric'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $fb = $engine->recordFeedback(
            $journal,
            $journal->user,
            $validated['feedback_type'],
            isset($validated['prediction_id']) ? (int) $validated['prediction_id'] : null,
            isset($validated['model_id']) ? (int) $validated['model_id'] : null,
            $validated['corrected_label'] ?? null,
            isset($validated['corrected_value']) ? (float) $validated['corrected_value'] : null,
            $validated['note'] ?? null,
        );
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['journal_id' => $journal->id, 'feedback' => $fb], 201);
    }

    public function mlRollback(Request $request, MlEngine $engine): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate([
            'model_key' => ['required', 'string', 'max:80'],
            'version' => ['required', 'integer', 'min:1'],
        ]);
        $model = MlModel::query()->where('journal_id', $journal->id)->where('model_key', $validated['model_key'])->firstOrFail();
        $active = $engine->rollbackModel($model, (int) $validated['version']);
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['journal_id' => $journal->id, 'active_version' => $active]);
    }
}
