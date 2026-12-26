<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalEntity;
use App\Models\JournalPerson;
use App\Models\KnowledgeGraphEdge;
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

        $historyFilters = [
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

        $dossier = $service->getPersonDossier($journal, $personModel, $historyFilters);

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
            'relationship_role' => ['nullable', 'string', 'max:100'],
            'relationship_status' => ['nullable', 'string', 'max:40'],
            'relationship_duration_summary' => ['nullable', 'string', 'max:160'],
            'aliases_csv' => ['nullable', 'string', 'max:500'],
            'birth_date_or_age' => ['nullable', 'string', 'max:80'],
            'city_or_residence' => ['nullable', 'string', 'max:120'],
            'occupation' => ['nullable', 'string', 'max:160'],
            'spouse_or_partner' => ['nullable', 'string', 'max:200'],
            'children_csv' => ['nullable', 'string', 'max:500'],
            'parents_csv' => ['nullable', 'string', 'max:500'],
            'siblings_csv' => ['nullable', 'string', 'max:500'],
            'pets_csv' => ['nullable', 'string', 'max:500'],
            'writing_style_text' => ['nullable', 'string', 'max:5000'],
            'behavioral_patterns_text' => ['nullable', 'string', 'max:5000'],
            'words_vs_actions_text' => ['nullable', 'string', 'max:6000'],
            'external_influences_text' => ['nullable', 'string', 'max:5000'],
            'values_needs_fears_text' => ['nullable', 'string', 'max:5000'],
            'playbook_optimal_text' => ['nullable', 'string', 'max:4000'],
            'playbook_works_text' => ['nullable', 'string', 'max:4000'],
            'playbook_avoid_text' => ['nullable', 'string', 'max:4000'],
            'playbook_boundaries_text' => ['nullable', 'string', 'max:4000'],
            'psychological_notes' => ['nullable', 'string', 'max:5000'],
            'interaction_playbook_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $service->saveManualProfileNotes($journal, $personModel, $validated);

        return back()->with('status', __('Person dossier saved.'));
    }

    public function destroy(Request $request, string $slug, int $person): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $personModel = JournalPerson::query()
            ->where('journal_id', $journal->id)
            ->whereKey($person)
            ->firstOrFail();

        $entityIds = JournalEntity::query()
            ->where('journal_id', $journal->id)
            ->where('journal_person_id', $personModel->id)
            ->pluck('id')
            ->all();

        $allPersonIds = array_values(array_unique(array_merge([$personModel->id], $entityIds)));

        KnowledgeGraphEdge::query()
            ->where('journal_id', $journal->id)
            ->where(static function ($q) use ($allPersonIds, $personModel): void {
                $q->where(static function ($s) use ($allPersonIds): void {
                    $s->where('source_node_type', 'person')->whereIn('source_node_id', $allPersonIds);
                })->orWhere(static function ($t) use ($allPersonIds): void {
                    $t->where('target_node_type', 'person')->whereIn('target_node_id', $allPersonIds);
                })->orWhere('source_label', $personModel->name)
                    ->orWhere('target_label', $personModel->name);
            })
            ->delete();

        if ($entityIds !== []) {
            JournalEntity::query()
                ->where('journal_id', $journal->id)
                ->whereIn('id', $entityIds)
                ->delete();
        }

        $personModel->entries()->detach();
        $personModel->delete();

        return redirect()
            ->route('journal.people.index', ['slug' => $journal->slug])
            ->with('status', __('Contact removed.'));
    }
}
