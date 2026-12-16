<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals\Modules\Sleep;

use App\Actions\LogSleep;
use App\Helpers\TextSanitizer;
use App\Http\Controllers\Controller;
use App\Models\ModuleSleep;
use App\View\Presenters\SleepModulePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class SleepController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $journalEntry = $request->attributes->get('journal_entry');

        if ($request->has('bedtime') && is_string($request->input('bedtime'))) {
            $request->merge(['bedtime' => TextSanitizer::plainText($request->input('bedtime'))]);
        }
        if ($request->has('wake_up_time') && is_string($request->input('wake_up_time'))) {
            $request->merge(['wake_up_time' => TextSanitizer::plainText($request->input('wake_up_time'))]);
        }

        $validated = $request->validate([
            'bedtime' => ['nullable', 'date_format:H:i', 'required_without_all:wake_up_time,sleep_quality,awakenings,nap_minutes'],
            'wake_up_time' => ['nullable', 'date_format:H:i', 'required_without_all:bedtime,sleep_quality,awakenings,nap_minutes'],
            'sleep_quality' => ['nullable', 'string', 'max:255', Rule::in(ModuleSleep::SLEEP_QUALITIES), 'required_without_all:bedtime,wake_up_time,awakenings,nap_minutes'],
            'awakenings' => ['nullable', 'string', 'max:255', Rule::in(ModuleSleep::AWAKENINGS_VALUES), 'required_without_all:bedtime,wake_up_time,sleep_quality,nap_minutes'],
            'nap_minutes' => ['nullable', 'integer', 'min:0', 'max:1440', 'required_without_all:bedtime,wake_up_time,sleep_quality,awakenings'],
        ]);

        new LogSleep(
            user: Auth::user(),
            entry: $journalEntry,
            bedtime: $validated['bedtime'] ?? null,
            wakeUpTime: $validated['wake_up_time'] ?? null,
            sleepQuality: isset($validated['sleep_quality'])
                ? TextSanitizer::plainText($validated['sleep_quality'])
                : null,
            awakenings: isset($validated['awakenings'])
                ? TextSanitizer::plainText($validated['awakenings'])
                : null,
            napMinutes: array_key_exists('nap_minutes', $validated) && $validated['nap_minutes'] !== null
                ? (int) $validated['nap_minutes']
                : null,
        )->execute();

        return to_route('journal.entry.edit', [
            'slug' => $journalEntry->journal->slug,
            'year' => $journalEntry->year,
            'month' => $journalEntry->month,
            'day' => $journalEntry->day,
        ])->with('status', __('Changes saved'));
    }

    public function show(Request $request): View
    {
        $journalEntry = $request->attributes->get('journal_entry');
        $bedtime = $request->route()->parameter('bedtime');
        $wake_up_time = $request->route()->parameter('wake_up_time');

        $request->merge([
            'bedtime' => $bedtime,
            'wake_up_time' => $wake_up_time,
        ]);

        $validated = $request->validate([
            'bedtime' => [
                'required',
                'regex:/^([01][0-9]|2[0-3]):[0-5][0-9]$/',
            ],
            'wake_up_time' => [
                'required',
                'regex:/^([01][0-9]|2[0-3]):[0-5][0-9]$/',
            ],
        ]);

        $module = new SleepModulePresenter($journalEntry)->build(
            bedtime: $validated['bedtime'],
            wake_up_time: $validated['wake_up_time'],
            skipShift: true,
        );

        return view('app.journal.entry.partials.sleep', [
            'module' => $module,
        ]);
    }
}
