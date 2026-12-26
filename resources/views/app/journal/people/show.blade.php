<?php
/**
 * @var \App\Models\Journal $journal
 * @var array<string, mixed> $dossier
 */
$person = $dossier['person'];
$summary = $dossier['summary'];
$dynamics = $dossier['dynamics'];
$context = $dossier['context'];
$det = $dossier['deterministic_profile'];
$aiProfile = $dossier['ai_profile'];
$manual = $dossier['manual_notes'];
$promptJson = json_encode($dossier['llm_prompt'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
$maxYearVal = $dynamics['yearly_counts'] !== [] ? max($dynamics['yearly_counts']) : 1;
$maxMonthVal = $dynamics['monthly_counts'] !== [] ? max($dynamics['monthly_counts']) : 1;
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ $person->name }} — {{ __('People Intelligence') }}
  </x-slot>

  <div
    class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6"
    x-data="{
      copied: false,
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
    <!-- Breadcrumb & Header -->
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <a href="{{ route('journal.people.index', ['slug' => $journal->slug]) }}" class="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">&larr; {{ __('Back to People Intelligence') }}</a>
        <div class="mt-1 flex flex-wrap items-center gap-2.5">
          <h1 class="text-2xl font-semibold text-gray-900 dark:text-gray-100">{{ $person->name }}</h1>
          <span class="rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200">{{ $dossier['role'] }}</span>
          <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-[11px] font-medium uppercase text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ str_replace('_', ' ', $dossier['status']) }}</span>
        </div>
        @if ($dossier['aliases'] !== [])
          <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('Aliases:') }} {{ implode(', ', $dossier['aliases']) }}</p>
        @endif
      </div>

      <div class="flex flex-wrap items-center gap-2">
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
      </div>
    </div>

    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">{{ session('status') }}</div>
    @endif
    @if (session('error'))
      <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200">{{ session('error') }}</div>
    @endif

    <!-- Quantitative Metrics -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('Journal Days') }}</p>
        <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-gray-100">{{ $summary['entries_count'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('Interactions') }}</p>
        <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-gray-100">{{ $summary['interactions_count'] }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('Calls / Min') }}</p>
        <p class="mt-1 text-xl font-semibold text-sky-600 dark:text-sky-400">{{ $summary['calls_count'] }} <span class="text-xs font-normal text-gray-500">/ {{ $summary['call_minutes'] }}m</span></p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('Mood vs Baseline') }}</p>
        <p class="mt-1 text-xl font-semibold {{ ($summary['mood_delta'] ?? 0) >= 0.2 ? 'text-emerald-600 dark:text-emerald-400' : (($summary['mood_delta'] ?? 0) <= -0.2 ? 'text-rose-600 dark:text-rose-400' : 'text-gray-900 dark:text-gray-100') }}">
          {{ $summary['mood_delta'] !== null ? sprintf('%+.2f', $summary['mood_delta']) : '—' }}
        </p>
        <p class="text-[10px] text-gray-400">n={{ $summary['mood_sample_size'] }} ({{ $summary['avg_mood'] ?? '—' }} vs {{ $summary['baseline_mood'] ?? '—' }})</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('Energy Δ') }}</p>
        <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-gray-100">{{ $summary['energy_delta'] !== null ? sprintf('%+.2f', $summary['energy_delta']) : '—' }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[10px] font-medium uppercase text-gray-500">{{ __('First → Last') }}</p>
        <p class="mt-1 font-mono text-xs font-semibold text-gray-800 dark:text-gray-200">{{ $summary['first_seen'] ?? '—' }}</p>
        <p class="font-mono text-xs text-gray-500">&rarr; {{ $summary['last_seen'] ?? '—' }}</p>
      </div>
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

    <!-- Evidence-Based Behavioral Profile & Interaction Playbook -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
      <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Communication Style & Dynamics') }}</h2>
        <ul class="mt-2.5 space-y-1.5 text-xs text-gray-700 dark:text-gray-300">
          @foreach ($det['communication_style'] as $line)
            <li class="flex gap-2"><span class="text-sky-500">&bull;</span><span>{{ $line }}</span></li>
          @endforeach
        </ul>

        <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Emotional & Energy Patterns') }}</h3>
        <ul class="mt-1.5 space-y-1.5 text-xs text-gray-700 dark:text-gray-300">
          @foreach ($det['emotional_dynamics'] as $line)
            <li class="flex gap-2"><span class="text-emerald-500">&bull;</span><span>{{ $line }}</span></li>
          @endforeach
        </ul>
      </div>

      <div class="rounded-xl border border-indigo-200 bg-indigo-50/40 p-5 shadow-xs dark:border-indigo-900/70 dark:bg-indigo-950/20">
        <h2 class="text-sm font-semibold text-indigo-900 dark:text-indigo-200">{{ __('Interaction Playbook — How Best to Engage') }}</h2>
        <ul class="mt-2.5 space-y-1.5 text-xs text-gray-800 dark:text-gray-200">
          @foreach ($det['interaction_playbook'] as $line)
            <li class="flex gap-2"><span class="text-indigo-500">&#10148;</span><span>{{ $line }}</span></li>
          @endforeach
        </ul>

        <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('Recurring Themes & Contexts') }}</h3>
        <ul class="mt-1.5 space-y-1.5 text-xs text-gray-700 dark:text-gray-300">
          @foreach ($det['recurring_themes'] as $line)
            <li class="flex gap-2"><span class="text-amber-500">&bull;</span><span>{{ $line }}</span></li>
          @endforeach
        </ul>
      </div>
    </div>

    <!-- Trajectory & Channels -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <h3 class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ __('Yearly Presence') }}</h3>
        <div class="mt-3 space-y-1.5">
          @forelse ($dynamics['yearly_counts'] as $yr => $cnt)
            <div class="flex items-center gap-2 text-xs">
              <span class="w-12 font-mono text-gray-500">{{ $yr }}</span>
              <div class="h-2.5 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                <div class="h-full rounded-full bg-indigo-500" style="width: {{ max(4, (int) round(($cnt / max(1, $maxYearVal)) * 100)) }}%"></div>
              </div>
              <span class="w-8 text-right font-mono text-[11px] font-medium text-gray-700 dark:text-gray-300">{{ $cnt }}</span>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('No yearly data yet.') }}</p>
          @endforelse
        </div>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <h3 class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ __('Channels & Initiation Balance') }}</h3>
        <div class="mt-2.5 flex flex-wrap gap-1.5 text-[11px]">
          @forelse ($dynamics['channel_counts'] as $ch => $cnt)
            <span class="rounded-md bg-sky-50 px-2 py-1 font-medium text-sky-800 dark:bg-sky-950/60 dark:text-sky-200">{{ ucfirst(str_replace('_', ' ', $ch)) }}: {{ $cnt }}</span>
          @empty
            <span class="text-xs text-gray-500">{{ __('No structured channels yet.') }}</span>
          @endforelse
        </div>
        <div class="mt-3 grid grid-cols-3 gap-2 rounded-lg bg-gray-50 p-2 text-center text-[11px] dark:bg-gray-950/70">
          <div>
            <div class="font-semibold text-gray-900 dark:text-gray-100">{{ $dynamics['initiator_counts']['self'] }}</div>
            <div class="text-[10px] text-gray-500">{{ __('Initiated by You') }}</div>
          </div>
          <div>
            <div class="font-semibold text-gray-900 dark:text-gray-100">{{ $dynamics['initiator_counts']['other'] }}</div>
            <div class="text-[10px] text-gray-500">{{ __('By Person') }}</div>
          </div>
          <div>
            <div class="font-semibold text-gray-900 dark:text-gray-100">{{ $dynamics['initiator_counts']['mutual'] }}</div>
            <div class="text-[10px] text-gray-500">{{ __('Mutual') }}</div>
          </div>
        </div>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <h3 class="text-xs font-semibold text-gray-900 dark:text-gray-100">{{ __('Connected Circle & Contexts') }}</h3>
        @if ($context['co_occurring_people'] !== [])
          <div class="mt-2 flex flex-wrap gap-1.5">
            @foreach ($context['co_occurring_people'] as $cp)
              <a href="{{ $cp['url'] }}" class="rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-800 hover:bg-emerald-100 dark:bg-emerald-950/50 dark:text-emerald-200">
                {{ $cp['name'] }} ({{ $cp['count'] }})
              </a>
            @endforeach
          </div>
        @endif
        @if ($context['top_tags'] !== [])
          <div class="mt-2.5 flex flex-wrap gap-1">
            @foreach ($context['top_tags'] as $tag => $cnt)
              <span class="rounded bg-gray-100 px-1.5 py-0.5 text-[10px] text-gray-600 dark:bg-gray-800 dark:text-gray-300">#{{ $tag }} ({{ $cnt }})</span>
            @endforeach
          </div>
        @endif
        @if ($context['top_places'] !== [])
          <p class="mt-2 text-[11px] text-gray-500 dark:text-gray-400">
            <strong>{{ __('Places:') }}</strong> {{ implode(', ', array_keys($context['top_places'])) }}
          </p>
        @endif
      </div>
    </div>

    <!-- Positive Peaks vs Friction Signals -->
    @if ($dossier['highlights']['positive_days'] !== [] || $dossier['highlights']['friction_days'] !== [])
      <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-emerald-200 bg-white p-4 shadow-xs dark:border-emerald-900/60 dark:bg-gray-900">
          <h3 class="text-xs font-semibold text-emerald-800 dark:text-emerald-300">{{ __('Positive & Supportive Moments') }}</h3>
          <div class="mt-2 space-y-2">
            @forelse ($dossier['highlights']['positive_days'] as $pd)
              <a href="{{ $pd['url'] }}" class="block rounded-lg bg-emerald-50/70 p-2.5 text-xs hover:bg-emerald-50 dark:bg-emerald-950/30">
                <div class="flex items-center justify-between gap-2">
                  <strong class="text-gray-900 dark:text-gray-100">{{ $pd['title'] }}</strong>
                  <span class="font-mono text-[10px] text-emerald-700 dark:text-emerald-300">{{ $pd['date'] }}</span>
                </div>
                @if ($pd['excerpt'])
                  <p class="mt-1 text-[11px] text-gray-600 dark:text-gray-400">{{ $pd['excerpt'] }}</p>
                @endif
              </a>
            @empty
              <p class="text-xs text-gray-500">{{ __('No positive highlight recorded yet.') }}</p>
            @endforelse
          </div>
        </div>

        <div class="rounded-xl border border-rose-200 bg-white p-4 shadow-xs dark:border-rose-900/60 dark:bg-gray-900">
          <h3 class="text-xs font-semibold text-rose-800 dark:text-rose-300">{{ __('Friction, Tension & Difficult Episodes') }}</h3>
          <div class="mt-2 space-y-2">
            @forelse ($dossier['highlights']['friction_days'] as $fd)
              <a href="{{ $fd['url'] }}" class="block rounded-lg bg-rose-50/70 p-2.5 text-xs hover:bg-rose-50 dark:bg-rose-950/30">
                <div class="flex items-center justify-between gap-2">
                  <strong class="text-gray-900 dark:text-gray-100">{{ $fd['title'] }}</strong>
                  <span class="font-mono text-[10px] text-rose-700 dark:text-rose-300">{{ $fd['date'] }}</span>
                </div>
                @if ($fd['excerpt'])
                  <p class="mt-1 text-[11px] text-gray-600 dark:text-gray-400">{{ $fd['excerpt'] }}</p>
                @endif
              </a>
            @empty
              <p class="text-xs text-gray-500">{{ __('No friction episode detected.') }}</p>
            @endforelse
          </div>
        </div>
      </div>
    @endif

    <!-- Manual Psychological Notes & Boundaries -->
    <form method="POST" action="{{ route('journal.people.profile.update', ['slug' => $journal->slug, 'person' => $person->id]) }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      @csrf
      @method('PUT')
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Personal Notes, Boundaries & Profile Overrides') }}</h2>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Relationship Role') }}</label>
          <input type="text" name="relationship_role" value="{{ $manual['relationship_role'] }}" placeholder="{{ $dossier['role'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Psychological Notes / Observations') }}</label>
          <textarea name="psychological_notes" rows="2" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" placeholder="{{ __('Personal traits, triggers, values observed...') }}">{{ $manual['psychological_notes'] }}</textarea>
        </div>
        <div>
          <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('How to Interact / Boundaries') }}</label>
          <textarea name="interaction_playbook_notes" rows="2" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" placeholder="{{ __('What works best, limits to keep...') }}">{{ $manual['interaction_playbook_notes'] }}</textarea>
        </div>
      </div>
      <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">{{ __('Save Dossier Notes') }}</button>
    </form>

    <!-- Chronological Evidence & Raw Communication Quotes -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
      <div class="space-y-2 rounded-xl border border-gray-200 bg-white p-5 shadow-xs lg:col-span-2 dark:border-gray-700 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Chronological Evidence Feed') }} ({{ count($dossier['chronology']) }})</h2>
        <div class="max-h-[540px] space-y-2 overflow-y-auto pr-1">
          @forelse ($dossier['chronology'] as $row)
            <div class="rounded-lg border border-gray-100 bg-gray-50/80 p-3 text-xs dark:border-gray-800 dark:bg-gray-950/60">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-1.5">
                  <span class="font-mono text-[10px] font-semibold text-indigo-700 dark:text-indigo-300">{{ $row['date'] }}</span>
                  <span class="rounded bg-gray-200/80 px-1.5 py-0.5 text-[10px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ $row['source'] }}</span>
                  @if ($row['mood'])
                    <span class="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] text-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ $row['mood'] }}</span>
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
            <p class="text-xs text-gray-500">{{ __('No chronological entries linked to this person yet.') }}</p>
          @endforelse
        </div>
      </div>

      <div class="space-y-2 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Direct Quotes & Call Log') }}</h2>
        <div class="max-h-[540px] space-y-2 overflow-y-auto pr-1">
          @forelse ($dossier['mobile_quotes'] as $q)
            <div class="rounded-lg bg-gray-50 p-2.5 text-[11px] dark:bg-gray-950/70">
              <div class="flex items-center justify-between text-[10px] text-gray-500">
                <span class="font-semibold">{{ $q['channel'] }} @if ($q['direction']) · {{ $q['direction'] }} @endif</span>
                <span class="font-mono">{{ $q['date'] }} {{ $q['time'] }}</span>
              </div>
              <p class="mt-1 text-gray-700 dark:text-gray-300">{{ $q['excerpt'] }}</p>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('No raw smartphone messages/calls matched to this person yet.') }}</p>
          @endforelse
        </div>
      </div>
    </div>
  </div>
</x-app-layout>
