<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\BulkUpdateJournalEntriesForLLM;
use App\Actions\LogJournalLlmAccess;
use App\Enums\LlmAccessAction;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Services\Intelligence\PeopleIntelligenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class JournalBulkController extends Controller
{
    public function store(Request $request, PeopleIntelligenceService $peopleService): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:' . BulkUpdateJournalEntriesForLLM::MAX_ENTRIES],
            'atomic' => ['sometimes', 'boolean'],
            'people_profiles' => ['sometimes', 'array', 'max:50'],
        ]);

        $result = new BulkUpdateJournalEntriesForLLM(
            journal: $journal,
            entries: $validated['entries'],
            atomic: (bool) ($validated['atomic'] ?? false),
        )->execute();

        $peopleUpdated = [];
        if (isset($validated['people_profiles']) && is_array($validated['people_profiles'])) {
            foreach ($validated['people_profiles'] as $profilePayload) {
                if (is_array($profilePayload) && (!empty($profilePayload['name']) || !empty($profilePayload['person_id']))) {
                    $peopleUpdated[] = $peopleService->upsertPersonDossierFromPayload($journal, $profilePayload, merge: true);
                }
            }
            $result['people_profiles_updated'] = $peopleUpdated;
        }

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
