<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Journals\Modules\Sleep;

use App\Actions\LogSleep;
use App\Helpers\TextSanitizer;
use App\Http\Controllers\Controller;
use App\Http\Resources\JournalEntryResource;
use App\Models\ModuleSleep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

final class SleepController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $journalEntry = $request->attributes->get('journal_entry');
        $validated = $request->validate([
            'bedtime' => ['nullable', 'date_format:H:i', 'required_without_all:wake_up_time,sleep_quality,awakenings,nap_minutes'],
            'wake_up_time' => ['nullable', 'date_format:H:i', 'required_without_all:bedtime,sleep_quality,awakenings,nap_minutes'],
            'sleep_quality' => ['nullable', 'string', 'max:255', Rule::in(ModuleSleep::SLEEP_QUALITIES), 'required_without_all:bedtime,wake_up_time,awakenings,nap_minutes'],
            'awakenings' => ['nullable', 'string', 'max:255', Rule::in(ModuleSleep::AWAKENINGS_VALUES), 'required_without_all:bedtime,wake_up_time,sleep_quality,nap_minutes'],
            'nap_minutes' => ['nullable', 'integer', 'min:0', 'max:1440', 'required_without_all:bedtime,wake_up_time,sleep_quality,awakenings'],
        ]);

        $entry = new LogSleep(
            user: Auth::user(),
            entry: $journalEntry,
            bedtime: array_key_exists('bedtime', $validated)
                ? TextSanitizer::nullablePlainText($validated['bedtime'])
                : null,
            wakeUpTime: array_key_exists('wake_up_time', $validated)
                ? TextSanitizer::nullablePlainText($validated['wake_up_time'])
                : null,
            sleepQuality: array_key_exists('sleep_quality', $validated)
                ? TextSanitizer::nullablePlainText($validated['sleep_quality'])
                : null,
            awakenings: array_key_exists('awakenings', $validated)
                ? TextSanitizer::nullablePlainText($validated['awakenings'])
                : null,
            napMinutes: array_key_exists('nap_minutes', $validated) && $validated['nap_minutes'] !== null
                ? (int) $validated['nap_minutes']
                : null,
        )->execute();

        return new JournalEntryResource($entry)
            ->response()
            ->setStatusCode(200);
    }
}
