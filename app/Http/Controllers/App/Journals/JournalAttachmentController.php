<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Actions\Intelligence\StoreJournalAttachment;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalEntry;
use App\Models\LifeEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class JournalAttachmentController extends Controller
{
    public function show(Request $request, string $slug, int $attachment): StreamedResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($attachment);

        if (!Storage::disk($record->disk)->exists($record->storage_path)) {
            abort(404);
        }

        return Storage::disk($record->disk)->response(
            $record->storage_path,
            $record->original_filename,
            ['Content-Type' => $record->mime_type],
        );
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:20480'],
            'journal_entry_id' => ['nullable', 'integer'],
            'life_event_id' => ['nullable', 'integer'],
            'caption' => ['nullable', 'string', 'max:1000'],
            'taken_at' => ['nullable', 'date'],
            'source_reference' => ['nullable', 'string', 'max:255'],
        ]);

        $entry = isset($validated['journal_entry_id'])
            ? JournalEntry::query()->where('journal_id', $journal->id)->find($validated['journal_entry_id'])
            : null;
        $event = isset($validated['life_event_id'])
            ? LifeEvent::query()->where('journal_id', $journal->id)->find($validated['life_event_id'])
            : null;

        new StoreJournalAttachment(
            journal: $journal,
            fileOrBinary: $request->file('file'),
            entry: $entry,
            lifeEvent: $event,
            caption: $validated['caption'] ?? null,
            takenAt: isset($validated['taken_at']) ? Date::parse($validated['taken_at']) : null,
            sourceReference: $validated['source_reference'] ?? null,
        )->execute();

        return back()->with('status', __('Attachment uploaded'));
    }

    public function destroy(Request $request, string $slug, int $attachment): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($attachment);

        Storage::disk($record->disk)->delete($record->storage_path);
        $record->delete();

        return back()->with('status', __('Attachment deleted'));
    }
}
