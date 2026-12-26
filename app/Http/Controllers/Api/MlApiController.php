<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\TrainMlModelJob;
use App\Models\Journal;
use App\Models\MlFeatureDefinition;
use App\Models\MlFeatureSnapshot;
use App\Models\MlFeedback;
use App\Models\MlModel;
use App\Models\MlPrediction;
use App\Models\MlTrainingRun;
use App\Services\Ml\ContinuousLearningService;
use App\Services\Ml\Domains\AnalyticsMlService;
use App\Services\Ml\Domains\DomainMlService;
use App\Services\Ml\Domains\KnowledgeMlService;
use App\Services\Ml\Domains\SimulationMlBridge;
use App\Services\Ml\FeatureRegistry;
use App\Services\Ml\MlEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MlApiController extends Controller
{
    public function status(Request $request, MlEngine $engine, DomainMlService $domainService): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        return response()->json([
            'journal_id' => $journal->id,
            'status' => $engine->status($journal),
            'domains' => $domainService->domainReadinessAndInsights($journal, $request->user()),
        ]);
    }

    public function models(Request $request, MlEngine $engine): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $engine->registerDefaultModels($journal, $request->user());

        $models = MlModel::query()
            ->where('journal_id', $journal->id)
            ->with(['activeVersion', 'versions' => static fn($q) => $q->orderByDesc('version')->limit(10)])
            ->orderBy('model_key')
            ->get();

        return response()->json([
            'journal_id' => $journal->id,
            'models' => $models,
        ]);
    }

    public function modelShow(
        Request $request,
        ContinuousLearningService $learning,
        MlEngine $engine,
    ): JsonResponse {
        $journal = $this->resolveJournal($request);
        $modelId = (int) $request->route('model');

        $model = MlModel::query()
            ->where('journal_id', $journal->id)
            ->with('activeVersion')
            ->findOrFail($modelId);

        return response()->json([
            'journal_id' => $journal->id,
            'model' => $model,
            'comparison' => $engine->compareVersions($model),
            'retraining' => $learning->assessRetrainingEligibility($journal, $model),
        ]);
    }

    public function train(Request $request, MlEngine $engine): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $modelKey = (string) $request->route('modelKey');

        $validated = $request->validate([
            'async' => ['nullable', 'boolean'],
            'auto_promote' => ['nullable', 'boolean'],
        ]);

        if (!empty($validated['async'])) {
            TrainMlModelJob::dispatch(
                $journal->id,
                $modelKey,
                'api_async',
                (bool) ($validated['auto_promote'] ?? true),
            );

            return response()->json([
                'journal_id' => $journal->id,
                'model_key' => $modelKey,
                'status' => 'queued',
            ], 202);
        }

        $run = $engine->trainModel(
            journal: $journal,
            owner: $request->user(),
            modelKey: $modelKey,
            triggerSource: 'api',
            autoPromote: (bool) ($validated['auto_promote'] ?? true),
        );

        return response()->json([
            'journal_id' => $journal->id,
            'training_run' => $run,
        ], 201);
    }

    public function rollback(Request $request, MlEngine $engine): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $modelId = (int) $request->route('model');

        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $model = MlModel::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($modelId);

        $active = $engine->rollbackModel($model, (int) $validated['version']);

        return response()->json([
            'journal_id' => $journal->id,
            'active_version' => $active,
        ]);
    }

    public function trainingRuns(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        return response()->json([
            'journal_id' => $journal->id,
            'training_runs' => MlTrainingRun::query()
                ->where('journal_id', $journal->id)
                ->orderByDesc('id')
                ->limit(50)
                ->get(),
        ]);
    }

    public function features(Request $request, FeatureRegistry $registry): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $registry->syncToDatabase();

        return response()->json([
            'journal_id' => $journal->id,
            'features' => MlFeatureDefinition::query()->orderBy('domain')->orderBy('feature_key')->get(),
            'latest_snapshot' => MlFeatureSnapshot::query()
                ->where('journal_id', $journal->id)
                ->orderByDesc('computed_at')
                ->first(),
        ]);
    }

    public function predictions(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);

        $query = MlPrediction::query()->where('journal_id', $journal->id);
        if (is_string($request->query('prediction_type')) && $request->query('prediction_type') !== '') {
            $query->where('prediction_type', $request->query('prediction_type'));
        }
        if (is_string($request->query('domain')) && $request->query('domain') !== '') {
            $query->where('domain', $request->query('domain'));
        }

        return response()->json([
            'journal_id' => $journal->id,
            'predictions' => $query->orderByDesc('predicted_at')->limit(50)->get(),
        ]);
    }

    public function infer(
        Request $request,
        MlEngine $engine,
        SimulationMlBridge $simBridge,
    ): JsonResponse {
        $journal = $this->resolveJournal($request);
        $validated = $request->validate([
            'model_key' => ['required', 'string', 'max:80'],
            'input' => ['nullable', 'array'],
            'modified_features' => ['nullable', 'array'],
            'target_date' => ['nullable', 'date_format:Y-m-d'],
            'persist' => ['nullable', 'boolean'],
        ]);

        if (is_array($validated['modified_features'] ?? null) && $validated['modified_features'] !== []) {
            return response()->json([
                'journal_id' => $journal->id,
                'result' => $simBridge->projectWhatIf(
                    $journal,
                    $request->user(),
                    $validated['model_key'],
                    $validated['input'] ?? [],
                    $validated['modified_features'],
                ),
            ]);
        }

        return response()->json([
            'journal_id' => $journal->id,
            'result' => $engine->infer(
                $journal,
                $request->user(),
                $validated['model_key'],
                $validated['input'] ?? [],
                $validated['target_date'] ?? null,
                (bool) ($validated['persist'] ?? true),
            ),
        ]);
    }

    public function feedback(Request $request, MlEngine $engine): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $validated = $request->validate([
            'feedback_type' => ['required', 'string', 'in:' . implode(',', MlFeedback::FEEDBACK_TYPES)],
            'prediction_id' => ['nullable', 'integer'],
            'model_id' => ['nullable', 'integer'],
            'corrected_label' => ['nullable', 'string', 'max:120'],
            'corrected_value' => ['nullable', 'numeric'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $fb = $engine->recordFeedback(
            journal: $journal,
            owner: $request->user(),
            feedbackType: $validated['feedback_type'],
            predictionId: isset($validated['prediction_id']) ? (int) $validated['prediction_id'] : null,
            modelId: isset($validated['model_id']) ? (int) $validated['model_id'] : null,
            correctedLabel: $validated['corrected_label'] ?? null,
            correctedValue: isset($validated['corrected_value']) ? (float) $validated['corrected_value'] : null,
            note: $validated['note'] ?? null,
        );

        return response()->json([
            'journal_id' => $journal->id,
            'feedback' => $fb,
        ], 201);
    }

    public function monitoring(
        Request $request,
        AnalyticsMlService $analyticsMl,
        KnowledgeMlService $knowledgeMl,
        ContinuousLearningService $learning,
    ): JsonResponse {
        $journal = $this->resolveJournal($request);
        $models = MlModel::query()->where('journal_id', $journal->id)->get();
        $drift = [];
        foreach ($models as $model) {
            $drift[$model->model_key] = $learning->assessRetrainingEligibility($journal, $model);
        }

        return response()->json([
            'journal_id' => $journal->id,
            'analytics_overlay' => $analyticsMl->analyzeOverlay($journal, $request->user()),
            'knowledge_suggestions' => [
                'duplicate_events' => $knowledgeMl->findDuplicateEventCandidates($journal),
                'entity_aliases' => $knowledgeMl->suggestEntityAliases($journal),
            ],
            'retraining_status' => $drift,
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $journal = $this->resolveJournal($request);
        $validated = $request->validate([
            'ml_enabled' => ['nullable', 'boolean'],
            'allow_sensitive_features' => ['nullable', 'boolean'],
        ]);

        $settings = is_array($journal->ml_settings) ? $journal->ml_settings : [];
        if (array_key_exists('allow_sensitive_features', $validated)) {
            $settings['allow_sensitive_features'] = (bool) $validated['allow_sensitive_features'];
        }

        $journal->update([
            'ml_enabled' => array_key_exists('ml_enabled', $validated) ? (bool) $validated['ml_enabled'] : $journal->ml_enabled,
            'ml_settings' => $settings,
        ]);

        return response()->json([
            'journal_id' => $journal->id,
            'ml_enabled' => (bool) $journal->ml_enabled,
            'ml_settings' => $journal->ml_settings,
        ]);
    }

    private function resolveJournal(Request $request): Journal
    {
        $user = $request->user();
        $routeId = $request->route('id');
        $queryId = $request->query('journal_id');
        $targetId = is_numeric($routeId) ? (int) $routeId : (is_numeric($queryId) ? (int) $queryId : null);

        $query = Journal::query()->where('user_id', $user->id);
        if ($targetId !== null) {
            return $query->findOrFail($targetId);
        }

        return $query->orderBy('id')->firstOrFail();
    }
}
