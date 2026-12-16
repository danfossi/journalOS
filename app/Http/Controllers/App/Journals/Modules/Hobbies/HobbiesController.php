<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals\Modules\Hobbies;

use App\Actions\LogHobbies;
use App\Helpers\TextSanitizer;
use App\Http\Controllers\Controller;
use App\Models\ModuleHobbies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class HobbiesController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $entry = $request->attributes->get('journal_entry');

        $validated = $request->validate([
            'did_hobbies' => [
                'nullable',
                'string',
                'max:255',
                'in:yes,no',
                'required_without_all:hobby_types,hobby_types_submitted,duration_minutes,enjoyment',
            ],
            'hobby_types_submitted' => ['nullable', 'boolean'],
            'hobby_types' => ['nullable', 'array'],
            'hobby_types.*' => ['string', 'max:255', Rule::in(ModuleHobbies::HOBBY_TYPES)],
            'duration_minutes' => [
                'nullable',
                'integer',
                'min:0',
                'max:1440',
                'required_without_all:did_hobbies,hobby_types,hobby_types_submitted,enjoyment',
            ],
            'enjoyment' => [
                'nullable',
                'string',
                'max:255',
                Rule::in(ModuleHobbies::ENJOYMENT_VALUES),
                'required_without_all:did_hobbies,hobby_types,hobby_types_submitted,duration_minutes',
            ],
        ]);

        $hobbyTypes = null;
        if (array_key_exists('hobby_types', $validated) && is_array($validated['hobby_types'])) {
            $hobbyTypes = array_map(TextSanitizer::plainText(...), $validated['hobby_types']);
        } elseif (!empty($validated['hobby_types_submitted'])) {
            $hobbyTypes = [];
        }

        new LogHobbies(
            user: Auth::user(),
            entry: $entry,
            didHobbies: array_key_exists('did_hobbies', $validated) && $validated['did_hobbies'] !== null
                ? TextSanitizer::plainText($validated['did_hobbies'])
                : null,
            hobbyTypes: $hobbyTypes,
            durationMinutes: array_key_exists('duration_minutes', $validated) && $validated['duration_minutes'] !== null
                ? (int) $validated['duration_minutes']
                : null,
            enjoyment: array_key_exists('enjoyment', $validated) && $validated['enjoyment'] !== null
                ? TextSanitizer::plainText($validated['enjoyment'])
                : null,
        )->execute();

        return to_route('journal.entry.edit', [
            'slug' => $entry->journal->slug,
            'year' => $entry->year,
            'month' => $entry->month,
            'day' => $entry->day,
        ])->with('status', __('Changes saved'));
    }
}
