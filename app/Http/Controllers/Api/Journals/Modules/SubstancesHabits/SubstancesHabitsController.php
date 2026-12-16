<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Journals\Modules\SubstancesHabits;

use App\Actions\LogSubstancesHabits;
use App\Helpers\TextSanitizer;
use App\Http\Controllers\Controller;
use App\Http\Resources\JournalEntryResource;
use App\Models\ModuleSubstancesHabits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class SubstancesHabitsController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $entry = $request->attributes->get('journal_entry');

        $rules = [
            'alcohol' => ['nullable', 'string', Rule::in(ModuleSubstancesHabits::ALCOHOL_VALUES)],
            'caffeine_cups' => ['nullable', 'integer', 'min:0', 'max:50'],
            'nicotine' => ['nullable', 'string', Rule::in(ModuleSubstancesHabits::NICOTINE_VALUES)],
            'drugs' => ['nullable', 'string', Rule::in(ModuleSubstancesHabits::DRUGS_VALUES)],
        ];

        if (is_array($request->input('medications_supplements'))) {
            $rules['medications_supplements'] = ['nullable', 'array', 'max:30'];
            $rules['medications_supplements.*'] = ['string', 'max:100'];
        } else {
            $rules['medications_supplements'] = ['nullable', 'string', 'max:1000'];
        }

        $validated = $request->validate($rules);

        $entry = new LogSubstancesHabits(
            user: Auth::user(),
            entry: $entry,
            alcohol: array_key_exists('alcohol', $validated) && $validated['alcohol'] !== null
                ? TextSanitizer::plainText($validated['alcohol'])
                : null,
            caffeineCups: array_key_exists('caffeine_cups', $validated) && $validated['caffeine_cups'] !== null
                ? (int) $validated['caffeine_cups']
                : null,
            nicotine: array_key_exists('nicotine', $validated) && $validated['nicotine'] !== null
                ? TextSanitizer::plainText($validated['nicotine'])
                : null,
            medicationsSupplements: $validated['medications_supplements'] ?? null,
            drugs: array_key_exists('drugs', $validated) && $validated['drugs'] !== null
                ? TextSanitizer::plainText($validated['drugs'])
                : null,
        )->execute();

        return response()->json([
            'data' => new JournalEntryResource($entry),
        ], 200);
    }
}
