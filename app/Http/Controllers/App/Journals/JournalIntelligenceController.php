<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Actions\Intelligence\AnswerLifeIntelligenceQuery;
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

        $answer = null;
        if ($question !== '') {
            $answer = new AnswerLifeIntelligenceQuery(
                journal: $journal,
                question: $question,
                from: $from,
                to: $to,
            )->execute();
        }

        return view('app.journal.intelligence.index', [
            'journal' => $journal,
            'question' => $question,
            'from' => $from ?? '',
            'to' => $to ?? '',
            'presets' => AnswerLifeIntelligenceQuery::PRESET_QUESTIONS,
            'answer' => $answer,
        ]);
    }
}
