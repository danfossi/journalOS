<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals\Modules\PhysicalActivity;

use App\Actions\LogPhysicalActivity;
use App\Helpers\TextSanitizer;
use App\Http\Controllers\Controller;
use App\Models\ModulePhysicalActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class PhysicalActivityController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $entry = $request->attributes->get('journal_entry');

        $validated = $request->validate([
            'has_done_physical_activity' => [
                'nullable',
                'string',
                'max:255',
                'in:yes,no',
                'required_without_all:activity_type,activity_types,activity_types_submitted,activity_intensity,duration_minutes',
            ],
            'activity_type' => [
                'nullable',
                'string',
                'max:255',
                Rule::in(ModulePhysicalActivity::ACTIVITY_TYPES),
                'required_without_all:has_done_physical_activity,activity_types,activity_types_submitted,activity_intensity,duration_minutes',
            ],
            'activity_types_submitted' => ['nullable', 'boolean'],
            'activity_types' => [
                'nullable',
                'array',
            ],
            'activity_types.*' => [
                'string',
                'max:255',
                Rule::in(ModulePhysicalActivity::ACTIVITY_TYPES),
            ],
            'activity_intensity' => [
                'nullable',
                'string',
                'max:255',
                Rule::in(ModulePhysicalActivity::ACTIVITY_INTENSITIES),
                'required_without_all:has_done_physical_activity,activity_type,activity_types,activity_types_submitted,duration_minutes',
            ],
            'duration_minutes' => [
                'nullable',
                'integer',
                'min:0',
                'max:1440',
                'required_without_all:has_done_physical_activity,activity_type,activity_types,activity_types_submitted,activity_intensity',
            ],
        ]);

        $activityTypes = null;
        if (array_key_exists('activity_types', $validated) && is_array($validated['activity_types'])) {
            $activityTypes = array_map(TextSanitizer::plainText(...), $validated['activity_types']);
        } elseif (!empty($validated['activity_types_submitted'])) {
            $activityTypes = [];
        }

        new LogPhysicalActivity(
            user: Auth::user(),
            entry: $entry,
            hasDonePhysicalActivity: array_key_exists('has_done_physical_activity', $validated) && $validated['has_done_physical_activity'] !== null
                ? TextSanitizer::plainText($validated['has_done_physical_activity'])
                : null,
            activityType: array_key_exists('activity_type', $validated) && $validated['activity_type'] !== null
                ? TextSanitizer::plainText($validated['activity_type'])
                : null,
            activityIntensity: array_key_exists('activity_intensity', $validated) && $validated['activity_intensity'] !== null
                ? TextSanitizer::plainText($validated['activity_intensity'])
                : null,
            activityTypes: $activityTypes,
            durationMinutes: array_key_exists('duration_minutes', $validated) && $validated['duration_minutes'] !== null
                ? (int) $validated['duration_minutes']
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
