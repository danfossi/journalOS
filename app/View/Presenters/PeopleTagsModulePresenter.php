<?php

declare(strict_types=1);

namespace App\View\Presenters;

use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\JournalTag;

final readonly class PeopleTagsModulePresenter
{
    public function __construct(
        private JournalEntry $entry,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $this->entry->loadMissing(['people', 'tags']);

        $currentPeople = $this->entry->people
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $currentTags = $this->entry->tags
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $attachedPersonIds = $currentPeople->pluck('id')->all();
        $attachedTagIds = $currentTags->pluck('id')->all();

        $allPeople = JournalPerson::query()
            ->where('journal_id', $this->entry->journal_id)
            ->withCount('entries')
            ->orderByDesc('entries_count')
            ->orderBy('name')
            ->limit(200)
            ->get();

        $allTags = JournalTag::query()
            ->where('journal_id', $this->entry->journal_id)
            ->withCount('entries')
            ->orderByDesc('entries_count')
            ->orderBy('name')
            ->limit(200)
            ->get();

        return [
            'people_tags_url' => route('journal.entry.people-tags.update', [
                'slug' => $this->entry->journal->slug,
                'year' => $this->entry->year,
                'month' => $this->entry->month,
                'day' => $this->entry->day,
            ]),
            'reset_url' => route('journal.entry.people-tags.reset', [
                'slug' => $this->entry->journal->slug,
                'year' => $this->entry->year,
                'month' => $this->entry->month,
                'day' => $this->entry->day,
            ]),
            'people' => $currentPeople->map(static fn(JournalPerson $person): array => [
                'id' => $person->id,
                'name' => $person->name,
            ])->all(),
            'tags' => $currentTags->map(static fn(JournalTag $tag): array => [
                'id' => $tag->id,
                'name' => $tag->name,
            ])->all(),
            'people_suggestions' => $allPeople->pluck('name')->all(),
            'tags_suggestions' => $allTags->pluck('name')->all(),
            'quick_people' => $allPeople
                ->reject(static fn(JournalPerson $person): bool => in_array($person->id, $attachedPersonIds, true))
                ->take(6)
                ->pluck('name')
                ->values()
                ->all(),
            'quick_tags' => $allTags
                ->reject(static fn(JournalTag $tag): bool => in_array($tag->id, $attachedTagIds, true))
                ->take(6)
                ->pluck('name')
                ->values()
                ->all(),
            'display_reset' => $currentPeople->isNotEmpty() || $currentTags->isNotEmpty(),
        ];
    }
}
