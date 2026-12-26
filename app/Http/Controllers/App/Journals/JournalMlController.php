<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\MlFeedback;
use App\Models\MlModel;
use App\Models\MlPrediction;
use App\Models\MlTrainingRun;
use App\Services\Ml\ContinuousLearningService;
use App\Services\Ml\Domains\AnalyticsMlService;
use App\Services\Ml\Domains\DomainMlService;
use App\Services\Ml\Domains\KnowledgeMlService;
use App\Services\Ml\MlEngine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalMlController extends Controller
{
    public function index(
        Request $request,
        MlEngine $engine,
        AnalyticsMlService $analyticsMl,
        KnowledgeMlService $knowledgeMl,
        DomainMlService $domainMl,
    ): View {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $engine->registerDefaultModels($journal, $owner);
        $models = MlModel::query()
            ->where('journal_id', $journal->id)
            ->with(['activeVersion', 'versions' => static fn($q) => $q->orderByDesc('version')->limit(8)])
            ->orderBy('model_key')
            ->get();

        return view('app.journal.owner-intelligence.ml', [
            'journal' => $journal,
            'status' => $engine->status($journal),
            'models' => $models,
            'trainingRuns' => MlTrainingRun::query()->where('journal_id', $journal->id)->orderByDesc('id')->limit(15)->get(),
            'predictions' => MlPrediction::query()->where('journal_id', $journal->id)->with('model')->orderByDesc('predicted_at')->limit(20)->get(),
            'overlay' => $analyticsMl->analyzeOverlay($journal, $owner),
            'duplicates' => $knowledgeMl->findDuplicateEventCandidates($journal),
            'aliases' => $knowledgeMl->suggestEntityAliases($journal),
            'domains' => $domainMl->domainReadinessAndInsights($journal, $owner),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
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

        return back()->with('status', __('ML Engine settings updated.'));
    }

    public function train(Request $request, string $slug, string $modelKey, MlEngine $engine): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $run = $engine->trainModel($journal, $request->user(), $modelKey, 'manual', true);

        return back()->with('status', __('Training run :status for :model.', [
            'status' => $run->status,
            'model' => $modelKey,
        ]));
    }

    public function rollback(Request $request, string $slug, int $model, MlEngine $engine): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate(['version' => ['required', 'integer', 'min:1']]);

        $mlModel = MlModel::query()->where('journal_id', $journal->id)->findOrFail($model);
        $engine->rollbackModel($mlModel, (int) $validated['version']);

        return back()->with('status', __('Rolled back :model to v:version.', [
            'model' => $mlModel->model_key,
            'version' => (int) $validated['version'],
        ]));
    }

    public function feedback(Request $request, MlEngine $engine): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $validated = $request->validate([
            'feedback_type' => ['required', 'string', 'in:' . implode(',', MlFeedback::FEEDBACK_TYPES)],
            'prediction_id' => ['nullable', 'integer'],
            'model_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $engine->recordFeedback(
            journal: $journal,
            owner: $request->user(),
            feedbackType: $validated['feedback_type'],
            predictionId: isset($validated['prediction_id']) ? (int) $validated['prediction_id'] : null,
            modelId: isset($validated['model_id']) ? (int) $validated['model_id'] : null,
            note: $validated['note'] ?? null,
        );

        return back()->with('status', __('ML feedback recorded (:type).', ['type' => $validated['feedback_type']]));
    }

    public function maintenance(Request $request, ContinuousLearningService $learning): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $res = $learning->runMaintenanceCycle($journal, $request->user(), $request->boolean('retrain', false));

        return back()->with('status', __('ML maintenance complete: :eval evaluated, :retrained retrained.', [
            'eval' => $res['evaluated'],
            'retrained' => count($res['retrained']),
        ]));
    }
}
