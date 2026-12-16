<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Journals\Modules\PeopleTags;

use App\Actions\LogPeopleTags;
use App\Http\Controllers\Controller;
use App\Http\Resources\JournalEntryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class PeopleTagsController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $entry = $request->attributes->get('journal_entry');

        $validated = $request->validate([
            'people' => ['nullable', 'array'],
            'people.*' => ['string', 'max:120'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:100'],
            'add_people' => ['nullable', 'array'],
            'add_people.*' => ['string', 'max:120'],
            'remove_people' => ['nullable', 'array'],
            'remove_people.*' => ['string', 'max:120'],
            'add_tags' => ['nullable', 'array'],
            'add_tags.*' => ['string', 'max:100'],
            'remove_tags' => ['nullable', 'array'],
            'remove_tags.*' => ['string', 'max:100'],
        ]);

        $entry = new LogPeopleTags(
            user: Auth::user(),
            entry: $entry,
            people: array_key_exists('people', $validated) ? ($validated['people'] ?? []) : null,
            tags: array_key_exists('tags', $validated) ? ($validated['tags'] ?? []) : null,
            addPeople: $validated['add_people'] ?? [],
            removePeople: $validated['remove_people'] ?? [],
            addTags: $validated['add_tags'] ?? [],
            removeTags: $validated['remove_tags'] ?? [],
        )->execute();

        return response()->json([
            'data' => new JournalEntryResource($entry),
        ], 200);
    }
}
