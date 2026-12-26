<?php
/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\IntelligenceScenario> $scenarios
 * @var array<string, mixed>|null $comparison
 * @var array<int, int> $selectedCompareIds
 */
$scenarioLabels = [
    'habit_or_workout_frequency' => __('Workout / Habit Frequency'),
    'sleep_schedule' => __('Sleep Schedule Shift'),
    'work_schedule_load' => __('Workload Cap'),
    'recurring_expenses_reduction' => __('Recurring Expense Reduction'),
    'education_or_project_time' => __('Education / Project Time'),
    'social_activity_shift' => __('Social Activity Shift'),
    'goal_time_reallocation' => __('Goal Time Reallocation'),
    'lifestyle_composite' => __('Composite Lifestyle Shift'),
];
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Life Simulations') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-3">
      <div class="space-y-1">
        <a href="{{ route('journal.owner-intelligence.index', ['slug' => $journal->slug]) }}" class="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">
          ← {{ __('Back to Owner Intelligence') }}
        </a>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Life Simulations & What-If Engine') }}</h1>
        <p class="max-w-2xl text-xs text-gray-500 dark:text-gray-400">
          {{ __('Persisted, auditable hypothetical scenarios grounded in your historical baselines. Always inspect sample size, assumptions, and uncertainty bounds before acting.') }}
        </p>
      </div>
    </div>

    <div class="rounded-lg border border-amber-200 bg-amber-50/70 px-4 py-2.5 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
      {{ __('Hypothetical simulations are exploratory projections based on historical associations, not causal guarantees, medical diagnoses, or financial advice.') }}
    </div>

    <!-- Run & Persist New Scenario -->
    <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Run & Save New Scenario') }}</h2>
      <form method="POST" action="{{ route('journal.owner-intelligence.simulations.run', ['slug' => $journal->slug]) }}" class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-3">
        @csrf
        <div>
          <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">{{ __('Scenario Type') }}</label>
          <select name="scenario_type" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            @foreach ($scenarioLabels as $val => $lbl)
              <option value="{{ $val }}">{{ $lbl }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">{{ __('Simulation Method') }}</label>
          <select name="simulation_method" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="statistical_model">{{ __('Statistical Model') }}</option>
            <option value="monte_carlo">{{ __('Monte Carlo (200 iterations)') }}</option>
            <option value="historical_analogue">{{ __('Historical Analogue') }}</option>
            <option value="scenario_analysis">{{ __('Scenario Analysis') }}</option>
          </select>
        </div>
        <div>
          <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">{{ __('Custom Title (optional)') }}</label>
          <input type="text" name="title" maxlength="255" placeholder="{{ __('e.g. 4 workouts/week Q1 plan') }}" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">{{ __('Horizon (weeks)') }}</label>
          <input type="number" name="horizon_weeks" value="12" min="1" max="520" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">{{ __('Target days/week (workout / social)') }}</label>
          <input type="number" name="target_days_per_week" value="4" min="0" max="7" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">{{ __('Target sleep hours / Max heavy workdays') }}</label>
          <div class="mt-1 grid grid-cols-2 gap-2">
            <input type="number" step="0.5" name="target_sleep_hours" value="7.5" min="4.5" max="10" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
            <input type="number" name="max_heavy_days_per_week" value="1" min="0" max="7" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
          </div>
        </div>
        <div>
          <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">{{ __('Hours/week (project / goals)') }}</label>
          <input type="number" step="0.5" name="hours_per_week" value="6" min="1" max="35" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="block text-[11px] font-medium text-gray-600 dark:text-gray-400">{{ __('Expense reduction %') }}</label>
          <input type="number" name="reduction_percent" value="20" min="5" max="80" class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div class="flex items-end">
          <button type="submit" class="w-full cursor-pointer rounded-lg bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
            {{ __('Run & Save Scenario') }}
          </button>
        </div>
      </form>
    </section>

    <!-- Side-by-Side Comparison Matrix -->
    @if ($comparison && !empty($comparison['scenarios']))
      <section class="rounded-xl border border-indigo-200 bg-white p-5 shadow-xs dark:border-indigo-900 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Side-by-Side Scenario Comparison') }}</h2>
          <a href="{{ route('journal.owner-intelligence.simulations', ['slug' => $journal->slug]) }}" class="text-xs text-gray-500 hover:underline">{{ __('Clear Comparison') }}</a>
        </div>
        <div class="mt-3 overflow-x-auto">
          <table class="w-full min-w-[640px] border-collapse text-left text-xs">
            <thead>
              <tr class="border-b border-gray-200 text-[11px] uppercase text-gray-500 dark:border-gray-700">
                <th class="py-2 pr-3">{{ __('Scenario') }}</th>
                <th class="py-2 pr-3">{{ __('Method') }}</th>
                <th class="py-2 pr-3">{{ __('Horizon') }}</th>
                <th class="py-2 pr-3">{{ __('Primary Delta') }}</th>
                <th class="py-2 pr-3">{{ __('Uncertainty') }}</th>
                <th class="py-2 pr-3">{{ __('Sample') }}</th>
                <th class="py-2">{{ __('Key Trade-offs') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
              @foreach ($comparison['scenarios'] as $cmp)
                <tr>
                  <td class="py-2.5 pr-3 font-medium text-gray-900 dark:text-gray-100">{{ $cmp['title'] }}</td>
                  <td class="py-2.5 pr-3 font-mono text-[11px]">{{ __($cmp['simulation_method']) }}</td>
                  <td class="py-2.5 pr-3">{{ $cmp['horizon_weeks'] }}w</td>
                  <td class="py-2.5 pr-3 font-mono">
                    @if ($cmp['primary_outcome']['central'] !== null)
                      {{ number_format((float) $cmp['primary_outcome']['central'], 3) }}
                    @else
                      —
                    @endif
                  </td>
                  <td class="py-2.5 pr-3">
                    <span class="rounded px-1.5 py-0.5 font-mono text-[10px] {{ str_starts_with($cmp['uncertainty_level'], 'high') ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200' }}">
                      {{ __($cmp['uncertainty_level']) }}
                    </span>
                  </td>
                  <td class="py-2.5 pr-3 font-mono">n={{ $cmp['sample_size'] }}</td>
                  <td class="py-2.5 text-[11px] text-gray-600 dark:text-gray-300">
                    {{ implode(' · ', (array) ($cmp['risks_and_tradeoffs'] ?? [])) ?: '—' }}
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </section>
    @endif

    <!-- Saved Scenarios History -->
    <section class="space-y-3">
      <form method="GET" action="{{ route('journal.owner-intelligence.simulations', ['slug' => $journal->slug]) }}" class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Saved Scenarios') }} ({{ $scenarios->count() }})</h2>
          @if ($scenarios->count() >= 2)
            <button type="submit" class="cursor-pointer rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
              {{ __('Compare Selected') }}
            </button>
          @endif
        </div>

        @forelse ($scenarios as $scenario)
          <article class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div class="flex items-start gap-2.5">
                <input type="checkbox" name="compare[]" value="{{ $scenario->id }}" {{ in_array($scenario->id, $selectedCompareIds, true) ? 'checked' : '' }} class="mt-1 rounded border-gray-300 text-indigo-600" />
                <div>
                  <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $scenario->title }}</h3>
                  <p class="text-[11px] text-gray-500 dark:text-gray-400">
                    <span class="font-mono">{{ $scenarioLabels[$scenario->scenario_type] ?? $scenario->scenario_type }}</span>
                    · {{ __('Method') }}: <span class="font-mono">{{ __($scenario->simulation_method) }}</span>
                    · {{ $scenario->horizon_weeks }} {{ __('weeks') }}
                    · {{ __('Sample') }}: n={{ (int) ($scenario->uncertainty_bounds['sample_size'] ?? 0) }}
                    @if ($scenario->baseline_from && $scenario->baseline_to)
                      · {{ __('Baseline') }}: {{ $scenario->baseline_from->format('Y-m-d') }} → {{ $scenario->baseline_to->format('Y-m-d') }}
                    @endif
                  </p>
                </div>
              </div>
              <span class="rounded-full px-2 py-0.5 font-mono text-[10px] font-semibold {{ str_starts_with((string) ($scenario->uncertainty_bounds['level'] ?? ''), 'high') ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200' : 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-200' }}">
                {{ __((string) ($scenario->uncertainty_bounds['level'] ?? 'high_low_sample')) }}
              </span>
            </div>

            <div class="mt-3 grid grid-cols-1 gap-3 md:grid-cols-3">
              <div class="rounded-lg bg-gray-50 p-2.5 text-[11px] dark:bg-gray-950/60">
                <p class="font-semibold uppercase text-gray-500">{{ __('Expected Outcomes') }}</p>
                <pre class="mt-1 overflow-x-auto whitespace-pre-wrap font-mono text-[10px] text-gray-700 dark:text-gray-300">{{ json_encode($scenario->expected_outcomes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
              </div>
              <div class="rounded-lg bg-sky-50/60 p-2.5 text-[11px] dark:bg-sky-950/20">
                <p class="font-semibold uppercase text-sky-700 dark:text-sky-400">{{ __('Assumptions & Constraints') }}</p>
                <ul class="mt-1 space-y-0.5 text-gray-700 dark:text-gray-300">
                  @foreach ((array) $scenario->assumptions as $a)
                    <li>• {{ $a }}</li>
                  @endforeach
                  @foreach ((array) ($scenario->constraints ?? []) as $c)
                    <li class="text-amber-700 dark:text-amber-300">• {{ $c }}</li>
                  @endforeach
                </ul>
              </div>
              <div class="rounded-lg bg-rose-50/50 p-2.5 text-[11px] dark:bg-rose-950/20">
                <p class="font-semibold uppercase text-rose-700 dark:text-rose-400">{{ __('Risks & Trade-offs') }}</p>
                <ul class="mt-1 space-y-0.5 text-gray-700 dark:text-gray-300">
                  @foreach ((array) ($scenario->risks_and_tradeoffs ?? []) as $r)
                    <li>• {{ $r }}</li>
                  @endforeach
                </ul>
                @if (isset($scenario->uncertainty_bounds['p10'], $scenario->uncertainty_bounds['p50'], $scenario->uncertainty_bounds['p90']))
                  <p class="mt-2 font-mono text-[10px] text-gray-600 dark:text-gray-400">
                    MC p10={{ $scenario->uncertainty_bounds['p10'] }} · p50={{ $scenario->uncertainty_bounds['p50'] }} · p90={{ $scenario->uncertainty_bounds['p90'] }}
                  </p>
                @endif
              </div>
            </div>

            <div class="mt-3 flex items-center justify-end">
              <button
                type="submit"
                form="delete-scenario-{{ $scenario->id }}"
                onclick="return confirm('{{ __('Delete this saved scenario?') }}');"
                class="cursor-pointer rounded-md border border-rose-200 bg-rose-50 px-2.5 py-1 text-[11px] font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300"
              >
                {{ __('Delete') }}
              </button>
            </div>
          </article>
        @empty
          <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-xs text-gray-500 dark:border-gray-700 dark:bg-gray-900">
            {{ __('No saved scenarios yet. Run a scenario above to persist baseline comparisons and uncertainty bounds.') }}
          </div>
        @endforelse
      </form>

      @foreach ($scenarios as $scenario)
        <form id="delete-scenario-{{ $scenario->id }}" method="POST" action="{{ route('journal.owner-intelligence.simulations.destroy', ['slug' => $journal->slug, 'scenario' => $scenario->id]) }}" class="hidden">
          @csrf
          @method('DELETE')
        </form>
      @endforeach
    </section>
  </div>
</x-app-layout>
