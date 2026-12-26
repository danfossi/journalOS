<?php
/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $dossier
 */
$person = $dossier['person'];
$summary = $dossier['summary'];
$bio = $dossier['biographical'];
$psy = $dossier['psychological'];
$pb = $psy['interaction_playbook'];
$mined = $dossier['mined_signals'];
$completeness = $dossier['completeness'];
$phases = $dossier['relationship_phases'];
$infMatrix = $dossier['external_influence_matrix'];
$dynamics = $dossier['dynamics'];
$context = $dossier['context'];
$det = $dossier['deterministic_profile'];
$aiProfile = $dossier['ai_profile'];
$hf = $dossier['history_filters'];
$pag = $dossier['pagination'];
$promptJson = json_encode($dossier['llm_prompt'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
$maxYearDays = $phases !== [] ? max(array_column($phases, 'days_count')) : 1;
$monthLabels = [1 => 'Gen', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mag', 6 => 'Giu', 7 => 'Lug', 8 => 'Ago', 9 => 'Set', 10 => 'Ott', 11 => 'Nov', 12 => 'Dic'];

$buildHistoryUrl = static function (array $overrides = []) use ($journal, $person, $hf): string {
    $params = array_merge([
        'slug' => $journal->slug,
        'person' => $person->id,
        'year' => $hf['year'],
        'month' => $hf['month'],
        'from' => $hf['from'] !== '' ? $hf['from'] : null,
        'to' => $hf['to'] !== '' ? $hf['to'] : null,
        'q' => $hf['q'] !== '' ? $hf['q'] : null,
        'kind' => $hf['kind'] !== 'all' ? $hf['kind'] : null,
        'sort' => $hf['sort'] !== 'newest' ? $hf['sort'] : null,
        'per_page' => $hf['per_page'] !== 30 ? $hf['per_page'] : null,
    ], $overrides);

    return route('journal.people.show', array_filter($params, static fn (mixed $v): bool => $v !== null && $v !== '')) . '#history-explorer';
};

$wvaTextarea = implode("\n", array_map(static function (array $item): string {
    $prefix = !empty($item['date']) ? $item['date'] . ' | ' : '';

    return $prefix . ($item['stated'] ?? '') . (($item['action'] ?? '') !== '' ? ' => ' . $item['action'] : '');
}, $psy['words_vs_actions'] ?? []));

$infTextarea = implode("\n", array_map(static fn (array $item): string => ($item['person'] ?? '') . ' | ' . ($item['relation'] ?? '') . ' | ' . ($item['effect'] ?? ''), $psy['external_influences'] ?? []));
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ $person->name }} — {{ __('People Intelligence') }}
  </x-slot>

  <div
    class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6"
    x-data="{
      copied: false,
      editOpen: false,
      promptText: {{ $promptJson }},
      async copyPrompt() {
        try {
          await navigator.clipboard.writeText(this.promptText);
          this.copied = true;
          setTimeout(() => this.copied = false, 2200);
        } catch (e) {}
      }
    }"
  >
    <!-- Header -->
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <a href="{{ route('journal.people.index', ['slug' => $journal->slug]) }}" class="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">&larr; {{ __('Back to People Intelligence') }}</a>
        <div class="mt-1 flex flex-wrap items-center gap-2.5">
          <h1 class="text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ $person->name }}</h1>
          <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200">{{ $dossier['role'] }}</span>
          <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-[11px] font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ __('Completeness') }}: {{ $completeness['percent'] }}%</span>
        </div>
        @if ($dossier['aliases'] !== [] || $bio['relationship_duration_summary'] !== '')
          <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            @if ($bio['relationship_duration_summary'] !== '')
              <span>{{ $bio['relationship_duration_summary'] }}</span>
            @endif
            @if ($dossier['aliases'] !== [])
              <span class="{{ $bio['relationship_duration_summary'] !== '' ? 'ml-2' : '' }}">{{ __('Aliases:') }} {{ implode(', ', $dossier['aliases']) }}</span>
            @endif
          </p>
        @endif
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button type="button" @click="editOpen = !editOpen" class="cursor-pointer rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-800 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
          <span x-show="!editOpen">{{ __('Edit Biographical & Psychological Dossier') }}</span>
          <span x-show="editOpen" x-cloak>{{ __('Hide Dossier Editor') }}</span>
        </button>

        <button type="button" @click="copyPrompt()" class="cursor-pointer rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
          <span x-show="!copied">{{ __('Copy LLM Dossier Prompt') }}</span>
          <span x-show="copied" x-cloak class="text-emerald-600 dark:text-emerald-400">{{ __('Prompt Copied!') }}</span>
        </button>

        <form method="POST" action="{{ route('journal.people.analyze', ['slug' => $journal->slug, 'person' => $person->id]) }}">
          @csrf
          <button type="submit" class="cursor-pointer rounded-lg bg-violet-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-violet-500">
            {{ $aiProfile !== null ? __('Refresh AI Psychological Profile') : __('Generate AI Psychological Profile') }}
          </button>
        </form>

        <form method="POST" action="{{ route('journal.people.destroy', ['slug' => $journal->slug, 'person' => $person->id]) }}" onsubmit="return confirm('{{ __('Delete this contact and all its graph links?') }}');">
          @csrf
          @method('DELETE')
          <button type="submit" class="cursor-pointer rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300 dark:hover:bg-rose-900/50">
            {{ __('Delete Contact') }}
          </button>
        </form>
      </div>
    </div>

    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">{{ session('status') }}</div>
    @endif
    @if (session('error'))
      <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200">{{ session('error') }}</div>
    @endif

    <!-- Accurate Multi-Source KPI Strip -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('Documented Days') }}</p>
        <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-gray-100">{{ number_format($summary['documented_days_count'], 0, ',', '.') }}</p>
        <p class="text-[10px] text-gray-400">{{ $summary['notes_count'] }} {{ __('with notes') }}@if ($summary['unlinked_mentions_recovered'] > 0) (+{{ $summary['unlinked_mentions_recovered'] }} text)@endif</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('Total Interactions') }}</p>
        <p class="mt-1 text-xl font-semibold text-indigo-600 dark:text-indigo-400">{{ number_format($summary['total_interactions'], 0, ',', '.') }}</p>
        <p class="text-[10px] text-gray-400">{{ __('Days + Events + Comms') }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('Life Events') }}</p>
        <p class="mt-1 text-xl font-semibold text-amber-600 dark:text-amber-400">{{ $summary['life_events_count'] }}</p>
        <p class="text-[10px] text-gray-400">{{ $summary['direct_comms_count'] }} {{ __('direct logs') }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('Mood vs Baseline') }}</p>
        <p class="mt-1 text-xl font-semibold {{ ($summary['mood_delta'] ?? 0) >= 0.2 ? 'text-emerald-600 dark:text-emerald-400' : (($summary['mood_delta'] ?? 0) <= -0.2 ? 'text-rose-600 dark:text-rose-400' : 'text-gray-900 dark:text-gray-100') }}">
          {{ $summary['mood_delta'] !== null ? sprintf('%+.2f', $summary['mood_delta']) : '—' }}
        </p>
        <p class="text-[10px] text-gray-400">n={{ $summary['mood_sample_size'] }} ({{ $summary['avg_mood'] ?? '—' }} vs {{ $summary['baseline_mood'] ?? '—' }})</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('Tone Signals') }}</p>
        <p class="mt-1 text-sm font-semibold">
          <span class="text-emerald-600 dark:text-emerald-400">+{{ $summary['positive_hits'] }}</span>
          <span class="mx-1 text-gray-300">/</span>
          <span class="text-rose-600 dark:text-rose-400">{{ $summary['conflict_hits'] }}</span>
        </p>
        <p class="text-[10px] text-gray-400">{{ __('Positive vs Friction') }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('Time Span') }}</p>
        <p class="mt-1 font-mono text-xs font-semibold text-gray-800 dark:text-gray-200">{{ $summary['first_seen'] ?? '—' }}</p>
        <p class="font-mono text-xs text-gray-500">&rarr; {{ $summary['last_seen'] ?? '—' }} ({{ $summary['years_span'] }}y)</p>
      </div>
    </div>

    <!-- Collapsible Biographical & 6-Dimension Psychological Editor -->
    <form x-cloak x-show="editOpen" method="POST" action="{{ route('journal.people.profile.update', ['slug' => $journal->slug, 'person' => $person->id]) }}" class="space-y-4 rounded-xl border border-indigo-200 bg-white p-5 shadow-xs dark:border-indigo-900 dark:bg-gray-900">
      @csrf
      @method('PUT')
      <h2 class="text-sm font-semibold text-indigo-900 dark:text-indigo-200">{{ __('Edit Complete Biographical & Psychological Dossier') }}</h2>

      <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Relationship Role') }}</label>
          <input type="text" name="relationship_role" value="{{ $bio['relationship_role'] }}" placeholder="{{ $dossier['role'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Status') }}</label>
          <select name="relationship_status" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
            <option value="">{{ __('Auto / Unspecified') }}</option>
            @foreach (\App\Services\Intelligence\PeopleIntelligenceService::RELATIONSHIP_STATUSES as $st)
              <option value="{{ $st }}" @selected($bio['relationship_status'] === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Relationship Duration / Era') }}</label>
          <input type="text" name="relationship_duration_summary" value="{{ $bio['relationship_duration_summary'] }}" placeholder="es. Partner 2022–2026 (4 anni)" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Aliases / Nicknames (comma-separated)') }}</label>
          <input type="text" name="aliases_csv" value="{{ implode(', ', $dossier['aliases']) }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Birth Date / Age') }}</label>
          <input type="text" name="birth_date_or_age" value="{{ $bio['birth_date_or_age'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('City / Residence') }}</label>
          <input type="text" name="city_or_residence" value="{{ $bio['city_or_residence'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Occupation') }}</label>
          <input type="text" name="occupation" value="{{ $bio['occupation'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Spouse / Partner') }}</label>
          <input type="text" name="spouse_or_partner" value="{{ $bio['spouse_or_partner'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Children (comma-separated)') }}</label>
          <input type="text" name="children_csv" value="{{ implode(', ', $bio['children']) }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Parents (comma-separated)') }}</label>
          <input type="text" name="parents_csv" value="{{ implode(', ', $bio['parents']) }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Siblings / Relatives (comma-separated)') }}</label>
          <input type="text" name="siblings_csv" value="{{ implode(', ', $bio['siblings_and_relatives']) }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Pets (comma-separated)') }}</label>
          <input type="text" name="pets_csv" value="{{ implode(', ', $bio['pets']) }}" placeholder="es. Luna (cane)" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
      </div>

      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Writing & Communication Style (1 line per observation)') }}</label>
          <textarea name="writing_style_text" rows="3" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">{{ implode("\n", $psy['writing_and_communication_style']) }}</textarea>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Behavioral Patterns & Cycles (1 line per observation)') }}</label>
          <textarea name="behavioral_patterns_text" rows="3" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">{{ implode("\n", $psy['behavioral_patterns']) }}</textarea>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Words vs Actions (format: YYYY-MM-DD | stated => action)') }}</label>
          <textarea name="words_vs_actions_text" rows="3" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">{{ $wvaTextarea }}</textarea>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('External Influences (format: Person | relation | effect)') }}</label>
          <textarea name="external_influences_text" rows="3" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">{{ $infTextarea }}</textarea>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Values, Needs & Fears (1 line each)') }}</label>
          <textarea name="values_needs_fears_text" rows="2" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">{{ implode("\n", $psy['values_needs_fears']) }}</textarea>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div>
            <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">{{ __('Optimal Approach') }}</label>
            <textarea name="playbook_optimal_text" rows="2" class="w-full rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">{{ implode("\n", $pb['optimal_approach']) }}</textarea>
          </div>
          <div>
            <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">{{ __('Healthy Boundaries') }}</label>
            <textarea name="playbook_boundaries_text" rows="2" class="w-full rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">{{ implode("\n", $pb['healthy_boundaries']) }}</textarea>
          </div>
          <div>
            <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">{{ __('What Works') }}</label>
            <textarea name="playbook_works_text" rows="2" class="w-full rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">{{ implode("\n", $pb['what_works']) }}</textarea>
          </div>
          <div>
            <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">{{ __('Triggers to Avoid') }}</label>
            <textarea name="playbook_avoid_text" rows="2" class="w-full rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">{{ implode("\n", $pb['what_to_avoid']) }}</textarea>
          </div>
        </div>
      </div>

      <div class="flex justify-end gap-2">
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-4 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">{{ __('Save Complete Dossier') }}</button>
      </div>
    </form>

    <!-- Biographical & Family Card + Auto-Mined Clues -->
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Biographical Profile, Family Network & Pets') }}</h2>
        <span class="text-[11px] text-gray-500">{{ __('Missing fields') }}: {{ count($completeness['missing_fields']) }}</span>
      </div>

      <div class="mt-3 grid grid-cols-2 gap-3 text-xs sm:grid-cols-4">
        @foreach ([
          __('Spouse / Partner') => $bio['spouse_or_partner'],
          __('Children') => implode(', ', $bio['children']),
          __('Parents') => implode(', ', $bio['parents']),
          __('Siblings / Relatives') => implode(', ', $bio['siblings_and_relatives']),
          __('Pets') => implode(', ', $bio['pets']),
          __('Birth Date / Age') => $bio['birth_date_or_age'],
          __('Residence') => $bio['city_or_residence'],
          __('Occupation') => $bio['occupation'],
        ] as $label => $val)
          <div class="rounded-lg bg-gray-50 p-2.5 dark:bg-gray-950/70">
            <div class="text-[10px] font-medium uppercase text-gray-500">{{ $label }}</div>
            @if ($val !== '')
              <div class="mt-0.5 font-medium text-gray-900 dark:text-gray-100">{{ $val }}</div>
            @else
              <div class="mt-0.5 italic text-gray-400">{{ __('Not yet documented') }}</div>
            @endif
          </div>
        @endforeach
      </div>

      @if ($mined['related_entities_in_journal'] !== [] || $mined['family_and_pets_clues'] !== [])
        <div class="mt-4 space-y-2 border-t border-gray-100 pt-3 dark:border-gray-800">
          <p class="text-[11px] font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-300">{{ __('Auto-detected clues from your journal (verify & save above)') }}</p>
          @if ($mined['related_entities_in_journal'] !== [])
            <div class="flex flex-wrap gap-1.5">
              @foreach ($mined['related_entities_in_journal'] as $rel)
                <a href="{{ $rel['url'] }}" class="rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] text-amber-900 hover:bg-amber-100 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                  <strong>{{ $rel['name'] }}</strong> <span class="text-[10px] opacity-80">({{ $rel['hint'] }})</span>
                </a>
              @endforeach
            </div>
          @endif
          @if ($mined['family_and_pets_clues'] !== [])
            <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
              @foreach (array_slice($mined['family_and_pets_clues'], 0, 6) as $fc)
                <div class="rounded bg-gray-50 px-2.5 py-1.5 text-[11px] text-gray-700 dark:bg-gray-950/70 dark:text-gray-300">
                  <span class="font-mono text-[10px] font-semibold text-indigo-600 dark:text-indigo-400">{{ $fc['date'] }}</span>
                  <span class="mx-1 rounded bg-amber-100 px-1 text-[9px] font-semibold text-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ $fc['category'] }}</span>
                  {{ $fc['snippet'] }}
                </div>
              @endforeach
            </div>
          @endif
        </div>
      @endif
    </div>

    <!-- AI Deep Psychological Profile (if generated) -->
    @if ($aiProfile !== null)
      <div class="rounded-xl border border-violet-200 bg-violet-50/60 p-5 shadow-xs dark:border-violet-900 dark:bg-violet-950/30">
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
          <h2 class="text-sm font-semibold text-violet-900 dark:text-violet-200">{{ __('AI Psychological & Interaction Profile') }}</h2>
          <span class="font-mono text-[10px] text-violet-700 dark:text-violet-300">{{ $aiProfile['provider'] }} · {{ $aiProfile['model'] }} · n={{ $aiProfile['evidence_count'] }}</span>
        </div>
        <div class="prose prose-sm max-w-none whitespace-pre-line text-xs leading-relaxed text-gray-800 dark:prose-invert dark:text-gray-200">{{ $aiProfile['text'] }}</div>
      </div>
    @endif

    <!-- 6-Dimension Psychological & Behavioral Profile -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
      <!-- 1. Writing & Communication Style -->
      <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('1. Writing & Communication Style') }}</h2>
        <ul class="mt-2 space-y-1.5 text-xs text-gray-700 dark:text-gray-300">
          @foreach ($psy['writing_and_communication_style'] as $line)
            <li class="flex gap-2"><span class="text-sky-500">&bull;</span><span>{{ $line }}</span></li>
          @endforeach
          @foreach ($det['communication_style'] as $line)
            <li class="flex gap-2 text-gray-600 dark:text-gray-400"><span class="text-gray-400">&bull;</span><span>{{ $line }}</span></li>
          @endforeach
        </ul>
        @if ($mined['writing_style_clues'] !== [])
          <div class="mt-3 space-y-1 border-t border-gray-100 pt-2 dark:border-gray-800">
            <p class="text-[10px] font-semibold uppercase text-gray-500">{{ __('Detected communication cues in notes') }}</p>
            @foreach (array_slice($mined['writing_style_clues'], 0, 4) as $wc)
              <p class="text-[11px] text-gray-600 dark:text-gray-400"><span class="font-mono text-[10px] text-indigo-600 dark:text-indigo-400">{{ $wc['date'] }}</span> — {{ $wc['snippet'] }}</p>
            @endforeach
          </div>
        @endif
      </div>

      <!-- 2. Behavioral Patterns & Emotional Cycles -->
      <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('2. Behavioral Patterns & Values') }}</h2>
        <ul class="mt-2 space-y-1.5 text-xs text-gray-700 dark:text-gray-300">
          @foreach ($psy['behavioral_patterns'] as $line)
            <li class="flex gap-2"><span class="text-indigo-500">&bull;</span><span>{{ $line }}</span></li>
          @endforeach
          @foreach ($det['emotional_dynamics'] as $line)
            <li class="flex gap-2 text-gray-600 dark:text-gray-400"><span class="text-emerald-500">&bull;</span><span>{{ $line }}</span></li>
          @endforeach
        </ul>
        @if ($psy['values_needs_fears'] !== [])
          <div class="mt-3 border-t border-gray-100 pt-2 dark:border-gray-800">
            <p class="text-[10px] font-semibold uppercase text-gray-500">{{ __('Values, Needs & Fears') }}</p>
            <ul class="mt-1 space-y-1 text-xs text-gray-700 dark:text-gray-300">
              @foreach ($psy['values_needs_fears'] as $vnf)
                <li class="flex gap-2"><span class="text-amber-500">&bull;</span><span>{{ $vnf }}</span></li>
              @endforeach
            </ul>
          </div>
        @endif
      </div>

      <!-- 3. Words vs Actions -->
      <div class="rounded-xl border border-amber-200 bg-amber-50/40 p-5 shadow-xs dark:border-amber-900/70 dark:bg-amber-950/20">
        <h2 class="text-sm font-semibold text-amber-900 dark:text-amber-200">{{ __('3. Words vs Actions (Consistency & Contradictions)') }}</h2>
        @if ($psy['words_vs_actions'] !== [])
          <div class="mt-2 space-y-2 text-xs">
            @foreach ($psy['words_vs_actions'] as $wva)
              <div class="rounded-lg bg-white p-2.5 dark:bg-gray-900">
                <div class="flex items-center justify-between text-[10px] text-gray-500">
                  <span class="font-mono font-semibold">{{ $wva['date'] ?? '—' }}</span>
                  <span class="uppercase">{{ $wva['alignment'] ?? 'observed' }}</span>
                </div>
                <p class="mt-1 text-gray-700 dark:text-gray-300"><strong>{{ __('Stated:') }}</strong> {{ $wva['stated'] }}</p>
                @if (!empty($wva['action']))
                  <p class="mt-0.5 text-gray-700 dark:text-gray-300"><strong>{{ __('Action:') }}</strong> {{ $wva['action'] }}</p>
                @endif
              </div>
            @endforeach
          </div>
        @elseif ($mined['words_vs_actions_clues'] !== [])
          <p class="mt-1 text-[11px] text-amber-800 dark:text-amber-300">{{ __('Candidate clues detected in notes (review & confirm via editor or LLM):') }}</p>
          <div class="mt-2 space-y-1.5">
            @foreach (array_slice($mined['words_vs_actions_clues'], 0, 5) as $wc)
              <p class="rounded bg-white/80 px-2.5 py-1.5 text-[11px] text-gray-700 dark:bg-gray-900/80 dark:text-gray-300">
                <span class="font-mono text-[10px] font-semibold text-amber-700 dark:text-amber-300">{{ $wc['date'] }}</span> — {{ $wc['snippet'] }}
              </p>
            @endforeach
          </div>
        @else
          <p class="mt-2 text-xs text-gray-500">{{ __('No words-vs-actions entries documented yet.') }}</p>
        @endif
      </div>

      <!-- 4. Interaction Playbook -->
      <div class="rounded-xl border border-indigo-200 bg-indigo-50/40 p-5 shadow-xs dark:border-indigo-900/70 dark:bg-indigo-950/20">
        <h2 class="text-sm font-semibold text-indigo-900 dark:text-indigo-200">{{ __('4. Interaction Playbook — How Best to Engage') }}</h2>
        <div class="mt-2 grid grid-cols-1 gap-3 text-xs sm:grid-cols-2">
          <div>
            <p class="text-[10px] font-semibold uppercase text-emerald-700 dark:text-emerald-300">{{ __('Optimal Approach & What Works') }}</p>
            <ul class="mt-1 space-y-1 text-gray-700 dark:text-gray-300">
              @foreach (array_merge($pb['optimal_approach'], $pb['what_works']) as $line)
                <li>&check; {{ $line }}</li>
              @endforeach
              @if ($pb['optimal_approach'] === [] && $pb['what_works'] === [])
                @foreach ($det['interaction_playbook'] as $line)
                  <li class="text-gray-600 dark:text-gray-400">&bull; {{ $line }}</li>
                @endforeach
              @endif
            </ul>
          </div>
          <div>
            <p class="text-[10px] font-semibold uppercase text-rose-700 dark:text-rose-300">{{ __('Triggers to Avoid & Boundaries') }}</p>
            <ul class="mt-1 space-y-1 text-gray-700 dark:text-gray-300">
              @foreach (array_merge($pb['what_to_avoid'], $pb['healthy_boundaries']) as $line)
                <li>&times; {{ $line }}</li>
              @endforeach
              @if ($pb['what_to_avoid'] === [] && $pb['healthy_boundaries'] === [])
                <li class="italic text-gray-400">{{ __('Not yet documented') }}</li>
              @endif
            </ul>
          </div>
        </div>
      </div>
    </div>

    <!-- External Influences Matrix (Co-Presence Statistical Impact) -->
    @if ($infMatrix !== [] || $psy['external_influences'] !== [])
      <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Influence of Nearby People (Co-Presence Analysis)') }}</h2>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
          {{ __('How your mood & friction rate shift on days when both :name and another person appear together (correlation ≠ causation).', ['name' => $person->name]) }}
        </p>

        @if ($psy['external_influences'] !== [])
          <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
            @foreach ($psy['external_influences'] as $ei)
              <div class="rounded-lg border border-violet-200 bg-violet-50/50 p-2.5 text-xs dark:border-violet-900 dark:bg-violet-950/30">
                <strong>{{ $ei['person'] }}</strong>@if (!empty($ei['relation'])) <span class="text-gray-500">({{ $ei['relation'] }})</span>@endif: {{ $ei['effect'] }}
              </div>
            @endforeach
          </div>
        @endif

        @if ($infMatrix !== [])
          <div class="mt-3 overflow-x-auto">
            <table class="w-full text-left text-xs">
              <thead class="border-b border-gray-200 text-[10px] uppercase text-gray-500 dark:border-gray-700">
                <tr>
                  <th class="py-1.5 pr-3">{{ __('Co-present Person') }}</th>
                  <th class="py-1.5 pr-3">{{ __('Shared Days') }}</th>
                  <th class="py-1.5 pr-3">{{ __('Mood Together') }}</th>
                  <th class="py-1.5 pr-3">{{ __('Shift vs Alone') }}</th>
                  <th class="py-1.5">{{ __('Friction %') }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @foreach ($infMatrix as $im)
                  <tr>
                    <td class="py-1.5 pr-3 font-medium">
                      <a href="{{ $im['url'] }}" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ $im['name'] }}</a>
                    </td>
                    <td class="py-1.5 pr-3 font-mono">{{ $im['shared_days'] }}</td>
                    <td class="py-1.5 pr-3 font-mono">{{ $im['avg_mood_together'] ?? '—' }}</td>
                    <td class="py-1.5 pr-3 font-mono font-semibold {{ ($im['mood_shift_vs_person_baseline'] ?? 0) >= 0.15 ? 'text-emerald-600 dark:text-emerald-400' : (($im['mood_shift_vs_person_baseline'] ?? 0) <= -0.15 ? 'text-rose-600 dark:text-rose-400' : 'text-gray-500') }}">
                      {{ $im['mood_shift_vs_person_baseline'] !== null ? sprintf('%+.2f', $im['mood_shift_vs_person_baseline']) : '—' }}
                    </td>
                    <td class="py-1.5 font-mono {{ $im['friction_rate_pct'] >= 30 ? 'text-rose-600 dark:text-rose-400' : 'text-gray-600 dark:text-gray-400' }}">{{ $im['friction_rate_pct'] }}%</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </div>
    @endif

    <!-- Multi-Year Relationship Arc (Clickable to Filter History) -->
    @if ($phases !== [])
      <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Multi-Year Relationship Arc (click a year to filter history)') }}</h2>
          @if ($hf['year'] !== null)
            <a href="{{ $buildHistoryUrl(['year' => null, 'month' => null, 'page' => 1]) }}" class="text-xs text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Show all years') }}</a>
          @endif
        </div>
        <div class="mt-3 space-y-2">
          @foreach ($phases as $ph)
            <a href="{{ $buildHistoryUrl(['year' => $ph['year'], 'month' => null, 'page' => 1]) }}" class="flex items-center gap-3 rounded-lg px-2 py-1 text-xs transition hover:bg-gray-50 dark:hover:bg-gray-800/60 {{ $hf['year'] === $ph['year'] ? 'bg-indigo-50 ring-1 ring-indigo-300 dark:bg-indigo-950/50 dark:ring-indigo-700' : '' }}">
              <span class="w-12 font-mono font-semibold text-gray-800 dark:text-gray-200">{{ $ph['year'] }}</span>
              <div class="h-3 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                <div class="h-full rounded-full {{ $hf['year'] === $ph['year'] ? 'bg-indigo-600' : 'bg-indigo-400' }}" style="width: {{ max(3, (int) round(($ph['days_count'] / max(1, $maxYearDays)) * 100)) }}%"></div>
              </div>
              <span class="w-20 text-right font-mono text-[11px] font-medium text-gray-700 dark:text-gray-300">{{ $ph['days_count'] }}g · {{ $ph['events_count'] }}ev</span>
              <span class="hidden w-16 text-right font-mono text-[10px] sm:inline {{ ($ph['mood_delta'] ?? 0) >= 0.2 ? 'text-emerald-600' : (($ph['mood_delta'] ?? 0) <= -0.2 ? 'text-rose-600' : 'text-gray-400') }}">
                {{ $ph['avg_mood'] !== null ? number_format($ph['avg_mood'], 1) : '—' }}
              </span>
            </a>
          @endforeach
        </div>
      </div>
    @endif

    <!-- Raw Evidence & Original Files Linked to Contact -->
    @php
      $personAttachments = $dossier['raw_attachments'] ?? collect();
      $personEvidences = $dossier['raw_evidences'] ?? collect();
    @endphp
    <div id="person-evidence" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <div>
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Raw Evidence & Original Files') }}</h2>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
          {{ __('Upload chat exports, audio transcripts, emails, PDFs, or images linked directly to :name. Original files are preserved untouched and text files are indexed for AI/LLM/MCP analysis.', ['name' => $person->name]) }}
        </p>
      </div>

      <form method="POST" action="{{ route('journal.people.evidence.store', ['slug' => $journal->slug, 'person' => $person->id]) }}" enctype="multipart/form-data" class="grid grid-cols-1 gap-3 rounded-lg border border-dashed border-gray-300 bg-gray-50/70 p-4 text-xs sm:grid-cols-4 dark:border-gray-700 dark:bg-gray-950/60">
        @csrf
        <div class="sm:col-span-2">
          <label class="mb-1 block font-medium text-gray-700 dark:text-gray-300">{{ __('Select one or more files (max 50 MB each)') }}</label>
          <input type="file" name="files[]" multiple required class="block w-full rounded border border-gray-300 bg-white px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block font-medium text-gray-700 dark:text-gray-300">{{ __('Source type (for text indexing)') }}</label>
          <select name="source_type" class="w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100">
            @foreach (\App\Models\RawEvidence::SOURCE_TYPES as $stType)
              <option value="{{ $stType }}" @selected($stType === 'whatsapp')>{{ str_replace('_', ' ', $stType) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="mb-1 block font-medium text-gray-700 dark:text-gray-300">{{ __('Date') }}</label>
          <input type="date" name="entry_date" value="{{ now()->toDateString() }}" class="w-full rounded border border-gray-300 bg-white px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100" />
        </div>
        <div class="sm:col-span-3">
          <input type="text" name="caption" placeholder="{{ __('Optional caption or source note') }}" class="w-full rounded border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100" />
        </div>
        <div class="flex items-center justify-end">
          <button type="submit" class="w-full cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
            {{ __('Upload Raw Evidence') }}
          </button>
        </div>
      </form>

      @if ($personAttachments->isEmpty() && $personEvidences->isEmpty())
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('No raw files or evidence attached to this contact yet.') }}</p>
      @else
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
          @if ($personAttachments->isNotEmpty())
            <div class="space-y-2">
              <h3 class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">{{ __('Linked Original Files') }} ({{ $personAttachments->count() }})</h3>
              <ul class="divide-y divide-gray-100 rounded-lg border border-gray-200 text-xs dark:divide-gray-800 dark:border-gray-700">
                @foreach ($personAttachments as $att)
                  <li class="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                    <div class="min-w-0 flex-1">
                      <p class="truncate font-medium text-gray-900 dark:text-gray-100">{{ $att->original_filename }}</p>
                      <p class="text-[10px] text-gray-500">
                        {{ number_format($att->size_bytes / 1024, 1) }} KB · {{ $att->mime_type }}
                        @if ($att->caption) · {{ $att->caption }} @endif
                      </p>
                    </div>
                    <div class="flex items-center gap-2">
                      <a href="{{ route('journal.attachments.show', ['slug' => $journal->slug, 'attachment' => $att->id]) }}" target="_blank" class="font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Download') }}</a>
                      <form method="POST" action="{{ route('journal.attachments.destroy', ['slug' => $journal->slug, 'attachment' => $att->id]) }}" onsubmit="return confirm('{{ __('Delete this file permanently?') }}');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="cursor-pointer text-rose-600 hover:underline dark:text-rose-400">{{ __('Delete') }}</button>
                      </form>
                    </div>
                  </li>
                @endforeach
              </ul>
            </div>
          @endif

          @if ($personEvidences->isNotEmpty())
            <div class="space-y-2">
              <h3 class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">{{ __('Indexed Verbatim Evidence') }} ({{ $personEvidences->count() }})</h3>
              <div class="space-y-2">
                @foreach ($personEvidences as $rev)
                  <details class="rounded-lg border border-gray-200 bg-gray-50/70 p-2.5 text-xs dark:border-gray-700 dark:bg-gray-950/60">
                    <summary class="flex cursor-pointer flex-wrap items-center justify-between gap-2 font-medium text-gray-800 dark:text-gray-200">
                      <span class="truncate">
                        <span class="rounded bg-indigo-100 px-1.5 py-0.5 font-mono text-[10px] text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200">{{ $rev->source_type }}</span>
                        {{ $rev->source_identifier }}
                      </span>
                      <span class="font-mono text-[10px] text-gray-500">{{ $rev->entry_date?->toDateString() }}</span>
                    </summary>
                    <pre class="mt-2 max-h-60 overflow-auto whitespace-pre-wrap rounded bg-white p-2 font-mono text-[11px] text-gray-700 dark:bg-gray-900 dark:text-gray-300">{{ $rev->raw_excerpt_or_transcript }}</pre>
                    <div class="mt-1.5 text-right">
                      <a href="{{ route('journal.settings.stats.evidence.download', ['slug' => $journal->slug, 'evidence' => $rev->id]) }}" class="text-[11px] font-semibold text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Export .txt') }}</a>
                    </div>
                  </details>
                @endforeach
              </div>
            </div>
          @endif
        </div>
      @endif
    </div>

    <!-- Full Paginated Historical Explorer -->
    <div id="history-explorer" class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">
            {{ __('Complete Historical Feed') }}
            <span class="ml-1 font-mono text-xs font-normal text-gray-500">({{ number_format($pag['total_filtered'], 0, ',', '.') }} / {{ number_format($pag['total_unfiltered'], 0, ',', '.') }})</span>
          </h2>
          <p class="text-[11px] text-gray-500 dark:text-gray-400">
            {{ __('Showing :from–:to of :total records · Page :page of :last', ['from' => $pag['showing_from'], 'to' => $pag['showing_to'], 'total' => $pag['total_filtered'], 'page' => $pag['page'], 'last' => $pag['last_page']]) }}
          </p>
        </div>

        <!-- Sort toggle -->
        <div class="flex items-center gap-1.5 text-xs">
          <a href="{{ $buildHistoryUrl(['sort' => 'newest', 'page' => 1]) }}" class="rounded-md px-2.5 py-1 {{ $hf['sort'] === 'newest' ? 'bg-indigo-600 font-semibold text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">{{ __('Newest first') }}</a>
          <a href="{{ $buildHistoryUrl(['sort' => 'oldest', 'page' => 1]) }}" class="rounded-md px-2.5 py-1 {{ $hf['sort'] === 'oldest' ? 'bg-indigo-600 font-semibold text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">{{ __('Oldest first') }}</a>
        </div>
      </div>

      <!-- Month pills when a year is selected -->
      @if ($hf['year'] !== null && $hf['available_months'] !== [])
        <div class="flex flex-wrap gap-1.5">
          <a href="{{ $buildHistoryUrl(['month' => null, 'page' => 1]) }}" class="rounded-full px-2.5 py-0.5 text-[11px] {{ $hf['month'] === null ? 'bg-indigo-600 font-semibold text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">{{ __('All :year', ['year' => $hf['year']]) }}</a>
          @foreach ($hf['available_months'] as $mNum => $mCnt)
            <a href="{{ $buildHistoryUrl(['month' => $mNum, 'page' => 1]) }}" class="rounded-full px-2.5 py-0.5 text-[11px] {{ $hf['month'] === $mNum ? 'bg-indigo-600 font-semibold text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' }}">{{ $monthLabels[$mNum] ?? $mNum }} ({{ $mCnt }})</a>
          @endforeach
        </div>
      @endif

      <!-- Search & Filters -->
      <form method="GET" action="{{ route('journal.people.show', ['slug' => $journal->slug, 'person' => $person->id]) }}#history-explorer" class="grid grid-cols-1 gap-2 sm:grid-cols-6">
        <input type="text" name="q" value="{{ $hf['q'] }}" placeholder="{{ __('Search notes/events...') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs sm:col-span-2 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <select name="year" class="rounded-lg border border-gray-200 bg-white px-2 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          <option value="">{{ __('All years') }}</option>
          @foreach ($hf['available_years'] as $yr => $cnt)
            <option value="{{ $yr }}" @selected($hf['year'] === $yr)>{{ $yr }} ({{ $cnt }})</option>
          @endforeach
        </select>
        <select name="kind" class="rounded-lg border border-gray-200 bg-white px-2 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          <option value="all" @selected($hf['kind'] === 'all')>{{ __('All records') }}</option>
          <option value="entry" @selected($hf['kind'] === 'entry')>{{ __('Diary days') }}</option>
          <option value="event" @selected($hf['kind'] === 'event')>{{ __('Life Events') }}</option>
          <option value="interaction" @selected($hf['kind'] === 'interaction')>{{ __('Calls / Chats') }}</option>
          <option value="positive" @selected($hf['kind'] === 'positive')>{{ __('Positive peaks') }}</option>
          <option value="friction" @selected($hf['kind'] === 'friction')>{{ __('Friction / Conflicts') }}</option>
        </select>
        <input type="date" name="from" value="{{ $hf['from'] }}" class="rounded-lg border border-gray-200 bg-white px-2 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <div class="flex gap-1.5">
          <input type="hidden" name="sort" value="{{ $hf['sort'] }}" />
          <button type="submit" class="flex-1 cursor-pointer rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-gray-700 dark:bg-gray-100 dark:text-gray-900">{{ __('Filter') }}</button>
          <a href="{{ route('journal.people.show', ['slug' => $journal->slug, 'person' => $person->id]) }}#history-explorer" class="rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs text-gray-600 dark:border-gray-700 dark:text-gray-300">&times;</a>
        </div>
      </form>

      <!-- Items -->
      <div class="space-y-2">
        @forelse ($dossier['chronology'] as $row)
          <div class="rounded-lg border border-gray-100 bg-gray-50/80 p-3 text-xs dark:border-gray-800 dark:bg-gray-950/60">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex flex-wrap items-center gap-1.5">
                <span class="font-mono text-[10px] font-semibold text-indigo-700 dark:text-indigo-300">{{ $row['date'] }}</span>
                <span class="rounded bg-gray-200/80 px-1.5 py-0.5 text-[10px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ $row['source'] }}</span>
                @if ($row['mood'])
                  <span class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] text-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ $row['mood'] }}</span>
                @endif
                @if ($row['is_friction'])
                  <span class="rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-semibold text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ __('Friction') }}</span>
                @endif
              </div>
              @if ($row['url'])
                <a href="{{ $row['url'] }}" class="text-[11px] font-medium text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Open day →') }}</a>
              @endif
            </div>
            <p class="mt-1 font-semibold text-gray-900 dark:text-gray-100">{{ $row['title'] }}</p>
            @if ($row['excerpt'])
              <p class="mt-0.5 text-[11px] leading-relaxed text-gray-600 dark:text-gray-400">{{ $row['excerpt'] }}</p>
            @endif
          </div>
        @empty
          <p class="py-6 text-center text-xs text-gray-500">{{ __('No historical records match your filter.') }}</p>
        @endforelse
      </div>

      <!-- Pagination Controls -->
      @if ($pag['last_page'] > 1)
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-3 text-xs dark:border-gray-800">
          <div class="flex items-center gap-1.5">
            @if ($pag['page'] > 1)
              <a href="{{ $buildHistoryUrl(['page' => 1]) }}" class="rounded border border-gray-200 px-2.5 py-1 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800">&laquo;</a>
              <a href="{{ $buildHistoryUrl(['page' => $pag['page'] - 1]) }}" class="rounded border border-gray-200 px-2.5 py-1 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800">&larr; {{ __('Prev') }}</a>
            @endif
          </div>

          <div class="flex flex-wrap items-center gap-1">
            @for ($i = max(1, $pag['page'] - 3); $i <= min($pag['last_page'], $pag['page'] + 3); $i++)
              <a href="{{ $buildHistoryUrl(['page' => $i]) }}" class="rounded px-2.5 py-1 font-mono {{ $i === $pag['page'] ? 'bg-indigo-600 font-semibold text-white' : 'border border-gray-200 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800' }}">{{ $i }}</a>
            @endfor
          </div>

          <div class="flex items-center gap-1.5">
            @if ($pag['page'] < $pag['last_page'])
              <a href="{{ $buildHistoryUrl(['page' => $pag['page'] + 1]) }}" class="rounded border border-gray-200 px-2.5 py-1 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800">{{ __('Next') }} &rarr;</a>
              <a href="{{ $buildHistoryUrl(['page' => $pag['last_page']]) }}" class="rounded border border-gray-200 px-2.5 py-1 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800">&raquo;</a>
            @endif
          </div>
        </div>
      @endif
    </div>
  </div>
</x-app-layout>
