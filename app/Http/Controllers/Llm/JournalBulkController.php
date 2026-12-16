<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\BulkUpdateJournalEntriesForLLM;
use App\Actions\LogJournalLlmAccess;
use App\Enums\LlmAccessAction;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class JournalBulkController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:' . BulkUpdateJournalEntriesForLLM::MAX_ENTRIES],
            'atomic' => ['sometimes', 'boolean'],
        ]);

        $result = new BulkUpdateJournalEntriesForLLM(
            journal: $journal,
            entries: $validated['entries'],
            atomic: (bool) ($validated['atomic'] ?? false),
        )->execute();

        new LogJournalLlmAccess(
            journal: $journal,
            requestUrl: $request->fullUrl(),
            year: null,
            month: null,
            day: null,
            action: LlmAccessAction::WRITE,
        )->execute();

        return response()->json($result, 200);
    }
}
