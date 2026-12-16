<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals\Modules\SubstancesHabits;

use App\Actions\LogSubstancesHabits;
use App\Helpers\TextSanitizer;
use App\Http\Controllers\Controller;
use App\Models\ModuleSubstancesHabits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class SubstancesHabitsController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $entry = $request->attributes->get('journal_entry');

        $validated = $request->validate([
            'alcohol' => [
                'nullable',
                'string',
                'max:255',
                Rule::in(ModuleSubstancesHabits::ALCOHOL_VALUES),
                'required_without_all:caffeine_cups,nicotine,medications_supplements,medications_supplements_submitted,drugs',
            ],
            'caffeine_cups' => [
                'nullable',
                'integer',
                'min:0',
                'max:50',
                'required_without_all:alcohol,nicotine,medications_supplements,medications_supplements_submitted,drugs',
            ],
            'nicotine' => [
                'nullable',
                'string',
                'max:255',
                Rule::in(ModuleSubstancesHabits::NICOTINE_VALUES),
                'required_without_all:alcohol,caffeine_cups,medications_supplements,medications_supplements_submitted,drugs',
            ],
            'medications_supplements_submitted' => ['nullable', 'boolean'],
            'medications_supplements' => ['nullable', 'string', 'max:1000'],
            'drugs' => [
                'nullable',
                'string',
                'max:255',
                Rule::in(ModuleSubstancesHabits::DRUGS_VALUES),
                'required_without_all:alcohol,caffeine_cups,nicotine,medications_supplements,medications_supplements_submitted',
            ],
        ]);

        $meds = null;
        $clearMeds = false;
        if (!empty($validated['medications_supplements_submitted'])) {
            $rawMeds = $validated['medications_supplements'] ?? '';
            if (mb_trim((string) $rawMeds) === '') {
                $clearMeds = true;
            } else {
                $meds = (string) $rawMeds;
            }
        } elseif (array_key_exists('medications_supplements', $validated) && $validated['medications_supplements'] !== null) {
            $meds = (string) $validated['medications_supplements'];
        }

        new LogSubstancesHabits(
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
            medicationsSupplements: $meds,
            drugs: array_key_exists('drugs', $validated) && $validated['drugs'] !== null
                ? TextSanitizer::plainText($validated['drugs'])
                : null,
            clearMedicationsSupplements: $clearMeds,
        )->execute();

        return to_route('journal.entry.edit', [
            'slug' => $entry->journal->slug,
            'year' => $entry->year,
            'month' => $entry->month,
            'day' => $entry->day,
        ])->with('status', __('Changes saved'));
    }
}
