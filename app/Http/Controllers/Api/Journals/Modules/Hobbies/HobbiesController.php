<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Journals\Modules\Hobbies;

use App\Actions\LogHobbies;
use App\Helpers\TextSanitizer;
use App\Http\Controllers\Controller;
use App\Http\Resources\JournalEntryResource;
use App\Models\ModuleHobbies;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class HobbiesController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $entry = $request->attributes->get('journal_entry');

        $validated = $request->validate([
            'did_hobbies' => ['nullable', 'string', 'in:yes,no'],
            'hobby_types' => ['nullable', 'array'],
            'hobby_types.*' => ['string', Rule::in(ModuleHobbies::HOBBY_TYPES)],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'enjoyment' => ['nullable', 'string', Rule::in(ModuleHobbies::ENJOYMENT_VALUES)],
        ]);

        $entry = new LogHobbies(
            user: Auth::user(),
            entry: $entry,
            didHobbies: array_key_exists('did_hobbies', $validated) && $validated['did_hobbies'] !== null
                ? TextSanitizer::plainText($validated['did_hobbies'])
                : null,
            hobbyTypes: array_key_exists('hobby_types', $validated) && is_array($validated['hobby_types'])
                ? array_map(TextSanitizer::plainText(...), $validated['hobby_types'])
                : null,
            durationMinutes: array_key_exists('duration_minutes', $validated) && $validated['duration_minutes'] !== null
                ? (int) $validated['duration_minutes']
                : null,
            enjoyment: array_key_exists('enjoyment', $validated) && $validated['enjoyment'] !== null
                ? TextSanitizer::plainText($validated['enjoyment'])
                : null,
        )->execute();

        return response()->json([
            'data' => new JournalEntryResource($entry),
        ], 200);
    }
}
