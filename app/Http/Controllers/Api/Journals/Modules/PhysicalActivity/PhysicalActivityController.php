<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Journals\Modules\PhysicalActivity;

use App\Actions\LogPhysicalActivity;
use App\Helpers\TextSanitizer;
use App\Http\Controllers\Controller;
use App\Http\Resources\JournalEntryResource;
use App\Models\ModulePhysicalActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class PhysicalActivityController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $entry = $request->attributes->get('journal_entry');

        $validated = $request->validate([
            'has_done_physical_activity' => ['nullable', 'string', 'max:255', 'in:yes,no'],
            'activity_type' => ['nullable', 'string', 'max:255', Rule::in(ModulePhysicalActivity::ACTIVITY_TYPES)],
            'activity_types' => ['nullable', 'array'],
            'activity_types.*' => ['string', 'max:255', Rule::in(ModulePhysicalActivity::ACTIVITY_TYPES)],
            'activity_intensity' => [
                'nullable',
                'string',
                'max:255',
                Rule::in(ModulePhysicalActivity::ACTIVITY_INTENSITIES),
            ],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
        ]);

        $entry = new LogPhysicalActivity(
            user: Auth::user(),
            entry: $entry,
            hasDonePhysicalActivity: array_key_exists('has_done_physical_activity', $validated)
                ? TextSanitizer::nullablePlainText($validated['has_done_physical_activity'])
                : null,
            activityType: array_key_exists('activity_type', $validated)
                ? TextSanitizer::nullablePlainText($validated['activity_type'])
                : null,
            activityIntensity: array_key_exists('activity_intensity', $validated)
                ? TextSanitizer::nullablePlainText($validated['activity_intensity'])
                : null,
            activityTypes: array_key_exists('activity_types', $validated) && is_array($validated['activity_types'])
                ? array_map(TextSanitizer::plainText(...), $validated['activity_types'])
                : null,
            durationMinutes: array_key_exists('duration_minutes', $validated) && $validated['duration_minutes'] !== null
                ? (int) $validated['duration_minutes']
                : null,
        )->execute();

        return response()->json([
            'data' => new JournalEntryResource($entry),
        ], 200);
    }
}
