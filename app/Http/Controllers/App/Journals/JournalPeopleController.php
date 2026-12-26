<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalPerson;
use App\Services\Intelligence\AiProviderManager;
use App\Services\Intelligence\PeopleIntelligenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalPeopleController extends Controller
{
    public function index(Request $request, PeopleIntelligenceService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $search = is_string($request->query('q')) ? $request->query('q') : null;
        $sort = is_string($request->query('sort')) ? $request->query('sort') : 'interactions';
        if (!in_array($sort, ['interactions', 'recent', 'positive', 'friction', 'name'], true)) {
            $sort = 'interactions';
        }

        $directory = $service->getDirectory($journal, $search, $sort);

        return view('app.journal.people.index', [
            'journal' => $journal,
            'directory' => $directory,
            'filters' => [
                'q' => $search ?? '',
                'sort' => $sort,
            ],
        ]);
    }

    public function show(Request $request, string $slug, int $person, PeopleIntelligenceService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $personModel = JournalPerson::query()
            ->where('journal_id', $journal->id)
            ->whereKey($person)
            ->firstOrFail();

        $dossier = $service->getPersonDossier($journal, $personModel);

        return view('app.journal.people.show', [
            'journal' => $journal,
            'dossier' => $dossier,
        ]);
    }

    public function analyze(
        Request $request,
        string $slug,
        int $person,
        PeopleIntelligenceService $service,
        AiProviderManager $ai,
    ): RedirectResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $personModel = JournalPerson::query()
            ->where('journal_id', $journal->id)
            ->whereKey($person)
            ->firstOrFail();

        $result = $service->generateAiPsychologicalProfile($journal, $personModel, $ai, $request->user()?->id);
        if (!$result['ok']) {
            return back()->with('error', (string) ($result['error'] ?? __('Unable to generate AI profile.')));
        }

        return back()->with('status', __('Psychological profile generated using :model.', ['model' => (string) ($result['profile']['model'] ?? 'AI')]));
    }

    public function updateProfile(
        Request $request,
        string $slug,
        int $person,
        PeopleIntelligenceService $service,
    ): RedirectResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $personModel = JournalPerson::query()
            ->where('journal_id', $journal->id)
            ->whereKey($person)
            ->firstOrFail();

        $validated = $request->validate([
            'relationship_role' => ['nullable', 'string', 'max:80'],
            'psychological_notes' => ['nullable', 'string', 'max:5000'],
            'interaction_playbook_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $service->saveManualProfileNotes($journal, $personModel, $validated);

        return back()->with('status', __('Person dossier notes saved.'));
    }
}
