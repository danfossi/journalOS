<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Actions\Intelligence\AnswerLifeIntelligenceQuery;
use App\Actions\Intelligence\SynthesizeWithLocalLlm;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\LifeInsight;
use App\Services\Intelligence\LifeInsightsEngine;
use App\Services\Intelligence\LifeSimulationService;
use App\Services\Intelligence\PersonalAiMemoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalIntelligenceController extends Controller
{
    public function index(
        Request $request,
        LifeSimulationService $simulator,
        PersonalAiMemoryService $memoryService,
    ): View {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $question = is_string($request->input('q')) ? mb_trim($request->input('q')) : '';
        $from = is_string($request->input('from')) && mb_trim($request->input('from')) !== '' ? mb_trim($request->input('from')) : null;
        $to = is_string($request->input('to')) && mb_trim($request->input('to')) !== '' ? mb_trim($request->input('to')) : null;
        $modelOverride = is_string($request->input('model')) && mb_trim($request->input('model')) !== ''
            ? mb_trim($request->input('model'))
            : null;

        $requestedMode = is_string($request->input('mode')) ? $request->input('mode') : null;
        $hasLocalLlm = $journal->hasLocalLlmConfigured();

        $activeMode = match (true) {
            $requestedMode === 'local_llm' => 'local_llm',
            $requestedMode === 'deterministic' => 'deterministic',
            $question === '' && $hasLocalLlm => 'local_llm',
            default => 'deterministic',
        };

        $answer = null;
        $llmResult = null;

        if ($question !== '') {
            $answer = new AnswerLifeIntelligenceQuery(
                journal: $journal,
                question: $question,
                from: $from,
                to: $to,
            )->execute();

            if ($activeMode === 'local_llm') {
                $llmResult = new SynthesizeWithLocalLlm(
                    journal: $journal,
                    question: $question,
                    deterministicAnswer: $answer,
                    from: $from,
                    to: $to,
                    modelOverride: $modelOverride,
                )->execute();
            }
        }

        $scenarioType = is_string($request->query('scenario')) ? $request->query('scenario') : '';
        $simulationResult = in_array($scenarioType, LifeSimulationService::SCENARIO_TYPES, true)
            ? $simulator->simulate($journal, $scenarioType, $request->query())
            : null;

        $memoryQuery = is_string($request->query('memory_q')) ? mb_trim($request->query('memory_q')) : '';
        $memoryResults = $memoryQuery !== ''
            ? $memoryService->retrieve($journal, $memoryQuery, ['from' => $from, 'to' => $to], 12)
            : [];

        $insights = LifeInsight::query()
            ->where('journal_id', $journal->id)
            ->orderByDesc('generated_at')
            ->limit(12)
            ->get();

        return view('app.journal.intelligence.index', [
            'journal' => $journal,
            'question' => $question,
            'from' => $from ?? '',
            'to' => $to ?? '',
            'mode' => $activeMode,
            'modelOverride' => $modelOverride ?? '',
            'hasLocalLlm' => $hasLocalLlm,
            'presets' => AnswerLifeIntelligenceQuery::PRESET_QUESTIONS,
            'autobiographicalPresets' => AnswerLifeIntelligenceQuery::AUTOBIOGRAPHICAL_QUESTIONS,
            'qualitativeDimensions' => AnswerLifeIntelligenceQuery::QUALITATIVE_DIMENSIONS,
            'answer' => $answer,
            'llmResult' => $llmResult,
            'insights' => $insights,
            'scenarioTypes' => LifeSimulationService::SCENARIO_TYPES,
            'simulationResult' => $simulationResult,
            'memoryQuery' => $memoryQuery,
            'memoryResults' => $memoryResults,
        ]);
    }

    public function generateInsights(Request $request, LifeInsightsEngine $engine): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $created = $engine->generateAndPersist($journal);

        return back()->with('status', __('Generated :count traceable Life Insights.', ['count' => count($created)]));
    }

    public function syncMemories(Request $request, PersonalAiMemoryService $memoryService): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $res = $memoryService->syncMemoriesFromJournal($journal);

        return back()->with('status', __('Indexed :total persistent AI memory items.', ['total' => $res['total_memories']]));
    }
}
