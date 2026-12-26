<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\LogJournalLlmAccess;
use App\Enums\LlmAccessAction;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Services\Intelligence\PeopleIntelligenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class JournalPeopleLlmController extends Controller
{
    public function index(Request $request, PeopleIntelligenceService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $search = is_string($request->query('q')) ? $request->query('q') : null;
        $sort = is_string($request->query('sort')) ? $request->query('sort') : 'interactions';

        return response()->json([
            'data' => $service->getDirectory($journal, $search, $sort),
        ]);
    }

    public function show(Request $request, string $accessKey, string $person, PeopleIntelligenceService $service): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $personModel = $service->resolvePerson($journal, urldecode($person));
        if ($personModel === null) {
            return response()->json(['error' => 'Person not found in this journal.'], 404);
        }

        $filters = [
            'year' => $request->query('year') !== null && $request->query('year') !== '' ? (int) $request->query('year') : null,
            'month' => $request->query('month') !== null && $request->query('month') !== '' ? (int) $request->query('month') : null,
            'from' => is_string($request->query('from')) ? $request->query('from') : null,
            'to' => is_string($request->query('to')) ? $request->query('to') : null,
            'q' => is_string($request->query('q')) ? $request->query('q') : null,
            'kind' => is_string($request->query('kind')) ? $request->query('kind') : 'all',
            'sort' => is_string($request->query('sort')) ? $request->query('sort') : 'newest',
            'page' => max(1, (int) $request->query('page', 1)),
            'per_page' => max(10, min(100, (int) $request->query('per_page', 30))),
        ];

        $dossier = $service->getPersonDossier($journal, $personModel, $filters);

        return response()->json(['data' => $dossier]);
    }

    public function upsert(Request $request, PeopleIntelligenceService $service, ?string $accessKey = null, ?string $person = null): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $merge = $request->boolean('merge', true);

        try {
            if (is_array($request->input('people'))) {
                $results = [];
                foreach ($request->input('people') as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $results[] = $service->upsertPersonDossierFromPayload($journal, $item, $merge);
                }
                new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

                return response()->json([
                    'updated' => count($results),
                    'data' => $results,
                ]);
            }

            $payload = $request->all();
            if ($person !== null && !isset($payload['name']) && !isset($payload['person_id'])) {
                $resolved = $service->resolvePerson($journal, urldecode($person));
                if ($resolved !== null) {
                    $payload['person_id'] = $resolved->id;
                } else {
                    $payload['name'] = urldecode($person);
                }
            }

            $saved = $service->upsertPersonDossierFromPayload($journal, $payload, $merge);
            new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

            return response()->json(['data' => $saved]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }
}
