<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Actions\Intelligence\AnswerLifeIntelligenceQuery;
use App\Actions\Intelligence\SynthesizeWithLocalLlm;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalIntelligenceController extends Controller
{
    public function index(Request $request): View
    {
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

        // Keep explicit GET ?q=... without `mode` deterministic for backwards compatibility;
        // default the UI form mode to `local_llm` when configured & no query yet.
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
        ]);
    }
}
