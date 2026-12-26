<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Helpers\TextSanitizer;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalEntity;
use App\Models\JournalPerson;
use App\Models\KnowledgeGraphEdge;
use App\Models\RawEvidence;
use App\Services\Intelligence\AiProviderManager;
use App\Services\Intelligence\PeopleIntelligenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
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

    public function uploadEvidence(Request $request, string $slug, int $person): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $personModel = JournalPerson::query()
            ->where('journal_id', $journal->id)
            ->whereKey($person)
            ->firstOrFail();

        $validated = $request->validate([
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['required', 'file', 'max:51200'],
            'source_type' => ['nullable', 'string', Rule::in(RawEvidence::SOURCE_TYPES)],
            'entry_date' => ['nullable', 'date'],
            'caption' => ['nullable', 'string', 'max:1000'],
        ]);

        $sourceType = (string) ($validated['source_type'] ?? 'other');
        $entryDate = (string) ($validated['entry_date'] ?? now()->toDateString());
        $caption = isset($validated['caption']) ? TextSanitizer::nullablePlainText($validated['caption']) : null;
        $textExtensions = ['txt', 'md', 'csv', 'json', 'log', 'eml', 'vcf', 'ics', 'xml'];

        $filesUploaded = 0;
        $evidenceIndexed = 0;

        foreach ($request->file('files', []) as $file) {
            $rawBytes = (string) file_get_contents($file->getRealPath());
            $originalName = $file->getClientOriginalName();
            $mime = $file->getMimeType() ?? 'application/octet-stream';
            $sha256 = hash('sha256', $rawBytes);

            $existingAttachment = JournalAttachment::query()
                ->where('journal_id', $journal->id)
                ->where('journal_person_id', $personModel->id)
                ->where('sha256', $sha256)
                ->first();

            if ($existingAttachment === null) {
                $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName) ?: 'evidence.bin';
                $safeName = mb_substr($safeName, -120);
                $relativePath = sprintf('journals/%d/raw_sources/%s_%s', $journal->id, $sha256, $safeName);
                if (!Storage::disk('local')->exists($relativePath)) {
                    Storage::disk('local')->put($relativePath, $rawBytes);
                }

                JournalAttachment::query()->create([
                    'journal_id' => $journal->id,
                    'journal_person_id' => $personModel->id,
                    'is_raw_source' => true,
                    'disk' => 'local',
                    'storage_path' => $relativePath,
                    'original_filename' => TextSanitizer::plainText($originalName),
                    'mime_type' => $mime,
                    'size_bytes' => mb_strlen($rawBytes, '8bit'),
                    'sha256' => $sha256,
                    'caption' => $caption,
                    'source_reference' => 'person_upload:' . $personModel->id,
                    'metadata' => [
                        'person_name' => $personModel->name,
                        'source_type' => $sourceType,
                    ],
                ]);
                $filesUploaded++;
            }

            $ext = mb_strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            $isTextFile = in_array($ext, $textExtensions, true)
                || str_starts_with(mb_strtolower($mime), 'text/')
                || $mime === 'application/json';

            if ($isTextFile && !str_contains($rawBytes, "\0") && mb_check_encoding($rawBytes, 'UTF-8')) {
                $trimmedText = mb_trim($rawBytes);
                if ($trimmedText !== '') {
                    $excerpt = mb_substr($trimmedText, 0, 200000);
                    $evHash = RawEvidence::computeSha256($sourceType, $originalName, $entryDate, $excerpt);

                    $ev = RawEvidence::query()->firstOrCreate(
                        [
                            'journal_id' => $journal->id,
                            'sha256' => $evHash,
                        ],
                        [
                            'journal_person_id' => $personModel->id,
                            'entry_date' => $entryDate,
                            'source_type' => $sourceType,
                            'source_identifier' => TextSanitizer::plainText($originalName),
                            'raw_excerpt_or_transcript' => $excerpt,
                            'metadata_json' => [
                                'person_name' => $personModel->name,
                                'original_size_bytes' => mb_strlen($rawBytes, '8bit'),
                                'caption' => $caption,
                                'truncated' => mb_strlen($trimmedText) > 200000,
                            ],
                        ],
                    );

                    if ($ev->journal_person_id === null) {
                        $ev->update(['journal_person_id' => $personModel->id]);
                    }

                    if ($ev->wasRecentlyCreated) {
                        $evidenceIndexed++;
                    }
                }
            }
        }

        return back()->with('status', __(':files original file(s) uploaded and :evidence text excerpt(s) indexed for :name.', [
            'files' => $filesUploaded,
            'evidence' => $evidenceIndexed,
            'name' => $personModel->name,
        ]));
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
