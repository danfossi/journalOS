<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals\Modules\PeopleTags;

use App\Actions\LogPeopleTags;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class PeopleTagsController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $entry = $request->attributes->get('journal_entry');

        $validated = $request->validate([
            'add_person' => [
                'nullable',
                'string',
                'max:500',
                'required_without_all:remove_person,add_tag,remove_tag,people,tags',
            ],
            'remove_person' => ['nullable', 'string', 'max:120'],
            'add_tag' => ['nullable', 'string', 'max:500'],
            'remove_tag' => ['nullable', 'string', 'max:100'],
            'people' => ['nullable', 'array'],
            'people.*' => ['string', 'max:120'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:100'],
        ]);

        $addPeople = [];
        if (isset($validated['add_person']) && mb_trim($validated['add_person']) !== '') {
            $addPeople = array_values(array_filter(
                array_map(mb_trim(...), preg_split('/[,;\n]+/u', $validated['add_person']) ?: []),
                static fn(string $v): bool => $v !== '',
            ));
        }

        $addTags = [];
        if (isset($validated['add_tag']) && mb_trim($validated['add_tag']) !== '') {
            $addTags = array_values(array_filter(
                array_map(mb_trim(...), preg_split('/[,;\n]+/u', $validated['add_tag']) ?: []),
                static fn(string $v): bool => $v !== '',
            ));
        }

        $removePeople = isset($validated['remove_person']) && mb_trim($validated['remove_person']) !== ''
            ? [$validated['remove_person']]
            : [];

        $removeTags = isset($validated['remove_tag']) && mb_trim($validated['remove_tag']) !== ''
            ? [$validated['remove_tag']]
            : [];

        new LogPeopleTags(
            user: Auth::user(),
            entry: $entry,
            people: array_key_exists('people', $validated) ? $validated['people'] : null,
            tags: array_key_exists('tags', $validated) ? $validated['tags'] : null,
            addPeople: $addPeople,
            removePeople: $removePeople,
            addTags: $addTags,
            removeTags: $removeTags,
        )->execute();

        return to_route('journal.entry.edit', [
            'slug' => $entry->journal->slug,
            'year' => $entry->year,
            'month' => $entry->month,
            'day' => $entry->day,
        ])->with('status', __('Changes saved'));
    }
}
