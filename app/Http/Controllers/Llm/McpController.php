<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\BulkUpdateJournalEntriesForLLM;
use App\Actions\GetJournalAnalytics;
use App\Actions\GetJournalEntriesMarkdownForLLM;
use App\Actions\GetJournalEntryMarkdownForLLM;
use App\Actions\Intelligence\AnswerLifeIntelligenceQuery;
use App\Actions\Intelligence\GetUnifiedLifeTimeline;
use App\Actions\Intelligence\RecordDataAssertion;
use App\Actions\Intelligence\RecordLifeEvent;
use App\Actions\Intelligence\ResolveSourceRecord;
use App\Actions\LogJournalLlmAccess;
use App\Actions\Reports\DestroyHistoricalReport;
use App\Actions\Reports\GenerateHistoricalReport;
use App\Actions\SearchJournalEntries;
use App\Actions\Tracking\LogDigitalActivity;
use App\Actions\Tracking\LogFinancialTransaction;
use App\Actions\Tracking\LogHealthMetric;
use App\Actions\Tracking\LogNutritionItem;
use App\Actions\Tracking\LogSocialInteraction;
use App\Actions\Tracking\ManageGoal;
use App\Actions\UpdateJournalEntryForLLM;
use App\Enums\LlmAccessAction;
use App\Helpers\LlmModuleSchema;
use App\Http\Controllers\Controller;
use App\Models\DataAssertion;
use App\Models\Decision;
use App\Models\Goal;
use App\Models\HistoricalReport;
use App\Models\IntelligenceBehavioralExperiment;
use App\Models\IntelligenceModelEvaluation;
use App\Models\IntelligencePredictionRecord;
use App\Models\IntelligenceScenario;
use App\Models\Journal;
use App\Models\JournalEntity;
use App\Models\JournalEntry;
use App\Models\KnowledgeValidationIssue;
use App\Models\LifeEvent;
use App\Models\LifeInsight;
use App\Models\MediaItem;
use App\Models\OwnerIntelligencePattern;
use App\Models\OwnerIntelligenceReport;
use App\Models\MlFeedback;
use App\Models\MlModel;
use App\Models\MlPrediction;
use App\Models\RawEvidence;
use App\Services\Intelligence\DecisionIntelligenceService;
use App\Services\Intelligence\FinanceIntelligenceService;
use App\Services\Intelligence\KnowledgeGraphService;
use App\Services\Intelligence\KnowledgeValidationService;
use App\Services\Intelligence\LifeInsightsEngine;
use App\Services\Intelligence\LifeSimulationService;
use App\Services\Intelligence\MediaIntelligenceService;
use App\Services\Intelligence\PeopleIntelligenceService;
use App\Services\Intelligence\PersonalAiMemoryService;
use App\Services\MobileAgent\DailyLifeSynthesizer;
use App\Services\OwnerIntelligence\BehavioralIntelligenceService;
use App\Services\OwnerIntelligence\LifePatternDiscoveryService;
use App\Services\OwnerIntelligence\OwnerDomainRegistry;
use App\Services\OwnerIntelligence\OwnerIntelligenceEngine;
use App\Services\OwnerIntelligence\PersonalEvolutionService;
use App\Services\OwnerIntelligence\PredictiveIntelligenceService;
use App\Services\OwnerIntelligence\RecommendationsService;
use App\Services\Ml\Domains\AnalyticsMlService;
use App\Services\Ml\Domains\DomainMlService;
use App\Services\Ml\MlEngine;
use App\Services\OwnerIntelligence\TheMirrorService;
use Illuminate\Support\Facades\Date;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

final class McpController extends Controller
{
    private const array SUPPORTED_PROTOCOL_VERSIONS = [
        '2025-11-25',
        '2025-06-18',
        '2025-03-26',
        '2024-11-05',
    ];

    private const string DEFAULT_PROTOCOL_VERSION = '2025-06-18';

    private const array WRITE_TOOLS = [
        'update_entry',
        'update_notes',
        'reset_notes',
        'update_module',
        'reset_module',
        'manage_reading_books',
        'bulk_update_entries',
        'record_assertion',
        'record_event',
        'log_health_metric',
        'log_nutrition_item',
        'log_social_interaction',
        'log_financial_transaction',
        'log_digital_activity',
        'manage_goal',
        'generate_report',
        'delete_report',
        'record_decision',
        'record_media',
        'record_raw_evidence',
        'upload_attachment',
        'resolve_validation_issue',
        'discover_life_patterns',
        'update_pattern_status',
        'record_personal_belief',
        'generate_predictions',
        'evaluate_predictions',
        'update_behavioral_experiment',
        'create_life_scenario',
        'generate_self_analysis',
        'train_ml_model',
        'run_ml_inference',
        'submit_ml_feedback',
        'rollback_ml_model',
        'submit_day_synthesis',
        'synthesize_day_with_ai',
        'upsert_person_dossier',
    ];

    private const array ALL_TOOLS = [
        'get_journal_schema',
        'get_entry',
        'get_entries',
        'search_entries',
        'get_stats',
        'get_assertions',
        'get_events',
        'get_entities',
        'get_timeline',
        'get_goals',
        'ask_life_intelligence',
        'list_reports',
        'get_knowledge_graph',
        'get_life_impacts',
        'get_decisions',
        'get_media',
        'get_finance_summary',
        'search_ai_memory',
        'get_life_insights',
        'run_life_simulation',
        'get_pending_raw_evidence',
        'get_people_intelligence',
        'get_owner_intelligence',
        'get_data_quality',
        'get_life_patterns',
        'get_personal_evolution',
        'get_predictions',
        'get_behavioral_intelligence',
        'get_decision_analysis',
        'list_scenarios',
        'compare_scenarios',
        'get_self_analysis',
        'get_ml_status',
        'list_ml_models',
        'get_ml_predictions',
        'get_ml_analytics_overlay',
        'get_recommendations',
        'get_raw_evidence',
        'list_attachments',
        'update_entry',
        'update_notes',
        'reset_notes',
        'update_module',
        'reset_module',
        'manage_reading_books',
        'bulk_update_entries',
        'record_assertion',
        'record_event',
        'log_health_metric',
        'log_nutrition_item',
        'log_social_interaction',
        'log_financial_transaction',
        'log_digital_activity',
        'manage_goal',
        'generate_report',
        'delete_report',
        'record_decision',
        'record_media',
        'record_raw_evidence',
        'upload_attachment',
        'resolve_validation_issue',
        'discover_life_patterns',
        'update_pattern_status',
        'record_personal_belief',
        'generate_predictions',
        'evaluate_predictions',
        'update_behavioral_experiment',
        'create_life_scenario',
        'generate_self_analysis',
        'train_ml_model',
        'run_ml_inference',
        'submit_ml_feedback',
        'rollback_ml_model',
        'submit_day_synthesis',
        'synthesize_day_with_ai',
        'upsert_person_dossier',
    ];

    public function handle(Request $request): Response|JsonResponse
    {
        if ($request->isMethod('GET')) {
            return response('', 405, [
                'Allow' => 'POST, DELETE',
            ]);
        }

        if ($request->isMethod('DELETE')) {
            return response('', 204);
        }

        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $rawContent = $request->getContent();
        $payload = json_decode($rawContent, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload) || array_is_list($payload)) {
            return $this->jsonRpcError(null, -32700, 'Parse error', 400);
        }

        if (($payload['jsonrpc'] ?? null) !== '2.0' || !is_string($payload['method'] ?? null)) {
            return $this->jsonRpcError($payload['id'] ?? null, -32600, 'Invalid Request', 400);
        }

        $method = $payload['method'];
        $params = $payload['params'] ?? [];
        $hasId = array_key_exists('id', $payload);
        $id = $payload['id'] ?? null;

        if (!$hasId || str_starts_with($method, 'notifications/')) {
            return response('', 202, [
                'MCP-Protocol-Version' => $this->resolveProtocolVersion($request, is_array($params) ? $params : []),
            ]);
        }

        if (!is_array($params)) {
            return $this->jsonRpcError($id, -32602, 'Invalid params', 200);
        }

        $protocolVersion = $this->resolveProtocolVersion($request, $params);

        return match ($method) {
            'initialize' => $this->handleInitialize($journal, $id, $protocolVersion),
            'ping' => $this->jsonRpcResult($id, new stdClass(), $protocolVersion),
            'tools/list' => $this->jsonRpcResult($id, [
                'tools' => $this->toolsForJournal($journal),
            ], $protocolVersion),
            'tools/call' => $this->handleToolCall($request, $journal, $id, $params, $protocolVersion),
            default => $this->jsonRpcError($id, -32601, sprintf('Method not found: %s', $method), 200, $protocolVersion),
        };
    }

    private function handleInitialize(Journal $journal, mixed $id, string $protocolVersion): JsonResponse
    {
        $mode = $journal->llmAccessMode()->value;
        $instructions = sprintf(
            'JournalOS MCP server for journal "%s" (access mode: %s). Call get_journal_schema to inspect active modules and allowed values.',
            $journal->name,
            $mode,
        );

        return $this->jsonRpcResult($id, [
            'protocolVersion' => $protocolVersion,
            'capabilities' => [
                'tools' => [
                    'listChanged' => false,
                ],
            ],
            'serverInfo' => [
                'name' => 'JournalOS',
                'version' => '0.6.0',
            ],
            'instructions' => $instructions,
        ], $protocolVersion);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function handleToolCall(
        Request $request,
        Journal $journal,
        mixed $id,
        array $params,
        string $protocolVersion,
    ): JsonResponse {
        $toolName = $params['name'] ?? null;
        $arguments = $params['arguments'] ?? [];

        if (!is_string($toolName) || !is_array($arguments)) {
            return $this->jsonRpcError($id, -32602, 'Invalid params: expected tool name and arguments object.', 200, $protocolVersion);
        }

        if (!in_array($toolName, self::ALL_TOOLS, true)) {
            return $this->jsonRpcError($id, -32602, sprintf('Unknown tool: %s', $toolName), 200, $protocolVersion);
        }

        if (in_array($toolName, self::WRITE_TOOLS, true) && !$journal->canLlmWrite()) {
            return $this->toolError($id, 'LLM write access is not enabled for this journal.', $protocolVersion);
        }

        try {
            $text = match ($toolName) {
                'get_journal_schema' => $this->callGetJournalSchema($request, $journal),
                'get_entry' => $this->callGetEntry($request, $journal, $arguments),
                'get_entries' => $this->callGetEntries($request, $journal, $arguments),
                'search_entries' => $this->callSearchEntries($request, $journal, $arguments),
                'get_stats' => $this->callGetStats($request, $journal, $arguments),
                'get_assertions' => $this->callGetAssertions($request, $journal, $arguments),
                'get_events' => $this->callGetEvents($request, $journal, $arguments),
                'get_entities' => $this->callGetEntities($request, $journal, $arguments),
                'get_timeline' => $this->callGetTimeline($request, $journal, $arguments),
                'get_goals' => $this->callGetGoals($request, $journal, $arguments),
                'ask_life_intelligence' => $this->callAskLifeIntelligence($request, $journal, $arguments),
                'list_reports' => $this->callListReports($request, $journal),
                'get_knowledge_graph' => $this->callGetKnowledgeGraph($request, $journal, $arguments),
                'get_life_impacts' => $this->callGetLifeImpacts($request, $journal, $arguments),
                'get_decisions' => $this->callGetDecisions($request, $journal),
                'get_media' => $this->callGetMedia($request, $journal, $arguments),
                'get_finance_summary' => $this->callGetFinanceSummary($request, $journal, $arguments),
                'search_ai_memory' => $this->callSearchAiMemory($request, $journal, $arguments),
                'get_life_insights' => $this->callGetLifeInsights($request, $journal, $arguments),
                'run_life_simulation' => $this->callRunLifeSimulation($request, $journal, $arguments),
                'get_pending_raw_evidence' => $this->callGetPendingRawEvidence($request, $journal, $arguments),
                'get_people_intelligence' => $this->callGetPeopleIntelligence($request, $journal, $arguments),
                'get_owner_intelligence' => $this->callGetOwnerIntelligence($request, $journal, $arguments),
                'get_data_quality' => $this->callGetDataQuality($request, $journal, $arguments),
                'get_life_patterns' => $this->callGetLifePatterns($request, $journal, $arguments),
                'get_personal_evolution' => $this->callGetPersonalEvolution($request, $journal, $arguments),
                'get_predictions' => $this->callGetPredictions($request, $journal),
                'get_behavioral_intelligence' => $this->callGetBehavioralIntelligence($request, $journal),
                'get_decision_analysis' => $this->callGetDecisionAnalysis($request, $journal),
                'list_scenarios' => $this->callListScenarios($request, $journal),
                'compare_scenarios' => $this->callCompareScenarios($request, $journal, $arguments),
                'get_self_analysis' => $this->callGetSelfAnalysis($request, $journal, $arguments),
                'get_ml_status' => $this->callGetMlStatus($request, $journal),
                'list_ml_models' => $this->callListMlModels($request, $journal),
                'get_ml_predictions' => $this->callGetMlPredictions($request, $journal),
                'get_ml_analytics_overlay' => $this->callGetMlAnalyticsOverlay($request, $journal),
                'get_recommendations' => $this->callGetRecommendations($request, $journal, $arguments),
                'get_raw_evidence' => $this->callGetRawEvidence($request, $journal, $arguments),
                'list_attachments' => $this->callListAttachments($request, $journal, $arguments),
                'update_entry' => $this->callUpdateEntry($request, $journal, $arguments),
                'update_notes' => $this->callUpdateNotes($request, $journal, $arguments),
                'reset_notes' => $this->callResetNotes($request, $journal, $arguments),
                'update_module' => $this->callUpdateModule($request, $journal, $arguments),
                'reset_module' => $this->callResetModule($request, $journal, $arguments),
                'manage_reading_books' => $this->callManageReadingBooks($request, $journal, $arguments),
                'bulk_update_entries' => $this->callBulkUpdateEntries($request, $journal, $arguments),
                'record_assertion' => $this->callRecordAssertion($request, $journal, $arguments),
                'record_event' => $this->callRecordEvent($request, $journal, $arguments),
                'log_health_metric' => $this->callLogHealthMetric($request, $journal, $arguments),
                'log_nutrition_item' => $this->callLogNutritionItem($request, $journal, $arguments),
                'log_social_interaction' => $this->callLogSocialInteraction($request, $journal, $arguments),
                'log_financial_transaction' => $this->callLogFinancialTransaction($request, $journal, $arguments),
                'log_digital_activity' => $this->callLogDigitalActivity($request, $journal, $arguments),
                'manage_goal' => $this->callManageGoal($request, $journal, $arguments),
                'generate_report' => $this->callGenerateReport($request, $journal, $arguments),
                'delete_report' => $this->callDeleteReport($request, $journal, $arguments),
                'record_decision' => $this->callRecordDecision($request, $journal, $arguments),
                'record_media' => $this->callRecordMedia($request, $journal, $arguments),
                'record_raw_evidence' => $this->callRecordRawEvidence($request, $journal, $arguments),
                'upload_attachment' => $this->callUploadAttachment($request, $journal, $arguments),
                'resolve_validation_issue' => $this->callResolveValidationIssue($request, $journal, $arguments),
                'discover_life_patterns' => $this->callDiscoverLifePatterns($request, $journal),
                'update_pattern_status' => $this->callUpdatePatternStatus($request, $journal, $arguments),
                'record_personal_belief' => $this->callRecordPersonalBelief($request, $journal, $arguments),
                'generate_predictions' => $this->callGeneratePredictions($request, $journal, $arguments),
                'evaluate_predictions' => $this->callEvaluatePredictions($request, $journal),
                'update_behavioral_experiment' => $this->callUpdateBehavioralExperiment($request, $journal, $arguments),
                'create_life_scenario' => $this->callCreateLifeScenario($request, $journal, $arguments),
                'generate_self_analysis' => $this->callGenerateSelfAnalysis($request, $journal, $arguments),
                'train_ml_model' => $this->callTrainMlModel($request, $journal, $arguments),
                'run_ml_inference' => $this->callRunMlInference($request, $journal, $arguments),
                'submit_ml_feedback' => $this->callSubmitMlFeedback($request, $journal, $arguments),
                'rollback_ml_model' => $this->callRollbackMlModel($request, $journal, $arguments),
                'submit_day_synthesis' => $this->callSubmitDaySynthesis($request, $journal, $arguments),
                'synthesize_day_with_ai' => $this->callSynthesizeDayWithAi($request, $journal, $arguments),
                'upsert_person_dossier' => $this->callUpsertPersonDossier($request, $journal, $arguments),
            };
        } catch (ValidationException $e) {
            return $this->toolError($id, $this->formatValidationErrors($e), $protocolVersion);
        } catch (AuthorizationException $e) {
            return $this->toolError($id, $e->getMessage(), $protocolVersion);
        } catch (ModelNotFoundException) {
            return $this->toolError($id, 'No journal entry found for the requested date.', $protocolVersion);
        }

        return $this->jsonRpcResult($id, [
            'content' => [
                [
                    'type' => 'text',
                    'text' => $text,
                ],
            ],
            'isError' => false,
        ], $protocolVersion);
    }

    private function callGetJournalSchema(Request $request, Journal $journal): string
    {
        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:get_journal_schema',
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::READ,
        )->execute();

        return LlmModuleSchema::toMarkdown($journal, url('/'));
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetEntry(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        if (!checkdate($month, $day, $year)) {
            throw ValidationException::withMessages(['date' => 'Date is invalid.']);
        }

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:get_entry',
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::READ,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetEntries(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->optionalInt($arguments, 'month');

        if (!checkdate($month ?? 1, 1, $year)) {
            throw ValidationException::withMessages(['date' => 'Date is invalid.']);
        }

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:get_entries',
            year: $year,
            month: $month,
            day: null,
            action: LlmAccessAction::READ,
        )->execute();

        return new GetJournalEntriesMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callSearchEntries(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:search_entries',
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::READ,
        )->execute();

        $people = [];
        if (isset($arguments['people'])) {
            $people = is_array($arguments['people'])
                ? array_values(array_filter(array_map(static fn(mixed $v): string => is_string($v) ? $v : '', $arguments['people'])))
                : (is_string($arguments['people']) ? [$arguments['people']] : []);
        }

        $tags = [];
        if (isset($arguments['tags'])) {
            $tags = is_array($arguments['tags'])
                ? array_values(array_filter(array_map(static fn(mixed $v): string => is_string($v) ? $v : '', $arguments['tags'])))
                : (is_string($arguments['tags']) ? [$arguments['tags']] : []);
        }

        $result = new SearchJournalEntries(
            journal: $journal,
            query: is_string($arguments['query'] ?? ($arguments['q'] ?? null))
                ? (string) ($arguments['query'] ?? $arguments['q'])
                : null,
            from: is_string($arguments['from'] ?? null) ? $arguments['from'] : null,
            to: is_string($arguments['to'] ?? null) ? $arguments['to'] : null,
            mood: is_string($arguments['mood'] ?? null) ? $arguments['mood'] : null,
            energy: is_string($arguments['energy'] ?? null) ? $arguments['energy'] : null,
            health: is_string($arguments['health'] ?? null) ? $arguments['health'] : null,
            dayType: is_string($arguments['day_type'] ?? null) ? $arguments['day_type'] : null,
            workMode: is_string($arguments['work_mode'] ?? null) ? $arguments['work_mode'] : null,
            workLoad: is_string($arguments['work_load'] ?? null) ? $arguments['work_load'] : null,
            workProcrastinated: is_string($arguments['work_procrastinated'] ?? null) ? $arguments['work_procrastinated'] : null,
            physicalActivity: is_string($arguments['physical_activity'] ?? null) ? $arguments['physical_activity'] : null,
            sexualActivity: is_string($arguments['sexual_activity'] ?? null) ? $arguments['sexual_activity'] : null,
            hobbies: is_string($arguments['hobbies'] ?? null) ? $arguments['hobbies'] : null,
            weather: is_string($arguments['weather'] ?? null) ? $arguments['weather'] : null,
            people: $people,
            tags: $tags,
            sort: ($arguments['sort'] ?? 'newest') === 'oldest' ? 'oldest' : 'newest',
            page: $this->optionalInt($arguments, 'page') ?? 1,
            perPage: $this->optionalInt($arguments, 'per_page') ?? 25,
        )->execute();

        return SearchJournalEntries::toMarkdown($journal, $result);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetStats(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:get_stats',
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::READ,
        )->execute();

        $from = is_string($arguments['from'] ?? null) ? $arguments['from'] : null;
        $to = is_string($arguments['to'] ?? null) ? $arguments['to'] : null;
        $defaultRange = ($from !== null || $to !== null) ? 'custom' : 'all';
        $range = is_string($arguments['range'] ?? null) ? $arguments['range'] : $defaultRange;

        $stats = new GetJournalAnalytics(
            journal: $journal,
            range: $range,
            date: is_string($arguments['date'] ?? null) ? $arguments['date'] : null,
            year: $this->optionalInt($arguments, 'year'),
            month: $this->optionalInt($arguments, 'month'),
            from: $from,
            to: $to,
        )->execute();

        return GetJournalAnalytics::toMarkdown($journal, $stats);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callBulkUpdateEntries(Request $request, Journal $journal, array $arguments): string
    {
        $entries = $arguments['entries'] ?? null;
        if (!is_array($entries)) {
            throw ValidationException::withMessages(['entries' => 'The entries field must be an array.']);
        }

        $result = new BulkUpdateJournalEntriesForLLM(
            journal: $journal,
            entries: $entries,
            atomic: (bool) ($arguments['atomic'] ?? false),
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:bulk_update_entries',
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::WRITE,
        )->execute();

        return (string) json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetAssertions(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_assertions', null, null, null, LlmAccessAction::READ)->execute();

        $query = DataAssertion::query()
            ->where('journal_id', $journal->id)
            ->whereNull('invalidated_at')
            ->with(['evidences.sourceRecord', 'subjectEntity']);

        if (is_string($arguments['domain'] ?? null) && $arguments['domain'] !== '') {
            $query->where('domain', $arguments['domain']);
        }
        if (is_string($arguments['attribute_key'] ?? null) && $arguments['attribute_key'] !== '') {
            $query->where('attribute_key', $arguments['attribute_key']);
        }

        $items = $query->orderByDesc('observed_at')->orderByDesc('id')->limit(100)->get();

        return (string) json_encode(['assertions' => $items->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetEvents(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_events', null, null, null, LlmAccessAction::READ)->execute();

        $query = LifeEvent::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_event_id')
            ->with(['eventSources.sourceRecord', 'entities', 'outgoingRelations']);

        if (is_string($arguments['from'] ?? null) && $arguments['from'] !== '') {
            $query->where('event_date', '>=', $arguments['from']);
        }
        if (is_string($arguments['to'] ?? null) && $arguments['to'] !== '') {
            $query->where('event_date', '<=', $arguments['to']);
        }
        if (is_string($arguments['event_type'] ?? null) && $arguments['event_type'] !== '') {
            $query->where('event_type', $arguments['event_type']);
        }

        $items = $query->orderByDesc('event_date')->orderByDesc('id')->limit(100)->get();

        return (string) json_encode(['events' => $items->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetEntities(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_entities', null, null, null, LlmAccessAction::READ)->execute();

        $query = JournalEntity::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_entity_id')
            ->with('aliases');

        if (is_string($arguments['entity_type'] ?? null) && $arguments['entity_type'] !== '') {
            $query->where('entity_type', $arguments['entity_type']);
        }

        return (string) json_encode(['entities' => $query->orderBy('canonical_name')->limit(200)->get()->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetTimeline(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_timeline', null, null, null, LlmAccessAction::READ)->execute();

        $minConf = $arguments['min_confidence'] ?? null;

        $timeline = new GetUnifiedLifeTimeline(
            journal: $journal,
            horizon: is_string($arguments['horizon'] ?? null) ? $arguments['horizon'] : 'month',
            anchorDate: is_string($arguments['anchor'] ?? null) ? $arguments['anchor'] : null,
            from: is_string($arguments['from'] ?? null) ? $arguments['from'] : null,
            to: is_string($arguments['to'] ?? null) ? $arguments['to'] : null,
            eventType: is_string($arguments['event_type'] ?? null) ? $arguments['event_type'] : null,
            module: is_string($arguments['module'] ?? null) ? $arguments['module'] : null,
            person: is_string($arguments['person'] ?? null) ? $arguments['person'] : null,
            tag: is_string($arguments['tag'] ?? null) ? $arguments['tag'] : null,
            sourceType: is_string($arguments['source_type'] ?? null) ? $arguments['source_type'] : null,
            minConfidence: is_numeric($minConf) ? (float) $minConf : null,
            inferenceLevel: is_string($arguments['inference_level'] ?? null) ? $arguments['inference_level'] : null,
            status: is_string($arguments['status'] ?? null) ? $arguments['status'] : null,
            query: is_string($arguments['q'] ?? null) ? $arguments['q'] : null,
            groupBy: is_string($arguments['group_by'] ?? null) ? $arguments['group_by'] : 'day',
            sort: ($arguments['sort'] ?? 'newest') === 'oldest' ? 'oldest' : 'newest',
            includeModuleItems: (bool) ($arguments['include_modules'] ?? true),
            limit: $this->optionalInt($arguments, 'limit') ?? 200,
        )->execute();

        return (string) json_encode($timeline, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetGoals(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_goals', null, null, null, LlmAccessAction::READ)->execute();

        $query = Goal::query()->where('journal_id', $journal->id)->with(['milestones', 'progressLogs']);
        if (is_string($arguments['status'] ?? null) && $arguments['status'] !== '') {
            $query->where('status', $arguments['status']);
        }
        if (is_string($arguments['category'] ?? null) && $arguments['category'] !== '') {
            $query->where('category', $arguments['category']);
        }

        $goals = $query->orderByDesc('updated_at')->get()->map(static fn(Goal $g): array => array_merge($g->toArray(), [
            'progress_percent' => $g->progressPercent(),
        ]))->all();

        return (string) json_encode(['goals' => $goals], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callAskLifeIntelligence(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['question'] ?? null) || mb_trim($arguments['question']) === '') {
            throw ValidationException::withMessages(['question' => 'question is required.']);
        }

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:ask_life_intelligence', null, null, null, LlmAccessAction::READ)->execute();

        $answer = new AnswerLifeIntelligenceQuery(
            journal: $journal,
            question: $arguments['question'],
            from: is_string($arguments['from'] ?? null) ? $arguments['from'] : null,
            to: is_string($arguments['to'] ?? null) ? $arguments['to'] : null,
        )->execute();

        return (string) json_encode($answer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function callListReports(Request $request, Journal $journal): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:list_reports', null, null, null, LlmAccessAction::READ)->execute();

        $reports = HistoricalReport::query()
            ->where('journal_id', $journal->id)
            ->with('versions')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return (string) json_encode(['reports' => $reports->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGenerateReport(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['start_date'] ?? null) || !is_string($arguments['end_date'] ?? null)) {
            throw ValidationException::withMessages(['date_range' => 'start_date and end_date are required.']);
        }

        $report = GenerateHistoricalReport::createConfiguration($journal, $arguments);
        $version = GenerateHistoricalReport::generateNewVersion($report, async: (bool) ($arguments['async'] ?? false));

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:generate_report', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode([
            'report' => $report->fresh()?->toArray(),
            'version' => $version->toArray(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetKnowledgeGraph(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_knowledge_graph', null, null, null, LlmAccessAction::READ)->execute();

        $service = app(KnowledgeGraphService::class);
        $snapshot = $service->getGraphSnapshot(
            journal: $journal,
            nodeType: is_string($arguments['node_type'] ?? null) ? $arguments['node_type'] : null,
            asOfDate: is_string($arguments['as_of'] ?? null) ? $arguments['as_of'] : null,
            search: is_string($arguments['q'] ?? null) ? $arguments['q'] : null,
            limit: $this->optionalInt($arguments, 'limit') ?? 140,
        );

        $traversal = null;
        if (is_string($arguments['focus_node'] ?? null) && $arguments['focus_node'] !== '') {
            $traversal = $service->traverse($journal, $arguments['focus_node'], 2);
        }

        return (string) json_encode(['graph' => $snapshot, 'traversal' => $traversal], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetLifeImpacts(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_life_impacts', null, null, null, LlmAccessAction::READ)->execute();

        $minSamples = $this->optionalInt($arguments, 'min_samples') ?? 3;
        $impacts = app(KnowledgeGraphService::class)->analyzeLifeImpacts($journal, max(1, $minSamples));

        return (string) json_encode($impacts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function callGetDecisions(Request $request, Journal $journal): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_decisions', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode(app(DecisionIntelligenceService::class)->retrospectiveSummary($journal), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetMedia(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_media', null, null, null, LlmAccessAction::READ)->execute();

        $rawType = $arguments['media_type'] ?? $arguments['type'] ?? null;
        $type = is_string($rawType) && mb_trim($rawType) !== '' ? mb_trim($rawType) : null;
        $rawTopic = $arguments['topic'] ?? $arguments['interest'] ?? null;
        $topic = is_string($rawTopic) && mb_trim($rawTopic) !== '' ? mb_trim($rawTopic) : null;

        return (string) json_encode(app(MediaIntelligenceService::class)->analyze($journal, $type, $topic), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetFinanceSummary(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_finance_summary', null, null, null, LlmAccessAction::READ)->execute();

        if (!$journal->allow_finance_in_external_ai) {
            throw new AuthorizationException('Financial data access for external AI integrations is disabled on this journal (allow_finance_in_external_ai = false).');
        }

        $from = is_string($arguments['from'] ?? null) ? $arguments['from'] : null;
        $to = is_string($arguments['to'] ?? null) ? $arguments['to'] : null;

        return (string) json_encode(app(FinanceIntelligenceService::class)->analyze($journal, $from, $to), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callSearchAiMemory(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:search_ai_memory', null, null, null, LlmAccessAction::READ)->execute();

        $query = is_string($arguments['query'] ?? null) ? $arguments['query'] : '';
        $items = app(PersonalAiMemoryService::class)->retrieve($journal, $query, [
            'domain' => is_string($arguments['domain'] ?? null) ? $arguments['domain'] : null,
            'memory_type' => is_string($arguments['memory_type'] ?? null) ? $arguments['memory_type'] : null,
            'entity' => is_string($arguments['entity'] ?? null) ? $arguments['entity'] : null,
            'from' => is_string($arguments['from'] ?? null) ? $arguments['from'] : null,
            'to' => is_string($arguments['to'] ?? null) ? $arguments['to'] : null,
        ], $this->optionalInt($arguments, 'limit') ?? 15);

        return (string) json_encode(['memories' => $items], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetLifeInsights(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_life_insights', null, null, null, LlmAccessAction::READ)->execute();

        if (LifeInsight::query()->where('journal_id', $journal->id)->count() === 0 || ($arguments['refresh'] ?? false) === true) {
            app(LifeInsightsEngine::class)->generateAndPersist($journal);
        }

        $insights = LifeInsight::query()->where('journal_id', $journal->id)->orderByDesc('generated_at')->limit(30)->get();

        return (string) json_encode(['insights' => $insights->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callRunLifeSimulation(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:run_life_simulation', null, null, null, LlmAccessAction::READ)->execute();

        $type = is_string($arguments['scenario_type'] ?? null) ? $arguments['scenario_type'] : 'habit_or_workout_frequency';
        $params = is_array($arguments['parameters'] ?? null) ? $arguments['parameters'] : [];

        return (string) json_encode(app(LifeSimulationService::class)->simulate($journal, $type, $params), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callDeleteReport(Request $request, Journal $journal, array $arguments): string
    {
        $reportId = $this->requireInt($arguments, 'report_id');
        $record = HistoricalReport::query()->where('journal_id', $journal->id)->findOrFail($reportId);

        new DestroyHistoricalReport($record)->execute();
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:delete_report', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['deleted' => true, 'report_id' => $reportId], JSON_PRETTY_PRINT);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callRecordDecision(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['title'] ?? null) || mb_trim($arguments['title']) === '') {
            throw ValidationException::withMessages(['title' => 'title is required.']);
        }

        $decision = app(DecisionIntelligenceService::class)->createDecision($journal, $arguments);
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:record_decision', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['decision' => $decision->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callRecordMedia(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['title'] ?? null) || mb_trim($arguments['title']) === '') {
            throw ValidationException::withMessages(['title' => 'title is required.']);
        }
        $type = is_string($arguments['media_type'] ?? null) && in_array($arguments['media_type'], MediaItem::MEDIA_TYPES, true)
            ? $arguments['media_type']
            : 'movie';

        $item = MediaItem::query()->create([
            'journal_id' => $journal->id,
            'media_type' => $type,
            'title' => mb_trim($arguments['title']),
            'creator' => is_string($arguments['creator'] ?? null) ? $arguments['creator'] : null,
            'consumed_at' => is_string($arguments['consumed_at'] ?? null) ? $arguments['consumed_at'] : now()->toDateString(),
            'completion_status' => is_string($arguments['completion_status'] ?? null) && in_array($arguments['completion_status'], MediaItem::COMPLETION_STATUSES, true)
                ? $arguments['completion_status']
                : 'completed',
            'rating' => $this->optionalInt($arguments, 'rating'),
            'notes' => is_string($arguments['notes'] ?? null) ? $arguments['notes'] : null,
            'topics' => is_array($arguments['topics'] ?? null) ? $arguments['topics'] : null,
            'interests' => is_array($arguments['interests'] ?? null) ? $arguments['interests'] : null,
            'related_people' => is_array($arguments['related_people'] ?? null) ? $arguments['related_people'] : null,
        ]);

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:record_media', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['media_item' => $item->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callLogHealthMetric(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['metric_type'] ?? null) || !is_numeric($arguments['value'] ?? null) || !is_string($arguments['unit'] ?? null)) {
            throw ValidationException::withMessages(['health_metric' => 'metric_type, value, and unit are required.']);
        }
        $source = $this->resolveMcpSource($journal, $arguments);
        $entry = $this->resolveMcpEntry($journal, is_string($arguments['date'] ?? null) ? $arguments['date'] : null);

        $metric = new LogHealthMetric(
            journal: $journal,
            metricType: $arguments['metric_type'],
            value: (float) $arguments['value'],
            unit: $arguments['unit'],
            entry: $entry,
            measuredAt: is_string($arguments['measured_at'] ?? null) ? $arguments['measured_at'] : null,
            device: is_string($arguments['device'] ?? null) ? $arguments['device'] : null,
            methodology: is_string($arguments['methodology'] ?? null) ? $arguments['methodology'] : null,
            measurementKind: is_string($arguments['measurement_kind'] ?? null) ? $arguments['measurement_kind'] : 'measured',
            confidence: is_numeric($arguments['confidence'] ?? null) ? (float) $arguments['confidence'] : null,
            inferenceLevel: is_string($arguments['inference_level'] ?? null) ? $arguments['inference_level'] : 'observed',
            sourceRecord: $source,
            notes: is_string($arguments['notes'] ?? null) ? $arguments['notes'] : null,
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:log_health_metric', $entry?->year, $entry?->month, $entry?->day, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['health_metric' => $metric->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callLogNutritionItem(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['food_name'] ?? null)) {
            throw ValidationException::withMessages(['food_name' => 'food_name is required.']);
        }
        $source = $this->resolveMcpSource($journal, $arguments);
        $entry = $this->resolveMcpEntry($journal, is_string($arguments['date'] ?? null) ? $arguments['date'] : null);

        $item = new LogNutritionItem(
            journal: $journal,
            foodName: $arguments['food_name'],
            mealType: is_string($arguments['meal_type'] ?? null) ? $arguments['meal_type'] : 'meal',
            entry: $entry,
            eatenAt: is_string($arguments['eaten_at'] ?? null) ? $arguments['eaten_at'] : null,
            calories: is_numeric($arguments['calories'] ?? null) ? (float) $arguments['calories'] : null,
            proteinG: is_numeric($arguments['protein_g'] ?? null) ? (float) $arguments['protein_g'] : null,
            carbsG: is_numeric($arguments['carbs_g'] ?? null) ? (float) $arguments['carbs_g'] : null,
            fatsG: is_numeric($arguments['fats_g'] ?? null) ? (float) $arguments['fats_g'] : null,
            fiberG: is_numeric($arguments['fiber_g'] ?? null) ? (float) $arguments['fiber_g'] : null,
            waterMl: $this->optionalInt($arguments, 'water_ml'),
            measurementKind: is_string($arguments['measurement_kind'] ?? null) ? $arguments['measurement_kind'] : 'estimated',
            estimationSource: is_string($arguments['estimation_source'] ?? null) ? $arguments['estimation_source'] : null,
            confidence: is_numeric($arguments['confidence'] ?? null) ? (float) $arguments['confidence'] : null,
            sourceRecord: $source,
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:log_nutrition_item', $entry?->year, $entry?->month, $entry?->day, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['nutrition_item' => $item->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callLogSocialInteraction(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['person_name'] ?? null)) {
            throw ValidationException::withMessages(['person_name' => 'person_name is required.']);
        }
        $source = $this->resolveMcpSource($journal, $arguments);
        $entry = $this->resolveMcpEntry($journal, is_string($arguments['date'] ?? null) ? $arguments['date'] : null);

        $item = new LogSocialInteraction(
            journal: $journal,
            personName: $arguments['person_name'],
            interactionType: is_string($arguments['interaction_type'] ?? null) ? $arguments['interaction_type'] : 'conversation',
            channel: is_string($arguments['channel'] ?? null) ? $arguments['channel'] : 'in_person',
            entry: $entry,
            durationMinutes: $this->optionalInt($arguments, 'duration_minutes'),
            initiator: is_string($arguments['initiator'] ?? null) ? $arguments['initiator'] : null,
            context: is_string($arguments['context'] ?? null) ? $arguments['context'] : null,
            sharedActivity: is_string($arguments['shared_activity'] ?? null) ? $arguments['shared_activity'] : null,
            interactedAt: is_string($arguments['interacted_at'] ?? null) ? $arguments['interacted_at'] : null,
            sourceRecord: $source,
            confidence: is_numeric($arguments['confidence'] ?? null) ? (float) $arguments['confidence'] : null,
            inferenceLevel: is_string($arguments['inference_level'] ?? null) ? $arguments['inference_level'] : 'observed',
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:log_social_interaction', $entry?->year, $entry?->month, $entry?->day, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['social_interaction' => $item->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callLogFinancialTransaction(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['transaction_type'] ?? null) || !is_numeric($arguments['amount'] ?? null)) {
            throw ValidationException::withMessages(['transaction' => 'transaction_type and amount are required.']);
        }
        $source = $this->resolveMcpSource($journal, $arguments);
        $entry = $this->resolveMcpEntry($journal, is_string($arguments['date'] ?? null) ? $arguments['date'] : null);

        $tx = new LogFinancialTransaction(
            journal: $journal,
            transactionType: $arguments['transaction_type'],
            amount: (float) $arguments['amount'],
            currency: is_string($arguments['currency'] ?? null) ? $arguments['currency'] : 'EUR',
            category: is_string($arguments['category'] ?? null) ? $arguments['category'] : null,
            merchant: is_string($arguments['merchant'] ?? null) ? $arguments['merchant'] : null,
            paymentMethod: is_string($arguments['payment_method'] ?? null) ? $arguments['payment_method'] : null,
            isRecurring: (bool) ($arguments['is_recurring'] ?? false),
            isSubscription: (bool) ($arguments['is_subscription'] ?? false),
            transactionStatus: is_string($arguments['transaction_status'] ?? null) ? $arguments['transaction_status'] : 'unverified',
            entry: $entry,
            transactedAt: is_string($arguments['transacted_at'] ?? null) ? $arguments['transacted_at'] : null,
            description: is_string($arguments['description'] ?? null) ? $arguments['description'] : null,
            sourceRecord: $source,
            confidence: is_numeric($arguments['confidence'] ?? null) ? (float) $arguments['confidence'] : null,
            inferenceLevel: is_string($arguments['inference_level'] ?? null) ? $arguments['inference_level'] : 'observed',
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:log_financial_transaction', $entry?->year, $entry?->month, $entry?->day, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['transaction' => $tx->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callLogDigitalActivity(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['date'] ?? null)) {
            throw ValidationException::withMessages(['date' => 'date (YYYY-MM-DD) is required.']);
        }
        $entry = $this->resolveMcpEntry($journal, $arguments['date']);
        if ($entry === null) {
            throw ValidationException::withMessages(['date' => 'Invalid date.']);
        }
        $source = $this->resolveMcpSource($journal, $arguments);

        $record = new LogDigitalActivity(
            entry: $entry,
            screenTimeMinutes: $this->optionalInt($arguments, 'screen_time_minutes'),
            desktopMinutes: $this->optionalInt($arguments, 'desktop_minutes'),
            socialMediaMinutes: $this->optionalInt($arguments, 'social_media_minutes'),
            gamingMinutes: $this->optionalInt($arguments, 'gaming_minutes'),
            musicMinutes: $this->optionalInt($arguments, 'music_minutes'),
            videoMinutes: $this->optionalInt($arguments, 'video_minutes'),
            appUsage: is_array($arguments['app_usage'] ?? null) ? $arguments['app_usage'] : null,
            browserActivity: is_array($arguments['browser_activity'] ?? null) ? $arguments['browser_activity'] : null,
            contentConsumed: is_array($arguments['content_consumed'] ?? null) ? $arguments['content_consumed'] : null,
            measurementKind: is_string($arguments['measurement_kind'] ?? null) ? $arguments['measurement_kind'] : 'measured',
            sourceRecord: $source,
            confidence: is_numeric($arguments['confidence'] ?? null) ? (float) $arguments['confidence'] : null,
            inferenceLevel: is_string($arguments['inference_level'] ?? null) ? $arguments['inference_level'] : 'observed',
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:log_digital_activity', $entry->year, $entry->month, $entry->day, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['digital_activity' => $record->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callManageGoal(Request $request, Journal $journal, array $arguments): string
    {
        $action = is_string($arguments['action'] ?? null) ? $arguments['action'] : 'create';

        if ($action === 'record_progress') {
            $goalId = $this->requireInt($arguments, 'goal_id');
            if (!is_numeric($arguments['value'] ?? null)) {
                throw ValidationException::withMessages(['value' => 'value is required for record_progress.']);
            }
            $goal = Goal::query()->where('journal_id', $journal->id)->findOrFail($goalId);
            $log = ManageGoal::recordProgress(
                goal: $goal,
                value: (float) $arguments['value'],
                recordedDate: is_string($arguments['recorded_date'] ?? null) ? $arguments['recorded_date'] : null,
                note: is_string($arguments['note'] ?? null) ? $arguments['note'] : null,
                isCumulative: (bool) ($arguments['is_cumulative'] ?? false),
            );
            new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:manage_goal', null, null, null, LlmAccessAction::WRITE)->execute();

            return (string) json_encode(['progress_log' => $log->toArray(), 'goal' => $goal->fresh('milestones')?->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $goal = ManageGoal::create(
            $journal,
            $arguments,
            is_array($arguments['milestones'] ?? null) ? $arguments['milestones'] : [],
        );
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:manage_goal', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['goal' => $goal->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function resolveMcpSource(Journal $journal, array $arguments): ?\App\Models\SourceRecord
    {
        if (!is_string($arguments['source_type'] ?? null) || !is_string($arguments['source_identifier'] ?? null)) {
            return null;
        }

        return new ResolveSourceRecord(
            journal: $journal,
            sourceType: $arguments['source_type'],
            sourceIdentifier: $arguments['source_identifier'],
            sourceTimestamp: is_string($arguments['source_timestamp'] ?? null) ? $arguments['source_timestamp'] : null,
            excerpt: is_string($arguments['evidence_excerpt'] ?? null) ? $arguments['evidence_excerpt'] : null,
        )->execute();
    }

    private function resolveMcpEntry(Journal $journal, ?string $dateStr): ?JournalEntry
    {
        if ($dateStr === null || mb_trim($dateStr) === '') {
            return null;
        }
        $d = Date::parse($dateStr);

        return JournalEntry::query()->firstOrCreate([
            'journal_id' => $journal->id,
            'year' => $d->year,
            'month' => $d->month,
            'day' => $d->day,
        ]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callRecordAssertion(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['domain'] ?? null) || !is_string($arguments['attribute_key'] ?? null)) {
            throw ValidationException::withMessages(['assertion' => 'domain and attribute_key are required.']);
        }

        $source = null;
        if (is_string($arguments['source_type'] ?? null) && is_string($arguments['source_identifier'] ?? null)) {
            $source = new ResolveSourceRecord(
                journal: $journal,
                sourceType: $arguments['source_type'],
                sourceIdentifier: $arguments['source_identifier'],
                sourceTimestamp: is_string($arguments['source_timestamp'] ?? null) ? $arguments['source_timestamp'] : null,
                excerpt: is_string($arguments['evidence_excerpt'] ?? null) ? $arguments['evidence_excerpt'] : null,
            )->execute();
        }

        $assertion = new RecordDataAssertion(
            journal: $journal,
            domain: $arguments['domain'],
            attributeKey: $arguments['attribute_key'],
            value: $arguments['value'] ?? null,
            unit: is_string($arguments['unit'] ?? null) ? $arguments['unit'] : null,
            assertionKind: is_string($arguments['assertion_kind'] ?? null) ? $arguments['assertion_kind'] : 'fact',
            missingState: is_string($arguments['missing_state'] ?? null) ? $arguments['missing_state'] : 'true',
            inferenceLevel: is_string($arguments['inference_level'] ?? null) ? $arguments['inference_level'] : 'extracted',
            verificationStatus: is_string($arguments['verification_status'] ?? null) ? $arguments['verification_status'] : 'unverified',
            confidence: isset($arguments['confidence']) && is_numeric($arguments['confidence']) ? (float) $arguments['confidence'] : null,
            extractionMethod: 'mcp',
            observedAt: is_string($arguments['observed_at'] ?? null) ? $arguments['observed_at'] : null,
            evidences: $source !== null ? [['source' => $source, 'excerpt' => is_string($arguments['evidence_excerpt'] ?? null) ? $arguments['evidence_excerpt'] : null]] : [],
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:record_assertion', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['assertion' => $assertion->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callRecordEvent(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['event_type'] ?? null) || !is_string($arguments['name'] ?? null)) {
            throw ValidationException::withMessages(['event' => 'event_type and name are required.']);
        }

        $source = null;
        if (is_string($arguments['source_type'] ?? null) && is_string($arguments['source_identifier'] ?? null)) {
            $source = new ResolveSourceRecord(
                journal: $journal,
                sourceType: $arguments['source_type'],
                sourceIdentifier: $arguments['source_identifier'],
                sourceTimestamp: is_string($arguments['source_timestamp'] ?? null) ? $arguments['source_timestamp'] : null,
                excerpt: is_string($arguments['evidence_excerpt'] ?? null) ? $arguments['evidence_excerpt'] : null,
            )->execute();
        }

        $result = new RecordLifeEvent(
            journal: $journal,
            eventType: $arguments['event_type'],
            name: $arguments['name'],
            description: is_string($arguments['description'] ?? null) ? $arguments['description'] : null,
            eventDate: is_string($arguments['event_date'] ?? null) ? $arguments['event_date'] : null,
            startedAt: is_string($arguments['started_at'] ?? null) ? $arguments['started_at'] : null,
            endedAt: is_string($arguments['ended_at'] ?? null) ? $arguments['ended_at'] : null,
            durationMinutes: $this->optionalInt($arguments, 'duration_minutes'),
            temporalPrecision: is_string($arguments['temporal_precision'] ?? null) ? $arguments['temporal_precision'] : 'day',
            dateUncertainty: is_string($arguments['date_uncertainty'] ?? null) ? $arguments['date_uncertainty'] : null,
            status: is_string($arguments['status'] ?? null) ? $arguments['status'] : 'actual',
            inferenceLevel: is_string($arguments['inference_level'] ?? null) ? $arguments['inference_level'] : 'extracted',
            verificationStatus: is_string($arguments['verification_status'] ?? null) ? $arguments['verification_status'] : 'unverified',
            confidence: isset($arguments['confidence']) && is_numeric($arguments['confidence']) ? (float) $arguments['confidence'] : null,
            extractionMethod: 'mcp',
            sourceRecord: $source,
            evidenceExcerpt: is_string($arguments['evidence_excerpt'] ?? null) ? $arguments['evidence_excerpt'] : null,
            people: is_array($arguments['people'] ?? null) ? array_values(array_filter($arguments['people'], 'is_string')) : [],
            locations: is_array($arguments['locations'] ?? null) ? array_values(array_filter($arguments['locations'], 'is_string')) : [],
            organizations: is_array($arguments['organizations'] ?? null) ? array_values(array_filter($arguments['organizations'], 'is_string')) : [],
            projects: is_array($arguments['projects'] ?? null) ? array_values(array_filter($arguments['projects'], 'is_string')) : [],
            activities: is_array($arguments['activities'] ?? null) ? array_values(array_filter($arguments['activities'], 'is_string')) : [],
        )->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:record_event', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode([
            'resolution' => $result['resolution'],
            'matched_event_id' => $result['matched_event_id'],
            'similarity_score' => $result['similarity_score'],
            'event' => $result['event']->toArray(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callUpdateEntry(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        $notes = null;
        if (array_key_exists('notes', $arguments) && $arguments['notes'] !== null) {
            if (!is_string($arguments['notes'])) {
                throw ValidationException::withMessages(['notes' => 'Notes must be a string.']);
            }
            $notes = $arguments['notes'];
        }

        $modules = $arguments['modules'] ?? [];
        if (!is_array($modules)) {
            throw ValidationException::withMessages(['modules' => 'Modules must be an object.']);
        }

        $resetModules = $arguments['reset_modules'] ?? [];
        if (!is_array($resetModules)) {
            throw ValidationException::withMessages(['reset_modules' => 'reset_modules must be an array.']);
        }

        $addBooks = $arguments['add_books'] ?? [];
        if (!is_array($addBooks)) {
            throw ValidationException::withMessages(['add_books' => 'add_books must be an array.']);
        }

        $removeBooks = $arguments['remove_books'] ?? [];
        if (!is_array($removeBooks)) {
            throw ValidationException::withMessages(['remove_books' => 'remove_books must be an array.']);
        }

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            notes: $notes,
            appendNotes: (bool) ($arguments['append_notes'] ?? false),
            resetNotes: (bool) ($arguments['reset_notes'] ?? false),
            modules: $modules,
            resetModules: $resetModules,
            addBooks: $addBooks,
            removeBooks: $removeBooks,
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:update_entry',
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callUpdateNotes(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        if (!isset($arguments['notes']) || !is_string($arguments['notes'])) {
            throw ValidationException::withMessages(['notes' => 'Notes is required and must be a string.']);
        }

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            notes: $arguments['notes'],
            appendNotes: (bool) ($arguments['append'] ?? false),
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:update_notes',
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callResetNotes(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            resetNotes: true,
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:reset_notes',
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callUpdateModule(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        if (!isset($arguments['module']) || !is_string($arguments['module'])) {
            throw ValidationException::withMessages(['module' => 'Module key is required and must be a string.']);
        }

        if (!isset($arguments['data']) || !is_array($arguments['data'])) {
            throw ValidationException::withMessages(['data' => 'Module data object is required.']);
        }

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            modules: [
                $arguments['module'] => $arguments['data'],
            ],
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:update_module:' . LlmModuleSchema::normalizeModuleKey($arguments['module']),
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callResetModule(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        if (!isset($arguments['module']) || !is_string($arguments['module'])) {
            throw ValidationException::withMessages(['module' => 'Module key is required and must be a string.']);
        }

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            resetModules: [$arguments['module']],
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:reset_module:' . LlmModuleSchema::normalizeModuleKey($arguments['module']),
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callManageReadingBooks(Request $request, Journal $journal, array $arguments): string
    {
        $year = $this->requireInt($arguments, 'year');
        $month = $this->requireInt($arguments, 'month');
        $day = $this->requireInt($arguments, 'day');

        $addBooks = $arguments['add_books'] ?? [];
        if (!is_array($addBooks)) {
            throw ValidationException::withMessages(['add_books' => 'add_books must be an array.']);
        }

        $removeBooks = $arguments['remove_books'] ?? [];
        if (!is_array($removeBooks)) {
            throw ValidationException::withMessages(['remove_books' => 'remove_books must be an array.']);
        }

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
            addBooks: $addBooks,
            removeBooks: $removeBooks,
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl() . '#mcp:manage_reading_books',
            year: $year,
            month: $month,
            day: $day,
            action: LlmAccessAction::WRITE,
        )->execute();

        return new GetJournalEntryMarkdownForLLM(
            journal: $journal,
            year: $year,
            month: $month,
            day: $day,
        )->execute();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function toolsForJournal(Journal $journal): array
    {
        $dateProperties = [
            'year' => [
                'type' => 'integer',
                'description' => '4-digit year (e.g. 2026).',
            ],
            'month' => [
                'type' => 'integer',
                'minimum' => 1,
                'maximum' => 12,
                'description' => 'Month number (1-12).',
            ],
            'day' => [
                'type' => 'integer',
                'minimum' => 1,
                'maximum' => 31,
                'description' => 'Day of month (1-31).',
            ],
        ];

        $tools = [
            [
                'name' => 'get_journal_schema',
                'description' => 'Return journal metadata, access mode, active layout modules, and all module fields and allowed values.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new stdClass(),
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => true,
                    'destructiveHint' => false,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'get_entry',
                'description' => 'Read a single journal entry for a specific date as Markdown.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => $dateProperties,
                    'required' => ['year', 'month', 'day'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => true,
                    'destructiveHint' => false,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'get_entries',
                'description' => 'Read all journal entries for a given year or specific year and month as Markdown.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'year' => $dateProperties['year'],
                        'month' => $dateProperties['month'],
                    ],
                    'required' => ['year'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => true,
                    'destructiveHint' => false,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'search_entries',
                'description' => 'Full-text search in notes and multi-criteria filtering across journal entries (date range, mood, energy, health, day_type, work, physical_activity, sexual_activity, hobbies, weather, people, tags).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Full-text search terms for entry notes.'],
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Start date (YYYY-MM-DD).'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'End date (YYYY-MM-DD).'],
                        'mood' => ['type' => 'string', 'description' => 'Mood filter value.'],
                        'energy' => ['type' => 'string', 'description' => 'Energy filter value.'],
                        'health' => ['type' => 'string', 'description' => 'Health filter value.'],
                        'day_type' => ['type' => 'string', 'description' => 'Day type filter value.'],
                        'work_mode' => ['type' => 'string', 'description' => 'Work mode filter value.'],
                        'work_load' => ['type' => 'string', 'description' => 'Work load filter value.'],
                        'work_procrastinated' => ['type' => 'string', 'enum' => ['yes', 'no'], 'description' => 'Whether user procrastinated at work.'],
                        'physical_activity' => ['type' => 'string', 'description' => 'yes, no, or specific activity type (e.g. weights, running, motorsport).'],
                        'sexual_activity' => ['type' => 'string', 'description' => 'yes, no, or specific sexual activity type.'],
                        'hobbies' => ['type' => 'string', 'description' => 'yes, no, or specific hobby type (e.g. tech_homelab, concerts_live).'],
                        'weather' => ['type' => 'string', 'description' => 'Weather condition filter.'],
                        'people' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Filter by people names (matches entries containing all listed people).'],
                        'tags' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Filter by tags (matches entries containing all listed tags).'],
                        'sort' => ['type' => 'string', 'enum' => ['newest', 'oldest'], 'description' => 'Chronological sort order (default newest).'],
                        'page' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Page number (default 1).'],
                        'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Results per page (default 25, max 100).'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => true,
                    'destructiveHint' => false,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'get_stats',
                'description' => 'Compute multi-horizon analytics, averages, distributions, streaks, multi-year comparisons, and automatic correlations (mood/energy vs workouts, sleep, work, weather, social density, alcohol).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Optional start date (YYYY-MM-DD).'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Optional end date (YYYY-MM-DD).'],
                        'range' => ['type' => 'string', 'enum' => GetJournalAnalytics::RANGES, 'description' => 'Period horizon (day, week, month, year, all, custom).'],
                        'year' => ['type' => 'integer', 'minimum' => 1900, 'maximum' => 2100, 'description' => 'Optional year selector.'],
                        'month' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12, 'description' => 'Optional month selector (1-12).'],
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => 'Optional anchor date for day/week range.'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => true,
                    'destructiveHint' => false,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'get_assertions',
                'description' => 'Retrieve structured facts and provenance-backed assertions for this journal.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'domain' => ['type' => 'string', 'description' => 'Optional domain filter.'],
                        'attribute_key' => ['type' => 'string', 'description' => 'Optional attribute key filter.'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_events',
                'description' => 'Retrieve deduplicated, multi-source life events with temporal metadata, entities, and provenance.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'event_type' => ['type' => 'string'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_entities',
                'description' => 'Retrieve canonical entities (people, organizations, locations, projects, activities) and their aliases.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'entity_type' => ['type' => 'string', 'enum' => ['person', 'organization', 'location', 'project', 'activity']],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_timeline',
                'description' => 'Query the unified chronological life timeline across structured multi-source events and journal modules with filters for category, module, person, tag, source, confidence, and grouping.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'horizon' => ['type' => 'string', 'enum' => GetUnifiedLifeTimeline::HORIZONS],
                        'anchor' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'event_type' => ['type' => 'string'],
                        'module' => ['type' => 'string'],
                        'person' => ['type' => 'string'],
                        'tag' => ['type' => 'string'],
                        'source_type' => ['type' => 'string'],
                        'min_confidence' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1],
                        'inference_level' => ['type' => 'string', 'enum' => ['observed', 'extracted', 'inferred', 'calculated']],
                        'status' => ['type' => 'string', 'enum' => ['planned', 'actual', 'reported', 'inferred', 'cancelled']],
                        'q' => ['type' => 'string'],
                        'group_by' => ['type' => 'string', 'enum' => GetUnifiedLifeTimeline::GROUP_MODES],
                        'sort' => ['type' => 'string', 'enum' => ['newest', 'oldest']],
                        'include_modules' => ['type' => 'boolean'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_goals',
                'description' => 'List personal goals, milestones, progress logs, and completion percentages across life categories.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => Goal::STATUSES],
                        'category' => ['type' => 'string', 'enum' => Goal::CATEGORIES],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'ask_life_intelligence',
                'description' => 'Ask a natural-language historical or behavioral question answered strictly from deterministic database records, analytics, and provenance-backed evidence (always exposes sample size, sources, observed vs hypothesis distinction, and limitations).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'question' => ['type' => 'string', 'maxLength' => 500],
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                    ],
                    'required' => ['question'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'list_reports',
                'description' => 'List configured historical life reports and their immutable generated versions.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new stdClass(),
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_knowledge_graph',
                'description' => 'Query the temporally aware Personal Knowledge Graph (nodes, confirmed vs inferred edges, and optional 2-hop neighborhood traversal).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'node_type' => ['type' => 'string'],
                        'as_of' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'q' => ['type' => 'string'],
                        'focus_node' => ['type' => 'string'],
                        'limit' => ['type' => 'integer'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_life_impacts',
                'description' => 'Identify people, places, and circumstances consistently associated with positive or negative mood/energy impact compared to personal baseline.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'min_samples' => ['type' => 'integer'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_decisions',
                'description' => 'List recorded personal/professional decisions, alternatives, expected vs actual outcomes, and due retrospective reviews.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new stdClass(),
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_media',
                'description' => 'Retrieve cultural & media consumption history (movies, series, books, music, podcasts, videogames, courses, tech) and multi-year interest evolution. by_type always reflects unfiltered totals.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'media_type' => ['type' => 'string', 'enum' => MediaItem::MEDIA_TYPES],
                        'type' => ['type' => 'string', 'enum' => MediaItem::MEDIA_TYPES, 'description' => 'Alias of media_type.'],
                        'topic' => ['type' => 'string', 'description' => 'Optional topic/interest filter.'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_raw_evidence',
                'description' => 'Retrieve immutable verbatim raw evidence records (WhatsApp/SMS excerpts, audio transcripts, photo OCR, email, PDF) stored separately from diary notes for fact-checking and counter-analysis.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'source_type' => ['type' => 'string', 'enum' => RawEvidence::SOURCE_TYPES],
                        'q' => ['type' => 'string'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'list_attachments',
                'description' => 'List uploaded binary attachments (photos, audio recordings, screenshots, PDFs) with SHA-256 checksums, captions, EXIF dates, and download URLs.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'sha256' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64],
                        'mime_type' => ['type' => 'string'],
                        'life_event_id' => ['type' => 'integer'],
                        'q' => ['type' => 'string'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200],
                        'page' => ['type' => 'integer', 'minimum' => 1],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_finance_summary',
                'description' => 'Retrieve Personal Finance summary (net worth, cash flow, recurring subscriptions, budget adherence) when finance external AI consent is enabled.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'search_ai_memory',
                'description' => 'Hybrid FTS5 + sparse cosine + entity/temporal search across persistent personal AI memory with explicit evidence tiers.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string'],
                        'domain' => ['type' => 'string'],
                        'memory_type' => ['type' => 'string'],
                        'entity' => ['type' => 'string'],
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'limit' => ['type' => 'integer'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_life_insights',
                'description' => 'Retrieve traceable persistent Life Insights (patterns, correlations, anomalies, positive/negative impacts, and alternative explanations).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'refresh' => ['type' => 'boolean'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'run_life_simulation',
                'description' => 'Run a What-If scenario simulation grounded in personal historical baselines with explicit assumptions and uncertainty bands.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'scenario_type' => ['type' => 'string', 'enum' => LifeSimulationService::SCENARIO_TYPES],
                        'parameters' => ['type' => 'object'],
                    ],
                    'required' => ['scenario_type'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_pending_raw_evidence',
                'description' => 'Inspect pending unsynthesized smartphone raw evidence dates, or retrieve the noise-filtered chronological evidence dossier (calls, SMS, WhatsApp, GPS, calendar, health, photos) for a logical date (03:31 -> +1d 03:30) ready for daily synthesis.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'only_unsynthesized' => ['type' => 'boolean'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 120],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_people_intelligence',
                'description' => 'Retrieve the People Intelligence directory (with accurate multi-year day/event/interaction counts and profile completeness %) or a specific person full biographical & 6-dimension psychological dossier with paginated multi-year history.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'person' => ['type' => 'string', 'description' => 'Optional person ID, canonical name, or alias to fetch full dossier.'],
                        'q' => ['type' => 'string'],
                        'year' => ['type' => 'integer'],
                        'month' => ['type' => 'integer'],
                        'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'kind' => ['type' => 'string', 'enum' => ['all', 'entry', 'event', 'interaction', 'positive', 'friction']],
                        'sort' => ['type' => 'string'],
                        'page' => ['type' => 'integer', 'minimum' => 1],
                        'per_page' => ['type' => 'integer', 'minimum' => 10, 'maximum' => 100],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_owner_intelligence',
                'description' => 'Retrieve the evidence-based Owner Intelligence overview (Personal DNA snapshot, 12 domain summaries, cross-domain patterns, correlations, anomalies, predictions, latest Self-Analysis report) or a specific domain detail with provenance and supporting evidence.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'domain' => ['type' => 'string', 'description' => 'Optional domain key (identity, psychological, behavioral, emotional, social, cognitive, physical_health, productivity, goals_aspirations, personal_evolution, strengths_vulnerabilities, predictive).'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_data_quality',
                'description' => 'Retrieve explainable Knowledge Validation snapshots (separating Completeness, Validation, and Consistency scores) and validation issues (conflicts, duplicates, impossible/stale values, low-confidence inferences).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'status' => ['type' => 'string', 'enum' => ['open', 'confirmed', 'resolved', 'rejected', 'deferred', 'all']],
                        'type' => ['type' => 'string'],
                        'severity' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'critical', 'all']],
                        'scan' => ['type' => 'boolean', 'description' => 'If true and write mode is enabled, runs an idempotent scan first.'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_life_patterns',
                'description' => 'List discovered cross-domain, lagged sequence, temporal, habit, and financial life patterns with statistical significance, contradictory observations, alternative explanations, and lifecycle status.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'category' => ['type' => 'string', 'enum' => OwnerIntelligencePattern::CATEGORIES],
                        'lifecycle_status' => ['type' => 'string', 'enum' => OwnerIntelligencePattern::LIFECYCLE_STATUSES],
                        'min_confidence' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_personal_evolution',
                'description' => 'Retrieve longitudinal Personal Evolution comparisons (with tracking-methodology warnings) and versioned values/beliefs history (optionally as_of a past date).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'from_a' => ['type' => 'string'],
                        'to_a' => ['type' => 'string'],
                        'from_b' => ['type' => 'string'],
                        'to_b' => ['type' => 'string'],
                        'as_of' => ['type' => 'string'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_predictions',
                'description' => 'Retrieve immutable statistical predictions across 7 life domains along with uncertainty bounds, insufficient-evidence markers, and model evaluation/drift metrics.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new stdClass(),
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_behavioral_intelligence',
                'description' => 'Retrieve explicit TRIGGER → CONTEXT → BEHAVIOR → CONSEQUENCE loops, habit lifecycle tracking, and suggested user-controlled experiments.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new stdClass(),
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_decision_analysis',
                'description' => 'Analyze decision quality (expectation accuracy, avg score, overdue reviews) and evidence-grounded cognitive bias hypotheses (analytical only, never diagnoses).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new stdClass(),
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'list_scenarios',
                'description' => 'List persisted hypothetical life simulation scenarios with baseline metrics, assumptions, constraints, and uncertainty bounds.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new stdClass(),
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'compare_scenarios',
                'description' => 'Compare up to 6 persisted life simulation scenarios side by side by expected outcomes, uncertainty levels, sample size, and trade-offs.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_self_analysis',
                'description' => 'Retrieve immutable 20-section Self-Analysis Reports (with optional version selection and version-to-version diff).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'version' => ['type' => 'integer'],
                        'compare_version' => ['type' => 'integer'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_ml_status',
                'description' => 'Retrieve Unified ML Engine status, CPU-only runtime profile, active models count, and domain readiness/abstention gates.',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'list_ml_models',
                'description' => 'List registered ML models, active versions, evaluation metrics, and baseline-gate status.',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_ml_predictions',
                'description' => 'Retrieve recent traceable ML predictions with uncertainty intervals, feature importances, limitations, and validation status.',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_ml_analytics_overlay',
                'description' => 'Retrieve read-only Analytics ML overlay (normalized feature importances, Isolation Forest multivariate anomalies, K-Means++ clusters).',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_recommendations',
                'description' => 'Retrieve evidence-based 7d, 30d, or 90d habit, lifestyle, and social recommendations grounded in journal data, life patterns, and ML outputs.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'horizon_days' => [
                            'type' => 'integer',
                            'enum' => [7, 30, 90],
                            'description' => 'Recommendation horizon in days (default: 30).',
                        ],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
        ];

        if (!$journal->canLlmWrite()) {
            return $tools;
        }

        $moduleKeys = LlmModuleSchema::moduleKeys();

        array_push(
            $tools,
            [
                'name' => 'update_entry',
                'description' => 'Create or update a journal entry for a specific date, including notes, any module fields, resets, and reading books.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => array_merge($dateProperties, [
                        'notes' => [
                            'type' => 'string',
                            'maxLength' => 100000,
                            'description' => 'Entry notes text or Markdown.',
                        ],
                        'append_notes' => [
                            'type' => 'boolean',
                            'description' => 'If true, append notes to existing notes instead of replacing them.',
                        ],
                        'reset_notes' => [
                            'type' => 'boolean',
                            'description' => 'If true, clear existing notes.',
                        ],
                        'modules' => LlmModuleSchema::jsonSchemaForModulesObject(),
                        'reset_modules' => [
                            'type' => 'array',
                            'description' => 'List of module keys to clear on this entry.',
                            'items' => [
                                'type' => 'string',
                                'enum' => $moduleKeys,
                            ],
                        ],
                        'add_books' => LlmModuleSchema::bookAddSchema(),
                        'remove_books' => LlmModuleSchema::bookRemoveSchema(),
                    ]),
                    'required' => ['year', 'month', 'day'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => false,
                    'idempotentHint' => false,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'update_notes',
                'description' => 'Write or append notes on a journal entry for a specific date.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => array_merge($dateProperties, [
                        'notes' => [
                            'type' => 'string',
                            'maxLength' => 100000,
                            'description' => 'Notes content (plain text or Markdown).',
                        ],
                        'append' => [
                            'type' => 'boolean',
                            'description' => 'If true, append to existing notes instead of replacing.',
                        ],
                    ]),
                    'required' => ['year', 'month', 'day', 'notes'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => false,
                    'idempotentHint' => false,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'reset_notes',
                'description' => 'Clear notes on a journal entry for a specific date.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => $dateProperties,
                    'required' => ['year', 'month', 'day'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => true,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'update_module',
                'description' => 'Update a single module (such as sleep, mood, work, meals, reading, etc.) on a journal entry.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => array_merge($dateProperties, [
                        'module' => [
                            'type' => 'string',
                            'enum' => $moduleKeys,
                            'description' => 'Module key to update.',
                        ],
                        'data' => [
                            'type' => 'object',
                            'description' => 'Key-value fields for the selected module. Call get_journal_schema to see exact allowed values.',
                        ],
                    ]),
                    'required' => ['year', 'month', 'day', 'module', 'data'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => false,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'reset_module',
                'description' => 'Clear all data for a single module on a journal entry.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => array_merge($dateProperties, [
                        'module' => [
                            'type' => 'string',
                            'enum' => $moduleKeys,
                            'description' => 'Module key to reset.',
                        ],
                    ]),
                    'required' => ['year', 'month', 'day', 'module'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => true,
                    'idempotentHint' => true,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'manage_reading_books',
                'description' => 'Add or remove books logged on a journal entry.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => array_merge($dateProperties, [
                        'add_books' => LlmModuleSchema::bookAddSchema(),
                        'remove_books' => LlmModuleSchema::bookRemoveSchema(),
                    ]),
                    'required' => ['year', 'month', 'day'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => false,
                    'idempotentHint' => false,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'bulk_update_entries',
                'description' => 'Batch create or update up to 100 journal entries in a single call.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'entries' => [
                            'type' => 'array',
                            'minItems' => 1,
                            'maxItems' => BulkUpdateJournalEntriesForLLM::MAX_ENTRIES,
                            'description' => 'Array of entry payloads (each with date YYYY-MM-DD or year/month/day, plus notes/modules/reset_modules/add_books/remove_books).',
                            'items' => ['type' => 'object'],
                        ],
                        'atomic' => [
                            'type' => 'boolean',
                            'description' => 'If true, roll back the entire batch if any entry fails validation or authorization.',
                        ],
                    ],
                    'required' => ['entries'],
                    'additionalProperties' => false,
                ],
                'annotations' => [
                    'readOnlyHint' => false,
                    'destructiveHint' => false,
                    'idempotentHint' => false,
                    'openWorldHint' => false,
                ],
            ],
            [
                'name' => 'record_assertion',
                'description' => 'Record a structured fact or observation with provenance, inference_level, confidence, and conflict preservation.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'domain' => ['type' => 'string'],
                        'attribute_key' => ['type' => 'string'],
                        'value' => [],
                        'unit' => ['type' => 'string'],
                        'assertion_kind' => ['type' => 'string', 'enum' => ['fact', 'observation', 'derived']],
                        'missing_state' => ['type' => 'string', 'enum' => ['true', 'false', 'null', 'not_applicable']],
                        'inference_level' => ['type' => 'string', 'enum' => ['observed', 'extracted', 'inferred', 'calculated']],
                        'confidence' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1],
                        'observed_at' => ['type' => 'string'],
                        'source_type' => ['type' => 'string'],
                        'source_identifier' => ['type' => 'string'],
                        'source_timestamp' => ['type' => 'string'],
                        'evidence_excerpt' => ['type' => 'string'],
                    ],
                    'required' => ['domain', 'attribute_key'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'record_event',
                'description' => 'Record a structured life event with temporal precision, entities, provenance, and automatic multi-source deduplication/conflict detection.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'event_type' => ['type' => 'string'],
                        'name' => ['type' => 'string'],
                        'description' => ['type' => 'string'],
                        'event_date' => ['type' => 'string'],
                        'started_at' => ['type' => 'string'],
                        'ended_at' => ['type' => 'string'],
                        'duration_minutes' => ['type' => 'integer', 'minimum' => 0],
                        'temporal_precision' => ['type' => 'string'],
                        'date_uncertainty' => ['type' => 'string'],
                        'status' => ['type' => 'string', 'enum' => ['planned', 'actual', 'reported', 'inferred', 'cancelled']],
                        'inference_level' => ['type' => 'string', 'enum' => ['observed', 'extracted', 'inferred', 'calculated']],
                        'confidence' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1],
                        'source_type' => ['type' => 'string'],
                        'source_identifier' => ['type' => 'string'],
                        'source_timestamp' => ['type' => 'string'],
                        'evidence_excerpt' => ['type' => 'string'],
                        'people' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'locations' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'organizations' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'projects' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'activities' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                    'required' => ['event_type', 'name'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'log_health_metric',
                'description' => 'Record a quantitative health measurement (resting HR, HRV, SpO2, BP, body weight, body fat, temperature, respiratory rate) with unit, device, methodology, and provenance.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'metric_type' => ['type' => 'string'],
                        'value' => ['type' => 'number'],
                        'unit' => ['type' => 'string'],
                        'date' => ['type' => 'string'],
                        'measured_at' => ['type' => 'string'],
                        'device' => ['type' => 'string'],
                        'methodology' => ['type' => 'string'],
                        'measurement_kind' => ['type' => 'string', 'enum' => ['measured', 'estimated']],
                        'confidence' => ['type' => 'number'],
                        'inference_level' => ['type' => 'string'],
                        'source_type' => ['type' => 'string'],
                        'source_identifier' => ['type' => 'string'],
                        'notes' => ['type' => 'string'],
                    ],
                    'required' => ['metric_type', 'value', 'unit'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'log_nutrition_item',
                'description' => 'Record a meal, food item, or supplement with calories, macros, water, and measured vs estimated distinction.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'food_name' => ['type' => 'string'],
                        'meal_type' => ['type' => 'string'],
                        'date' => ['type' => 'string'],
                        'calories' => ['type' => 'number'],
                        'protein_g' => ['type' => 'number'],
                        'carbs_g' => ['type' => 'number'],
                        'fats_g' => ['type' => 'number'],
                        'fiber_g' => ['type' => 'number'],
                        'water_ml' => ['type' => 'integer'],
                        'measurement_kind' => ['type' => 'string', 'enum' => ['measured', 'estimated']],
                        'estimation_source' => ['type' => 'string'],
                        'confidence' => ['type' => 'number'],
                        'source_type' => ['type' => 'string'],
                        'source_identifier' => ['type' => 'string'],
                    ],
                    'required' => ['food_name'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'log_social_interaction',
                'description' => 'Record an explicit in-person or digital social interaction linked to canonical people entities.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'person_name' => ['type' => 'string'],
                        'interaction_type' => ['type' => 'string'],
                        'channel' => ['type' => 'string'],
                        'date' => ['type' => 'string'],
                        'duration_minutes' => ['type' => 'integer'],
                        'initiator' => ['type' => 'string'],
                        'context' => ['type' => 'string'],
                        'shared_activity' => ['type' => 'string'],
                        'source_type' => ['type' => 'string'],
                        'source_identifier' => ['type' => 'string'],
                    ],
                    'required' => ['person_name'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'log_financial_transaction',
                'description' => 'Record an income, expense, saving, or transfer transaction. Confirmed status requires direct observation or bank/document/receipt source.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'transaction_type' => ['type' => 'string', 'enum' => ['income', 'expense', 'saving', 'transfer']],
                        'amount' => ['type' => 'number'],
                        'currency' => ['type' => 'string'],
                        'category' => ['type' => 'string'],
                        'merchant' => ['type' => 'string'],
                        'payment_method' => ['type' => 'string'],
                        'is_recurring' => ['type' => 'boolean'],
                        'is_subscription' => ['type' => 'boolean'],
                        'transaction_status' => ['type' => 'string', 'enum' => ['confirmed', 'pending', 'unverified']],
                        'date' => ['type' => 'string'],
                        'description' => ['type' => 'string'],
                        'inference_level' => ['type' => 'string'],
                        'source_type' => ['type' => 'string'],
                        'source_identifier' => ['type' => 'string'],
                    ],
                    'required' => ['transaction_type', 'amount'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'log_digital_activity',
                'description' => 'Record legitimate observed/extracted screen time, desktop usage, social media, gaming, music, and video durations.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string'],
                        'screen_time_minutes' => ['type' => 'integer'],
                        'desktop_minutes' => ['type' => 'integer'],
                        'social_media_minutes' => ['type' => 'integer'],
                        'gaming_minutes' => ['type' => 'integer'],
                        'music_minutes' => ['type' => 'integer'],
                        'video_minutes' => ['type' => 'integer'],
                        'measurement_kind' => ['type' => 'string', 'enum' => ['measured', 'estimated']],
                        'inference_level' => ['type' => 'string'],
                        'source_type' => ['type' => 'string'],
                        'source_identifier' => ['type' => 'string'],
                    ],
                    'required' => ['date'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'manage_goal',
                'description' => 'Create a personal goal with milestones or record goal progress.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'action' => ['type' => 'string', 'enum' => ['create', 'record_progress']],
                        'goal_id' => ['type' => 'integer'],
                        'title' => ['type' => 'string'],
                        'category' => ['type' => 'string'],
                        'description' => ['type' => 'string'],
                        'start_date' => ['type' => 'string'],
                        'target_date' => ['type' => 'string'],
                        'target_value' => ['type' => 'number'],
                        'current_value' => ['type' => 'number'],
                        'unit' => ['type' => 'string'],
                        'linked_module' => ['type' => 'string'],
                        'value' => ['type' => 'number'],
                        'recorded_date' => ['type' => 'string'],
                        'note' => ['type' => 'string'],
                        'is_cumulative' => ['type' => 'boolean'],
                        'milestones' => ['type' => 'array'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'generate_report',
                'description' => 'Configure and generate an immutable Historical Life Report (supports all 12 report types, A4 PDF and/or JSON) over any custom date range.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string'],
                        'report_type' => ['type' => 'string', 'enum' => HistoricalReport::REPORT_TYPES],
                        'period_type' => ['type' => 'string', 'enum' => HistoricalReport::PERIOD_TYPES],
                        'start_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'end_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'timezone' => ['type' => 'string'],
                        'output_format' => ['type' => 'string', 'enum' => HistoricalReport::OUTPUT_FORMATS],
                        'detail_level' => ['type' => 'string', 'enum' => HistoricalReport::DETAIL_LEVELS],
                        'include_evidence' => ['type' => 'boolean'],
                        'include_statistics' => ['type' => 'boolean'],
                        'include_charts' => ['type' => 'boolean'],
                        'include_photos' => ['type' => 'boolean'],
                        'include_sources' => ['type' => 'boolean'],
                        'enabled_sections' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'async' => ['type' => 'boolean'],
                    ],
                    'required' => ['start_date', 'end_date'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'delete_report',
                'description' => 'Delete an obsolete historical report configuration, all its version rows, and stored PDF/JSON files.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'report_id' => ['type' => 'integer'],
                    ],
                    'required' => ['report_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'record_decision',
                'description' => 'Record a structured personal or professional decision and automatically schedule 30/90/180-day retrospective reviews.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'title' => ['type' => 'string'],
                        'decided_at' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'domain' => ['type' => 'string', 'enum' => Decision::DOMAINS],
                        'context' => ['type' => 'string'],
                        'problem' => ['type' => 'string'],
                        'alternatives' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'selected_option' => ['type' => 'string'],
                        'reasoning' => ['type' => 'string'],
                        'expected_outcomes' => ['type' => 'string'],
                        'risks' => ['type' => 'string'],
                        'related_people' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'related_project' => ['type' => 'string'],
                    ],
                    'required' => ['title'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'record_media',
                'description' => 'Record a cultural/media entry (movie, series, book, audiobook, music, album, podcast, videogame, documentary, course, article, tech).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'media_type' => ['type' => 'string', 'enum' => MediaItem::MEDIA_TYPES],
                        'title' => ['type' => 'string'],
                        'creator' => ['type' => 'string'],
                        'consumed_at' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'completion_status' => ['type' => 'string', 'enum' => MediaItem::COMPLETION_STATUSES],
                        'rating' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                        'notes' => ['type' => 'string'],
                        'topics' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'interests' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'related_people' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                    'required' => ['media_type', 'title'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'record_raw_evidence',
                'description' => 'Store one immutable verbatim raw source evidence record (WhatsApp/SMS excerpt, audio transcript, OCR text, email, PDF) deduplicated idempotently by SHA-256.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'source_type' => ['type' => 'string', 'enum' => RawEvidence::SOURCE_TYPES],
                        'source_identifier' => ['type' => 'string'],
                        'raw_excerpt_or_transcript' => ['type' => 'string'],
                        'sha256' => ['type' => 'string', 'minLength' => 64, 'maxLength' => 64],
                        'metadata_json' => ['type' => 'object'],
                    ],
                    'required' => ['date', 'source_type', 'source_identifier', 'raw_excerpt_or_transcript'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'upload_attachment',
                'description' => 'Upload a binary attachment (photo, audio, screenshot, PDF) as base64, linked to a journal day and/or LifeEvent. Idempotent by SHA-256 (max 25 MiB).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'filename' => ['type' => 'string', 'maxLength' => 255],
                        'content_base64' => ['type' => 'string'],
                        'mime_type' => ['type' => 'string'],
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'life_event_id' => ['type' => 'integer'],
                        'caption' => ['type' => 'string', 'maxLength' => 1000],
                        'taken_at' => ['type' => 'string'],
                        'source_reference' => ['type' => 'string', 'maxLength' => 255],
                        'metadata' => ['type' => 'object'],
                    ],
                    'required' => ['filename', 'content_base64'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'resolve_validation_issue',
                'description' => 'Confirm, resolve, reject, or defer a Knowledge Validation issue without destroying original assertions or evidence.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'issue_id' => ['type' => 'integer'],
                        'action' => ['type' => 'string', 'enum' => KnowledgeValidationIssue::RESOLUTION_ACTIONS],
                        'note' => ['type' => 'string', 'maxLength' => 2000],
                        'winning_assertion_id' => ['type' => 'integer'],
                    ],
                    'required' => ['issue_id', 'action'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'discover_life_patterns',
                'description' => 'Run the autonomous Life Patterns Discovery Engine over historical journal data, enforcing minimum sample/support thresholds and preserving user-validated/rejected statuses.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new stdClass(),
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'update_pattern_status',
                'description' => 'Transition a discovered life pattern through its lifecycle (discovered, under_review, validated, rejected, active, dormant) while preserving version history.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'pattern_id' => ['type' => 'integer'],
                        'status' => ['type' => 'string', 'enum' => OwnerIntelligencePattern::LIFECYCLE_STATUSES],
                        'note' => ['type' => 'string', 'maxLength' => 2000],
                    ],
                    'required' => ['pattern_id', 'status'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'record_personal_belief',
                'description' => 'Record a versioned, explicitly declared personal value, principle, belief, priority, or boundary (never inferred for sensitive categories).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'category' => ['type' => 'string', 'enum' => PersonalEvolutionService::KNOWLEDGE_CATEGORIES],
                        'title' => ['type' => 'string', 'maxLength' => 200],
                        'statement' => ['type' => 'string', 'maxLength' => 2000],
                        'valid_from' => ['type' => 'string'],
                        'attribute_key' => ['type' => 'string'],
                    ],
                    'required' => ['category', 'title', 'statement'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'generate_predictions',
                'description' => 'Generate new immutable statistical forecasts across 7 domains (withholds predictions whenever historical sample size is insufficient).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'horizon_type' => ['type' => 'string', 'enum' => ['short', 'medium', 'long']],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'evaluate_predictions',
                'description' => 'Evaluate matured pending predictions against actual subsequent observations and recompute MAE, Brier, FP/FN, and drift indicators.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => new stdClass(),
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'update_behavioral_experiment',
                'description' => 'Adopt, complete, abandon, or dismiss a suggested behavioral intervention experiment (always user-controlled).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'experiment_id' => ['type' => 'integer'],
                        'status' => ['type' => 'string', 'enum' => IntelligenceBehavioralExperiment::STATUSES],
                        'actual_outcome' => ['type' => 'string', 'maxLength' => 2000],
                        'outcome_rating' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                    ],
                    'required' => ['experiment_id', 'status'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'submit_day_synthesis',
                'description' => 'Submit a rationalized daily synthesis (1st-person narrative notes, deduced modules, fused life events, decisions, media, assertions) from raw smartphone evidence. Routes either to the user Review Inbox or auto-applies non-destructively based on journal mobile_synthesis_mode.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'notes' => ['type' => 'string'],
                        'modules' => ['type' => 'object'],
                        'events' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'decisions' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'media' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'assertions' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'evidence_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                        'confidence' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1],
                        'auto_apply' => ['type' => 'boolean'],
                        'agent_label' => ['type' => 'string'],
                    ],
                    'required' => ['date'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'synthesize_day_with_ai',
                'description' => 'Trigger JournalOS internal DailyLifeSynthesizer AI engine to rationalize raw smartphone signals for a given date.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'auto_apply' => ['type' => 'boolean'],
                    ],
                    'required' => ['date'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'upsert_person_dossier',
                'description' => 'Create or merge a structured biographical (spouse/partner, children, parents, siblings, pets, occupation, residence, aliases) and 6-dimension psychological dossier (writing_and_communication_style, behavioral_patterns, words_vs_actions, external_influences, values_needs_fears, interaction_playbook) for one person or a batch of people.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'person_id' => ['type' => 'integer'],
                        'aliases' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'merge' => ['type' => 'boolean'],
                        'biographical' => ['type' => 'object'],
                        'psychological' => ['type' => 'object'],
                        'people' => ['type' => 'array', 'items' => ['type' => 'object']],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'create_life_scenario',
                'description' => 'Run and persist a hypothetical life simulation scenario (supports workout, sleep, workload, expenses, project time, social shift, goal reallocation, composite lifestyle) with explicit assumptions and uncertainty bounds.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'scenario_type' => ['type' => 'string', 'enum' => LifeSimulationService::SCENARIO_TYPES],
                        'simulation_method' => ['type' => 'string', 'enum' => IntelligenceScenario::METHODS],
                        'title' => ['type' => 'string'],
                        'parameters' => ['type' => 'object'],
                    ],
                    'required' => ['scenario_type'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'generate_self_analysis',
                'description' => 'Generate a new immutable 20-section Self-Analysis Report consuming verified quality, patterns, evolution, predictions, behavioral loops, decisions, and saved scenarios.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'period_type' => ['type' => 'string', 'enum' => TheMirrorService::PERIOD_TYPES],
                        'period_from' => ['type' => 'string'],
                        'period_to' => ['type' => 'string'],
                        'use_ai' => ['type' => 'boolean'],
                    ],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'train_ml_model',
                'description' => 'Train a registered local ML model with strict temporal validation and baseline gating.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'model_key' => ['type' => 'string'],
                        'auto_promote' => ['type' => 'boolean'],
                    ],
                    'required' => ['model_key'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'run_ml_inference',
                'description' => 'Run inference against an active signed ML model artifact with explanations and limitations.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'model_key' => ['type' => 'string'],
                        'input' => ['type' => 'object'],
                        'target_date' => ['type' => 'string'],
                        'persist' => ['type' => 'boolean'],
                    ],
                    'required' => ['model_key'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'submit_ml_feedback',
                'description' => 'Record human validation feedback (confirm, reject, correct, irrelevant, data_issue) on an ML prediction or model.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'feedback_type' => ['type' => 'string', 'enum' => MlFeedback::FEEDBACK_TYPES],
                        'prediction_id' => ['type' => 'integer'],
                        'model_id' => ['type' => 'integer'],
                        'corrected_label' => ['type' => 'string'],
                        'corrected_value' => ['type' => 'number'],
                        'note' => ['type' => 'string'],
                    ],
                    'required' => ['feedback_type'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'rollback_ml_model',
                'description' => 'Roll back an ML model to a previous persisted artifact version.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'model_key' => ['type' => 'string'],
                        'version' => ['type' => 'integer'],
                    ],
                    'required' => ['model_key', 'version'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
        );

        return $tools;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetPendingRawEvidence(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_pending_raw_evidence', null, null, null, LlmAccessAction::READ)->execute();
        $synthesizer = new DailyLifeSynthesizer();
        $date = is_string($arguments['date'] ?? null) && mb_trim($arguments['date']) !== ''
            ? mb_trim($arguments['date'])
            : null;

        if ($date !== null) {
            return (string) json_encode([
                'mobile_synthesis_mode' => $journal->mobile_synthesis_mode ?? 'review_required',
                'dossier' => $synthesizer->collectRawDossierForDate(
                    journal: $journal,
                    dateStr: $date,
                    onlyUnsynthesized: (bool) ($arguments['only_unsynthesized'] ?? false),
                ),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return (string) json_encode([
            'mobile_synthesis_mode' => $journal->mobile_synthesis_mode ?? 'review_required',
            'pending_dates' => $synthesizer->pendingDates(
                journal: $journal,
                limitDays: min(120, max(1, (int) ($arguments['limit'] ?? 30))),
            ),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callSubmitDaySynthesis(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['date'] ?? null) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $arguments['date']) !== 1) {
            throw ValidationException::withMessages(['date' => 'date (YYYY-MM-DD) is required.']);
        }

        $synthesizer = new DailyLifeSynthesizer();
        $forceAuto = array_key_exists('auto_apply', $arguments) && $arguments['auto_apply'] !== null
            ? (bool) $arguments['auto_apply']
            : null;

        $synthesis = $synthesizer->submitExternalSynthesis(
            journal: $journal,
            dateStr: $arguments['date'],
            proposal: $arguments,
            forceAutoApply: $forceAuto,
            agentLabel: is_string($arguments['agent_label'] ?? null) ? $arguments['agent_label'] : 'mcp_agent',
        );

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:submit_day_synthesis', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['synthesis' => $synthesis->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callSynthesizeDayWithAi(Request $request, Journal $journal, array $arguments): string
    {
        if (!is_string($arguments['date'] ?? null) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $arguments['date']) !== 1) {
            throw ValidationException::withMessages(['date' => 'date (YYYY-MM-DD) is required.']);
        }

        $synthesizer = new DailyLifeSynthesizer();
        $forceAuto = array_key_exists('auto_apply', $arguments) && $arguments['auto_apply'] !== null
            ? (bool) $arguments['auto_apply']
            : null;

        $synthesis = $synthesizer->synthesizeDate(
            journal: $journal,
            dateStr: $arguments['date'],
            forceAutoApply: $forceAuto,
        );

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:synthesize_day_with_ai', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['synthesis' => $synthesis->toArray()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetPeopleIntelligence(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_people_intelligence', null, null, null, LlmAccessAction::READ)->execute();
        $service = new PeopleIntelligenceService();

        $personRef = $arguments['person'] ?? null;
        if (is_string($personRef) && mb_trim($personRef) !== '') {
            $personModel = $service->resolvePerson($journal, mb_trim($personRef));
            if ($personModel === null) {
                throw new ModelNotFoundException('Person not found.');
            }
            $filters = [
                'year' => isset($arguments['year']) && is_numeric($arguments['year']) ? (int) $arguments['year'] : null,
                'month' => isset($arguments['month']) && is_numeric($arguments['month']) ? (int) $arguments['month'] : null,
                'from' => is_string($arguments['from'] ?? null) ? $arguments['from'] : null,
                'to' => is_string($arguments['to'] ?? null) ? $arguments['to'] : null,
                'q' => is_string($arguments['q'] ?? null) ? $arguments['q'] : null,
                'kind' => is_string($arguments['kind'] ?? null) ? $arguments['kind'] : 'all',
                'sort' => is_string($arguments['sort'] ?? null) ? $arguments['sort'] : 'newest',
                'page' => max(1, (int) ($arguments['page'] ?? 1)),
                'per_page' => max(10, min(100, (int) ($arguments['per_page'] ?? 30))),
            ];

            return (string) json_encode($service->getPersonDossier($journal, $personModel, $filters), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        return (string) json_encode($service->getDirectory(
            $journal,
            is_string($arguments['q'] ?? null) ? $arguments['q'] : null,
            is_string($arguments['sort'] ?? null) ? $arguments['sort'] : 'interactions',
        ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callUpsertPersonDossier(Request $request, Journal $journal, array $arguments): string
    {
        $service = new PeopleIntelligenceService();
        $merge = array_key_exists('merge', $arguments) ? (bool) $arguments['merge'] : true;

        if (is_array($arguments['people'] ?? null)) {
            $saved = [];
            foreach ($arguments['people'] as $item) {
                if (is_array($item)) {
                    $saved[] = $service->upsertPersonDossierFromPayload($journal, $item, $merge);
                }
            }
            new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:upsert_person_dossier', null, null, null, LlmAccessAction::WRITE)->execute();

            return (string) json_encode(['updated' => count($saved), 'results' => $saved], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }

        $res = $service->upsertPersonDossierFromPayload($journal, $arguments, $merge);
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:upsert_person_dossier', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['result' => $res], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetOwnerIntelligence(Request $request, Journal $journal, array $arguments): string
    {
        $engine = app(OwnerIntelligenceEngine::class);
        $domain = is_string($arguments['domain'] ?? null) && mb_trim($arguments['domain']) !== ''
            ? mb_trim($arguments['domain'])
            : null;

        if ($domain !== null && !OwnerDomainRegistry::isValid($domain)) {
            throw ValidationException::withMessages([
                'domain' => sprintf('Unknown domain "%s". Allowed: %s', $domain, implode(', ', OwnerDomainRegistry::keys())),
            ]);
        }

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_owner_intelligence', null, null, null, LlmAccessAction::READ)->execute();

        $payload = $domain !== null
            ? ['domain' => $engine->getDomainDetail($journal, $domain)]
            : ['owner_intelligence' => $engine->getOverview($journal)];

        return (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetRawEvidence(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_raw_evidence', null, null, null, LlmAccessAction::READ)->execute();

        $query = RawEvidence::query()->where('journal_id', $journal->id);
        if (is_string($arguments['date'] ?? null) && $arguments['date'] !== '') {
            $query->whereDate('entry_date', $arguments['date']);
        }
        if (is_string($arguments['from'] ?? null) && $arguments['from'] !== '') {
            $query->whereDate('entry_date', '>=', $arguments['from']);
        }
        if (is_string($arguments['to'] ?? null) && $arguments['to'] !== '') {
            $query->whereDate('entry_date', '<=', $arguments['to']);
        }
        if (is_string($arguments['source_type'] ?? null) && $arguments['source_type'] !== '') {
            $query->where('source_type', $arguments['source_type']);
        }
        if (is_string($arguments['q'] ?? null) && mb_trim($arguments['q']) !== '') {
            $term = '%' . mb_trim($arguments['q']) . '%';
            $query->where(static function ($q) use ($term): void {
                $q->where('raw_excerpt_or_transcript', 'like', $term)
                    ->orWhere('source_identifier', 'like', $term);
            });
        }

        $limit = max(1, min(200, (int) ($arguments['limit'] ?? 50)));
        $rows = $query->orderByDesc('entry_date')->orderByDesc('id')->limit($limit)->get();

        return (string) json_encode([
            'count' => $rows->count(),
            'data' => $rows->map(static fn(RawEvidence $e): array => [
                'id' => $e->id,
                'date' => $e->entry_date->toDateString(),
                'source_type' => $e->source_type,
                'source_identifier' => $e->source_identifier,
                'sha256' => $e->sha256,
                'raw_excerpt_or_transcript' => $e->raw_excerpt_or_transcript,
                'metadata_json' => $e->metadata_json,
                'created_at' => $e->created_at?->toIso8601String(),
            ])->all(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callRecordRawEvidence(Request $request, Journal $journal, array $arguments): string
    {
        $dateStr = is_string($arguments['date'] ?? null) ? mb_trim($arguments['date']) : '';
        $sourceType = is_string($arguments['source_type'] ?? null) ? mb_trim($arguments['source_type']) : '';
        $sourceIdentifier = is_string($arguments['source_identifier'] ?? null) ? mb_trim($arguments['source_identifier']) : '';
        $rawText = is_string($arguments['raw_excerpt_or_transcript'] ?? null) ? $arguments['raw_excerpt_or_transcript'] : '';

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr) || !in_array($sourceType, RawEvidence::SOURCE_TYPES, true) || $sourceIdentifier === '' || $rawText === '') {
            throw ValidationException::withMessages([
                'raw_evidence' => 'date (YYYY-MM-DD), valid source_type, source_identifier, and raw_excerpt_or_transcript are required.',
            ]);
        }

        [$y, $m, $d] = array_map('intval', explode('-', $dateStr));
        $entry = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->where('year', $y)
            ->where('month', $m)
            ->where('day', $d)
            ->first();

        $sha = is_string($arguments['sha256'] ?? null) && mb_strlen($arguments['sha256']) === 64
            ? mb_strtolower($arguments['sha256'])
            : RawEvidence::computeSha256($sourceType, $sourceIdentifier, $dateStr, $rawText);

        $record = RawEvidence::query()->firstOrCreate(
            ['journal_id' => $journal->id, 'sha256' => $sha],
            [
                'journal_entry_id' => $entry?->id,
                'entry_date' => $dateStr,
                'source_type' => $sourceType,
                'source_identifier' => $sourceIdentifier,
                'raw_excerpt_or_transcript' => $rawText,
                'metadata_json' => is_array($arguments['metadata_json'] ?? null) ? $arguments['metadata_json'] : null,
            ],
        );

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:record_raw_evidence', $y, $m, $d, LlmAccessAction::WRITE)->execute();

        return (string) json_encode([
            'was_created' => $record->wasRecentlyCreated,
            'evidence' => [
                'id' => $record->id,
                'date' => $record->entry_date->toDateString(),
                'source_type' => $record->source_type,
                'source_identifier' => $record->source_identifier,
                'sha256' => $record->sha256,
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callListAttachments(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:list_attachments', null, null, null, LlmAccessAction::READ)->execute();

        $query = \App\Models\JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->with('entry:id,year,month,day')
            ->orderByDesc('taken_at')
            ->orderByDesc('id');

        if (is_string($arguments['sha256'] ?? null) && $arguments['sha256'] !== '') {
            $query->where('sha256', mb_strtolower(mb_trim($arguments['sha256'])));
        }
        if (is_string($arguments['mime_type'] ?? null) && $arguments['mime_type'] !== '') {
            $mimePrefix = mb_strtolower(mb_trim($arguments['mime_type']));
            $query->whereRaw('LOWER(mime_type) LIKE ?', [$mimePrefix . '%']);
        }
        if (isset($arguments['life_event_id'])) {
            $query->where('life_event_id', (int) $arguments['life_event_id']);
        }
        if (is_string($arguments['q'] ?? null) && mb_trim($arguments['q']) !== '') {
            $term = '%' . mb_trim($arguments['q']) . '%';
            $query->where(static function ($sub) use ($term): void {
                $sub->where('original_filename', 'like', $term)
                    ->orWhere('caption', 'like', $term)
                    ->orWhere('source_reference', 'like', $term);
            });
        }
        if (is_string($arguments['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $arguments['date']) === 1) {
            $d = $arguments['date'];
            [$yy, $mm, $dd] = array_map('intval', explode('-', $d));
            $query->where(static function ($sub) use ($d, $yy, $mm, $dd): void {
                $sub->whereDate('taken_at', $d)
                    ->orWhereHas('entry', static function ($eq) use ($yy, $mm, $dd): void {
                        $eq->where('year', $yy)->where('month', $mm)->where('day', $dd);
                    });
            });
        } else {
            if (is_string($arguments['from'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $arguments['from']) === 1) {
                $fromStr = $arguments['from'];
                $fromInt = (int) str_replace('-', '', $fromStr);
                $query->where(static function ($sub) use ($fromStr, $fromInt): void {
                    $sub->whereDate('taken_at', '>=', $fromStr)
                        ->orWhereHas('entry', static function ($eq) use ($fromInt): void {
                            $eq->whereRaw('(year * 10000 + month * 100 + day) >= ?', [$fromInt]);
                        });
                });
            }
            if (is_string($arguments['to'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $arguments['to']) === 1) {
                $toStr = $arguments['to'];
                $toInt = (int) str_replace('-', '', $toStr);
                $query->where(static function ($sub) use ($toStr, $toInt): void {
                    $sub->whereDate('taken_at', '<=', $toStr)
                        ->orWhereHas('entry', static function ($eq) use ($toInt): void {
                            $eq->whereRaw('(year * 10000 + month * 100 + day) <= ?', [$toInt]);
                        });
                });
            }
        }

        $limit = max(1, min(200, (int) ($arguments['limit'] ?? 50)));
        $page = max(1, (int) ($arguments['page'] ?? 1));
        $total = (clone $query)->count();
        $rows = $query->forPage($page, $limit)->get();
        $accessKey = (string) ($journal->llm_access_key ?? '');

        return (string) json_encode([
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'has_more' => ($page * $limit) < $total,
            'data' => $rows->map(static fn(\App\Models\JournalAttachment $att): array => JournalAttachmentLlmController::serialize($att, $accessKey))->values()->all(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callUploadAttachment(Request $request, Journal $journal, array $arguments): string
    {
        $filename = is_string($arguments['filename'] ?? null) ? mb_trim($arguments['filename']) : '';
        $b64 = is_string($arguments['content_base64'] ?? null) ? $arguments['content_base64'] : '';
        if ($filename === '' || $b64 === '') {
            throw ValidationException::withMessages([
                'attachment' => 'filename and content_base64 are required.',
            ]);
        }

        $rawBytes = base64_decode($b64, true);
        if ($rawBytes === false || $rawBytes === '') {
            throw ValidationException::withMessages([
                'content_base64' => 'Invalid or empty base64 payload.',
            ]);
        }
        if (mb_strlen($rawBytes, '8bit') > JournalAttachmentLlmController::MAX_BYTES) {
            throw ValidationException::withMessages([
                'content_base64' => 'Attachment exceeds 25 MiB limit.',
            ]);
        }

        $dateStr = is_string($arguments['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $arguments['date']) === 1
            ? $arguments['date']
            : null;

        $takenAt = null;
        if (is_string($arguments['taken_at'] ?? null) && $arguments['taken_at'] !== '') {
            try {
                $takenAt = \Carbon\Carbon::parse($arguments['taken_at']);
            } catch (Throwable) {
                throw ValidationException::withMessages(['taken_at' => 'Invalid taken_at timestamp.']);
            }
        }

        $targetDateStr = $dateStr ?? $takenAt?->toDateString();
        if (!$journal->can_edit_past && $targetDateStr !== null && Date::parse($targetDateStr)->lt(Date::today()->subDays(7))) {
            throw new AuthorizationException('This journal does not allow editing entries older than 7 days.');
        }

        $mimeType = is_string($arguments['mime_type'] ?? null) && mb_trim($arguments['mime_type']) !== ''
            ? mb_trim($arguments['mime_type'])
            : JournalAttachmentLlmController::detectMimeType($rawBytes);

        $result = JournalAttachmentLlmController::storeIdempotent(
            journal: $journal,
            rawBytes: $rawBytes,
            filename: $filename,
            mimeType: $mimeType,
            date: $dateStr,
            lifeEventId: isset($arguments['life_event_id']) ? (int) $arguments['life_event_id'] : null,
            caption: is_string($arguments['caption'] ?? null) ? $arguments['caption'] : null,
            takenAt: $takenAt,
            sourceReference: is_string($arguments['source_reference'] ?? null) ? $arguments['source_reference'] : null,
            metadata: is_array($arguments['metadata'] ?? null) ? $arguments['metadata'] : null,
        );

        $att = $result['attachment']->loadMissing('entry:id,year,month,day');
        $y = $att->entry?->year;
        $m = $att->entry?->month;
        $d = $att->entry?->day;
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:upload_attachment', $y, $m, $d, LlmAccessAction::WRITE)->execute();

        return (string) json_encode([
            'created' => $result['created'],
            'deduplicated' => !$result['created'],
            'data' => JournalAttachmentLlmController::serialize($att, (string) ($journal->llm_access_key ?? '')),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function requireInt(array $arguments, string $key): int
    {
        $value = $arguments[$key] ?? null;

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '' && ctype_digit($value)) {
            return (int) $value;
        }

        throw ValidationException::withMessages([
            $key => sprintf('The %s field must be an integer.', $key),
        ]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function optionalInt(array $arguments, string $key): ?int
    {
        if (!array_key_exists($key, $arguments) || $arguments[$key] === null) {
            return null;
        }

        return $this->requireInt($arguments, $key);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function resolveProtocolVersion(Request $request, array $params): string
    {
        $requested = $params['protocolVersion'] ?? $request->header('MCP-Protocol-Version');

        if (is_string($requested) && in_array($requested, self::SUPPORTED_PROTOCOL_VERSIONS, true)) {
            return $requested;
        }

        return self::DEFAULT_PROTOCOL_VERSION;
    }

    private function formatValidationErrors(ValidationException $exception): string
    {
        $lines = ['Validation failed:'];

        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $lines[] = sprintf('- %s: %s', $field, $message);
            }
        }

        return implode("\n", $lines);
    }

    private function jsonRpcResult(mixed $id, mixed $result, string $protocolVersion): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result,
        ], 200, [
            'MCP-Protocol-Version' => $protocolVersion,
        ]);
    }

    private function toolError(mixed $id, string $message, string $protocolVersion): JsonResponse
    {
        return $this->jsonRpcResult($id, [
            'content' => [
                [
                    'type' => 'text',
                    'text' => $message,
                ],
            ],
            'isError' => true,
        ], $protocolVersion);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetDataQuality(Request $request, Journal $journal, array $arguments): string
    {
        $service = app(KnowledgeValidationService::class);
        $shouldScan = ($arguments['scan'] ?? false) === true;

        if ($shouldScan && $journal->canLlmWrite()) {
            $service->scan($journal, $journal->user);
        }

        $status = is_string($arguments['status'] ?? null) ? $arguments['status'] : 'open';
        $type = is_string($arguments['type'] ?? null) ? $arguments['type'] : 'all';
        $severity = is_string($arguments['severity'] ?? null) ? $arguments['severity'] : 'all';

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_data_quality', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode(
            $service->dashboardData($journal, $status, $type, $severity),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callResolveValidationIssue(Request $request, Journal $journal, array $arguments): string
    {
        $issueId = (int) ($arguments['issue_id'] ?? 0);
        $action = is_string($arguments['action'] ?? null) ? mb_trim($arguments['action']) : '';

        if (!in_array($action, KnowledgeValidationIssue::RESOLUTION_ACTIONS, true)) {
            throw ValidationException::withMessages([
                'action' => 'Invalid action. Allowed: ' . implode(', ', KnowledgeValidationIssue::RESOLUTION_ACTIONS),
            ]);
        }

        $issue = KnowledgeValidationIssue::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($issueId);

        $resolved = app(KnowledgeValidationService::class)->resolveIssue(
            issue: $issue,
            user: $journal->user,
            action: $action,
            note: is_string($arguments['note'] ?? null) ? $arguments['note'] : null,
            winningAssertionId: isset($arguments['winning_assertion_id']) ? (int) $arguments['winning_assertion_id'] : null,
        );

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:resolve_validation_issue', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['issue' => $resolved], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetLifePatterns(Request $request, Journal $journal, array $arguments): string
    {
        $query = OwnerIntelligencePattern::query()->where('journal_id', $journal->id);
        if (is_string($arguments['category'] ?? null) && $arguments['category'] !== '') {
            $query->where('pattern_category', $arguments['category']);
        }
        if (is_string($arguments['lifecycle_status'] ?? null) && $arguments['lifecycle_status'] !== '') {
            $query->where('lifecycle_status', $arguments['lifecycle_status']);
        }
        if (is_numeric($arguments['min_confidence'] ?? null)) {
            $query->where('confidence', '>=', (float) $arguments['min_confidence']);
        }

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_life_patterns', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode(
            ['data' => $query->orderByDesc('novelty_score')->orderByDesc('occurrences_count')->get()],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    private function callDiscoverLifePatterns(Request $request, Journal $journal): string
    {
        $res = app(LifePatternDiscoveryService::class)->discover($journal, $journal->user);
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:discover_life_patterns', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callUpdatePatternStatus(Request $request, Journal $journal, array $arguments): string
    {
        $patternId = (int) ($arguments['pattern_id'] ?? 0);
        $status = is_string($arguments['status'] ?? null) ? mb_trim($arguments['status']) : '';
        if (!in_array($status, OwnerIntelligencePattern::LIFECYCLE_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => 'Invalid status. Allowed: ' . implode(', ', OwnerIntelligencePattern::LIFECYCLE_STATUSES),
            ]);
        }

        $record = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($patternId);

        $updated = app(LifePatternDiscoveryService::class)->transitionLifecycle(
            $record,
            $status,
            is_string($arguments['note'] ?? null) ? $arguments['note'] : null,
        );
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:update_pattern_status', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['pattern' => $updated], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetPersonalEvolution(Request $request, Journal $journal, array $arguments): string
    {
        $service = app(PersonalEvolutionService::class);
        $comparison = null;
        if (isset($arguments['from_a'], $arguments['to_a'], $arguments['from_b'], $arguments['to_b'])) {
            $comparison = $service->comparePeriods(
                $journal,
                (string) $arguments['from_a'],
                (string) $arguments['to_a'],
                (string) $arguments['from_b'],
                (string) $arguments['to_b'],
            );
        }
        $asOf = is_string($arguments['as_of'] ?? null) && $arguments['as_of'] !== '' ? $arguments['as_of'] : null;

        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_personal_evolution', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode(
            ['comparison' => $comparison, 'beliefs' => $service->getBeliefEvolution($journal, $asOf)],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callRecordPersonalBelief(Request $request, Journal $journal, array $arguments): string
    {
        $category = is_string($arguments['category'] ?? null) ? mb_trim($arguments['category']) : '';
        $title = is_string($arguments['title'] ?? null) ? mb_trim($arguments['title']) : '';
        $statement = is_string($arguments['statement'] ?? null) ? mb_trim($arguments['statement']) : '';

        if (!in_array($category, PersonalEvolutionService::KNOWLEDGE_CATEGORIES, true) || $title === '' || $statement === '') {
            throw ValidationException::withMessages(['category' => 'Valid category, title, and statement are required.']);
        }

        $belief = app(PersonalEvolutionService::class)->recordKnowledgeBelief(
            $journal,
            $journal->user,
            $category,
            $title,
            $statement,
            'declared',
            is_string($arguments['valid_from'] ?? null) ? $arguments['valid_from'] : null,
            is_string($arguments['attribute_key'] ?? null) ? $arguments['attribute_key'] : null,
        );
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:record_personal_belief', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['belief' => $belief], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function callGetPredictions(Request $request, Journal $journal): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_predictions', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode([
            'records' => IntelligencePredictionRecord::query()
                ->where('journal_id', $journal->id)
                ->orderByDesc('predicted_at')
                ->limit(100)
                ->get(),
            'evaluations' => IntelligenceModelEvaluation::query()
                ->where('journal_id', $journal->id)
                ->get(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGeneratePredictions(Request $request, Journal $journal, array $arguments): string
    {
        $horizon = is_string($arguments['horizon_type'] ?? null) ? $arguments['horizon_type'] : 'medium';
        $records = app(PredictiveIntelligenceService::class)->generateForecasts($journal, $journal->user, $horizon);
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:generate_predictions', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['records' => $records], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function callEvaluatePredictions(Request $request, Journal $journal): string
    {
        $res = app(PredictiveIntelligenceService::class)->evaluateMaturedPredictions($journal, $journal->user);
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:evaluate_predictions', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function callGetBehavioralIntelligence(Request $request, Journal $journal): string
    {
        $res = app(BehavioralIntelligenceService::class)->analyze($journal, $journal->user);
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_behavioral_intelligence', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function callGetDecisionAnalysis(Request $request, Journal $journal): string
    {
        $res = app(DecisionIntelligenceService::class)->analyzeQualityAndBiases($journal);
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_decision_analysis', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode(['analysis' => $res], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callUpdateBehavioralExperiment(Request $request, Journal $journal, array $arguments): string
    {
        $expId = (int) ($arguments['experiment_id'] ?? 0);
        $status = is_string($arguments['status'] ?? null) ? mb_trim($arguments['status']) : '';
        if (!in_array($status, IntelligenceBehavioralExperiment::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'Invalid experiment status.']);
        }

        $record = IntelligenceBehavioralExperiment::query()->where('journal_id', $journal->id)->findOrFail($expId);
        $updated = app(BehavioralIntelligenceService::class)->updateExperiment(
            $record,
            $status,
            is_string($arguments['actual_outcome'] ?? null) ? $arguments['actual_outcome'] : null,
            isset($arguments['outcome_rating']) ? (int) $arguments['outcome_rating'] : null,
        );
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:update_behavioral_experiment', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['experiment' => $updated], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function callListScenarios(Request $request, Journal $journal): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:list_scenarios', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode([
            'scenarios' => IntelligenceScenario::query()
                ->where('journal_id', $journal->id)
                ->orderByDesc('created_at')
                ->limit(50)
                ->get(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callCompareScenarios(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:compare_scenarios', null, null, null, LlmAccessAction::READ)->execute();
        $ids = is_array($arguments['ids'] ?? null) ? $arguments['ids'] : [];

        return (string) json_encode([
            'comparison' => app(LifeSimulationService::class)->compareScenarios($journal, $ids),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callCreateLifeScenario(Request $request, Journal $journal, array $arguments): string
    {
        $type = is_string($arguments['scenario_type'] ?? null) ? $arguments['scenario_type'] : '';
        if (!in_array($type, LifeSimulationService::SCENARIO_TYPES, true)) {
            throw ValidationException::withMessages(['scenario_type' => 'Invalid scenario_type.']);
        }
        $method = is_string($arguments['simulation_method'] ?? null) && in_array($arguments['simulation_method'], IntelligenceScenario::METHODS, true)
            ? $arguments['simulation_method']
            : 'statistical_model';
        $params = is_array($arguments['parameters'] ?? null) ? $arguments['parameters'] : [];

        $scenario = app(LifeSimulationService::class)->runAndPersist(
            journal: $journal,
            owner: $journal->user,
            scenarioType: $type,
            params: $params,
            title: is_string($arguments['title'] ?? null) ? $arguments['title'] : null,
            method: $method,
        );
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:create_life_scenario', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['scenario' => $scenario], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetSelfAnalysis(Request $request, Journal $journal, array $arguments): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_self_analysis', null, null, null, LlmAccessAction::READ)->execute();

        $reports = OwnerIntelligenceReport::query()
            ->where('journal_id', $journal->id)
            ->where('report_type', 'the_mirror')
            ->orderByDesc('version')
            ->get();

        $ver = isset($arguments['version']) ? (int) $arguments['version'] : null;
        $active = $ver !== null && $ver > 0 ? $reports->firstWhere('version', $ver) : $reports->first();
        $cmpVer = isset($arguments['compare_version']) ? (int) $arguments['compare_version'] : null;
        $comparison = null;
        if ($active !== null && $cmpVer !== null && $cmpVer > 0 && $cmpVer !== $active->version) {
            $other = $reports->firstWhere('version', $cmpVer);
            if ($other !== null) {
                $comparison = app(TheMirrorService::class)->compareReportVersions($other, $active);
            }
        }

        return (string) json_encode([
            'latest' => $active,
            'comparison' => $comparison,
            'versions' => $reports->pluck('version')->values()->all(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGenerateSelfAnalysis(Request $request, Journal $journal, array $arguments): string
    {
        $periodType = is_string($arguments['period_type'] ?? null) && in_array($arguments['period_type'], TheMirrorService::PERIOD_TYPES, true)
            ? $arguments['period_type']
            : 'all_time';

        $report = app(TheMirrorService::class)->generate(
            journal: $journal,
            owner: $journal->user,
            useAi: (bool) ($arguments['use_ai'] ?? false),
            periodType: $periodType,
            periodFrom: is_string($arguments['period_from'] ?? null) ? $arguments['period_from'] : null,
            periodTo: is_string($arguments['period_to'] ?? null) ? $arguments['period_to'] : null,
        );
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:generate_self_analysis', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['report' => $report], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function callGetMlStatus(Request $request, Journal $journal): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_ml_status', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode([
            'status' => app(MlEngine::class)->status($journal),
            'domains' => app(DomainMlService::class)->domainReadinessAndInsights($journal, $journal->user),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function callListMlModels(Request $request, Journal $journal): string
    {
        app(MlEngine::class)->registerDefaultModels($journal, $journal->user);
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:list_ml_models', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode([
            'models' => MlModel::query()->where('journal_id', $journal->id)->with('activeVersion')->orderBy('model_key')->get(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function callGetMlPredictions(Request $request, Journal $journal): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_ml_predictions', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode([
            'predictions' => MlPrediction::query()->where('journal_id', $journal->id)->orderByDesc('predicted_at')->limit(50)->get(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function callGetMlAnalyticsOverlay(Request $request, Journal $journal): string
    {
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_ml_analytics_overlay', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode([
            'overlay' => app(AnalyticsMlService::class)->analyzeOverlay($journal, $journal->user),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callGetRecommendations(Request $request, Journal $journal, array $arguments): string
    {
        $horizon = isset($arguments['horizon_days']) && is_numeric($arguments['horizon_days'])
            ? (int) $arguments['horizon_days']
            : 30;
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:get_recommendations', null, null, null, LlmAccessAction::READ)->execute();

        return (string) json_encode([
            'recommendations' => app(RecommendationsService::class)->generate($journal, $journal->user, $horizon, false),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callTrainMlModel(Request $request, Journal $journal, array $arguments): string
    {
        $modelKey = is_string($arguments['model_key'] ?? null) ? mb_trim($arguments['model_key']) : '';
        if ($modelKey === '') {
            throw ValidationException::withMessages(['model_key' => 'model_key is required.']);
        }
        $run = app(MlEngine::class)->trainModel($journal, $journal->user, $modelKey, 'mcp', (bool) ($arguments['auto_promote'] ?? true));
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:train_ml_model', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['training_run' => $run], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callRunMlInference(Request $request, Journal $journal, array $arguments): string
    {
        $modelKey = is_string($arguments['model_key'] ?? null) ? mb_trim($arguments['model_key']) : '';
        if ($modelKey === '') {
            throw ValidationException::withMessages(['model_key' => 'model_key is required.']);
        }
        $res = app(MlEngine::class)->infer(
            $journal,
            $journal->user,
            $modelKey,
            is_array($arguments['input'] ?? null) ? $arguments['input'] : [],
            is_string($arguments['target_date'] ?? null) ? $arguments['target_date'] : null,
            (bool) ($arguments['persist'] ?? true),
        );
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:run_ml_inference', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['result' => $res], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callSubmitMlFeedback(Request $request, Journal $journal, array $arguments): string
    {
        $type = is_string($arguments['feedback_type'] ?? null) ? $arguments['feedback_type'] : '';
        if (!in_array($type, MlFeedback::FEEDBACK_TYPES, true)) {
            throw ValidationException::withMessages(['feedback_type' => 'Invalid feedback_type.']);
        }
        $fb = app(MlEngine::class)->recordFeedback(
            $journal,
            $journal->user,
            $type,
            isset($arguments['prediction_id']) ? (int) $arguments['prediction_id'] : null,
            isset($arguments['model_id']) ? (int) $arguments['model_id'] : null,
            is_string($arguments['corrected_label'] ?? null) ? $arguments['corrected_label'] : null,
            isset($arguments['corrected_value']) ? (float) $arguments['corrected_value'] : null,
            is_string($arguments['note'] ?? null) ? $arguments['note'] : null,
        );
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:submit_ml_feedback', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['feedback' => $fb], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callRollbackMlModel(Request $request, Journal $journal, array $arguments): string
    {
        $modelKey = is_string($arguments['model_key'] ?? null) ? mb_trim($arguments['model_key']) : '';
        $version = (int) ($arguments['version'] ?? 0);
        $model = MlModel::query()->where('journal_id', $journal->id)->where('model_key', $modelKey)->firstOrFail();
        $active = app(MlEngine::class)->rollbackModel($model, $version);
        new LogJournalLlmAccess($journal, $request->fullUrl() . '#mcp:rollback_ml_model', null, null, null, LlmAccessAction::WRITE)->execute();

        return (string) json_encode(['active_version' => $active], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function jsonRpcError(
        mixed $id,
        int $code,
        string $message,
        int $status = 200,
        string $protocolVersion = self::DEFAULT_PROTOCOL_VERSION,
    ): JsonResponse {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status, [
            'MCP-Protocol-Version' => $protocolVersion,
        ]);
    }
}
