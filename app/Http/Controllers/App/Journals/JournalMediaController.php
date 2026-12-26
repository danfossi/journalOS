<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\MediaItem;
use App\Services\Intelligence\MediaIntelligenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalMediaController extends Controller
{
    public function index(Request $request, MediaIntelligenceService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $typeParam = $request->query('media_type', $request->query('type', 'all'));
        $type = is_string($typeParam) && mb_trim($typeParam) !== '' ? mb_trim($typeParam) : 'all';
        $topicParam = $request->query('topic', $request->query('interest'));
        $topic = is_string($topicParam) && mb_trim($topicParam) !== '' ? mb_trim($topicParam) : null;

        return view('app.journal.media.index', [
            'journal' => $journal,
            'analysis' => $service->analyze($journal, $type, $topic),
            'selectedType' => $type,
            'selectedTopic' => $topic,
            'mediaTypes' => MediaItem::MEDIA_TYPES,
            'statuses' => MediaItem::COMPLETION_STATUSES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'media_type' => ['required', 'string', 'in:' . implode(',', MediaItem::MEDIA_TYPES)],
            'title' => ['required', 'string', 'max:255'],
            'creator' => ['nullable', 'string', 'max:200'],
            'consumed_at' => ['nullable', 'date'],
            'completion_status' => ['required', 'string', 'in:' . implode(',', MediaItem::COMPLETION_STATUSES)],
            'rating' => ['nullable', 'integer', 'min:1', 'max:10'],
            'topics_text' => ['nullable', 'string', 'max:500'],
            'interests_text' => ['nullable', 'string', 'max:500'],
            'related_people_text' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $split = static fn(?string $s): ?array => ($s !== null && mb_trim($s) !== '')
            ? array_values(array_filter(array_map('mb_trim', explode(',', $s))))
            : null;

        MediaItem::query()->create([
            'journal_id' => $journal->id,
            'media_type' => $validated['media_type'],
            'title' => mb_trim($validated['title']),
            'creator' => $validated['creator'] ?? null,
            'consumed_at' => $validated['consumed_at'] ?? now()->toDateString(),
            'completion_status' => $validated['completion_status'],
            'rating' => isset($validated['rating']) ? (int) $validated['rating'] : null,
            'topics' => $split($validated['topics_text'] ?? null),
            'interests' => $split($validated['interests_text'] ?? null),
            'related_people' => $split($validated['related_people_text'] ?? null),
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('status', __('Cultural / media record logged.'));
    }

    public function destroy(Request $request, string $slug, int $media): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        MediaItem::query()
            ->where('journal_id', $journal->id)
            ->whereKey($media)
            ->delete();

        return back()->with('status', __('Media record removed.'));
    }
}
