<?php
/**
 * @var \App\Models\Journal $journal
 * @var array{nodes: array<int, array<string, mixed>>, edges: array<int, array<string, mixed>>, stats: array<string, mixed>} $snapshot
 * @var array<string, mixed> $impacts
 * @var array{visited_nodes: array<int, string>, paths: array<int, array<string, mixed>>}|null $traversal
 * @var array{type: string, as_of: string, q: string, focus: string} $filters
 * @var array<int, string> $nodeTypes
 */

$preparedNodes = array_values(array_map(static function (array $node) use ($journal): array {
    $type = (string) ($node['type'] ?? 'entity');
    $degree = (int) ($node['degree'] ?? 1);
    $fill = match ($type) {
        'person' => '#38bdf8',
        'place' => '#34d399',
        'event' => '#f59e0b',
        'decision' => '#f43f5e',
        'goal' => '#a78bfa',
        'project' => '#fb923c',
        'interest' => '#2dd4bf',
        'media' => '#e879f9',
        default => '#94a3b8',
    };

    return [
        'key' => (string) $node['key'],
        'type' => $type,
        'type_label' => (string) __(ucfirst($type)),
        'label' => (string) $node['label'],
        'short_label' => \Illuminate\Support\Str::limit((string) $node['label'], 22),
        'degree' => $degree,
        'r' => min(18, 7 + $degree),
        'fill' => $fill,
        'x' => (float) ($node['x'] ?? 450.0),
        'y' => (float) ($node['y'] ?? 280.0),
        'default_x' => (float) ($node['x'] ?? 450.0),
        'default_y' => (float) ($node['y'] ?? 280.0),
        'focus_url' => route('journal.graph.index', ['slug' => $journal->slug, 'focus' => $node['key']]),
        'people_url' => ($type === 'person' && ! empty($node['person_id']))
            ? route('journal.people.show', ['slug' => $journal->slug, 'person' => (int) $node['person_id']])
            : null,
    ];
}, $snapshot['nodes']));

$nodeIndexByKey = [];
foreach ($preparedNodes as $idx => $n) {
    $nodeIndexByKey[$n['key']] = $idx;
}

$preparedEdges = [];
$inspectorEdges = [];
foreach ($snapshot['edges'] as $edge) {
    $srcKey = (string) $edge['source'];
    $tgtKey = (string) $edge['target'];
    $hasSrc = isset($nodeIndexByKey[$srcKey]);
    $hasTgt = isset($nodeIndexByKey[$tgtKey]);
    if (! $hasSrc && ! $hasTgt) {
        continue;
    }

    $srcIdx = $hasSrc ? $nodeIndexByKey[$srcKey] : -1;
    $tgtIdx = $hasTgt ? $nodeIndexByKey[$tgtKey] : -1;
    $weight = (float) ($edge['weight'] ?? 1.0);

    $formatted = [
        'id' => (int) $edge['id'],
        'source' => $srcKey,
        'target' => $tgtKey,
        'source_idx' => $srcIdx,
        'target_idx' => $tgtIdx,
        'x1' => $hasSrc ? $preparedNodes[$srcIdx]['x'] : 450.0,
        'y1' => $hasSrc ? $preparedNodes[$srcIdx]['y'] : 280.0,
        'x2' => $hasTgt ? $preparedNodes[$tgtIdx]['x'] : 450.0,
        'y2' => $hasTgt ? $preparedNodes[$tgtIdx]['y'] : 280.0,
        'source_label' => (string) $edge['source_label'],
        'target_label' => (string) $edge['target_label'],
        'relation_type' => (string) $edge['relation_type'],
        'weight' => $weight,
        'stroke_width' => min(3.5, 1.1 + ($weight * 0.25)),
        'is_confirmed' => (bool) ($edge['is_confirmed'] ?? false),
        'verification_status' => (string) ($edge['verification_status'] ?? 'unverified'),
        'inference_level' => (string) ($edge['inference_level'] ?? 'observed'),
        'confidence' => $edge['confidence'] ?? null,
        'valid_from' => $edge['valid_from'] ?? null,
        'valid_until' => $edge['valid_until'] ?? null,
        'total_occurrences' => (int) ($edge['total_occurrences'] ?? max(1, (int) round($weight))),
        'occurrences' => is_array($edge['occurrences'] ?? null) ? $edge['occurrences'] : [],
        'provenance_sources' => is_array($edge['provenance_sources'] ?? null) ? $edge['provenance_sources'] : [],
    ];

    $inspectorEdges[] = $formatted;
    if ($hasSrc && $hasTgt) {
        $preparedEdges[] = $formatted;
    }
}

$graphPayloadJson = json_encode([
    'storageKey' => 'journalos_kg_pos_'.$journal->id,
    'deleteEdgeBaseUrl' => url('/journals/' . $journal->slug . '/graph/edges'),
    'nodes' => $preparedNodes,
    'edges' => $preparedEdges,
    'inspectorEdges' => $inspectorEdges,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Personal Knowledge Graph & Life Impact') }} — {{ $journal->name }}
  </x-slot>

  <div class="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-gray-900 dark:text-gray-100">{{ __('Personal Knowledge Graph & Life Impact') }}</h1>
        <p class="text-xs text-gray-500 dark:text-gray-400">
          {{ __('Temporally aware relationships across people, places, events, projects, goals, decisions, and media — plus positive/negative wellbeing impact analysis.') }}
        </p>
      </div>

      <form method="POST" action="{{ route('journal.graph.sync', ['slug' => $journal->slug]) }}">
        @csrf
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">
          {{ __('Rebuild Graph from Journal') }}
        </button>
      </form>
    </div>

    @if (session('status'))
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
        {{ session('status') }}
      </div>
    @endif

    <!-- KPI Strip -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Visible Nodes') }}</p>
        <p class="mt-1 text-xl font-semibold text-gray-900 dark:text-gray-100">{{ count($preparedNodes) }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Total Relationships') }}</p>
        <p class="mt-1 text-xl font-semibold text-indigo-600 dark:text-indigo-400">{{ $totalAllEdges ?? count($inspectorEdges) }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Confirmed Edges') }}</p>
        <p class="mt-1 text-xl font-semibold text-emerald-600 dark:text-emerald-400">{{ $totalConfirmedEdges ?? ($snapshot['stats']['confirmed_edges'] ?? 0) }}</p>
      </div>
      <div class="rounded-xl border border-gray-200 bg-white p-3.5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">{{ __('Relation Types') }}</p>
        <p class="mt-1 text-xl font-semibold text-sky-600 dark:text-sky-400">{{ count($relationTypes ?? []) }}</p>
      </div>
    </div>

    <!-- Filters -->
    <form method="GET" action="{{ route('journal.graph.index', ['slug' => $journal->slug]) }}" class="grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs sm:grid-cols-5 dark:border-gray-700 dark:bg-gray-900">
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Search entity or relation') }}</label>
        <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('Person, place, project...') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Entity Type') }}</label>
        <select name="type" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          <option value="all">{{ __('All node types') }}</option>
          @foreach ($nodeTypes as $nt)
            <option value="{{ $nt }}" @selected($filters['type'] === $nt)>{{ __(ucfirst($nt)) }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Relation Type') }}</label>
        <select name="relation" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          <option value="all">{{ __('All relations') }}</option>
          @foreach (($relationTypes ?? []) as $rt)
            <option value="{{ $rt }}" @selected(($filters['relation'] ?? 'all') === $rt)>{{ __(str_replace('_', ' ', $rt)) }}</option>
          @endforeach
        </select>
      </div>
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Historical Snapshot Date') }}</label>
        <input type="date" name="as_of" value="{{ $filters['as_of'] }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>
      <div class="flex items-end gap-2">
        <button type="submit" class="cursor-pointer rounded-lg bg-gray-900 px-4 py-1.5 text-xs font-semibold text-white hover:bg-gray-700 dark:bg-gray-100 dark:text-gray-900">{{ __('Filter Graph') }}</button>
        <a href="{{ route('journal.graph.index', ['slug' => $journal->slug]) }}" class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-600 dark:border-gray-700 dark:text-gray-300">{{ __('Reset') }}</a>
      </div>
    </form>

    <!-- Native SVG Namespace Interactive Graph Canvas (Zoom, Pan & Draggable Independent Dots) -->
    <div
      class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900"
      x-data="knowledgeGraph"
    >
      <script type="application/json" x-ref="graphPayload">{!! $graphPayloadJson !!}</script>

      <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-500 dark:text-gray-400">
        <div>
          <strong>{{ count($preparedNodes) }}</strong> {{ __('nodes') }} &middot;
          <strong>{{ count($preparedEdges) }}</strong> {{ __('relationships') }}
          <span class="hidden sm:inline">({{ $snapshot['stats']['confirmed_edges'] }} {{ __('confirmed [solid], others observed/inferred [dashed]') }})</span>
          <span class="ml-2 text-[11px] text-indigo-600 dark:text-indigo-400">&bull; {{ __('Scroll to zoom, drag background to pan, drag any dot to move independently') }}</span>
        </div>

        @if ($preparedNodes !== [])
          <div class="flex items-center gap-1.5">
            <button type="button" @click="zoomBy(0.82)" class="cursor-pointer rounded border border-gray-200 bg-gray-50 px-2.5 py-1 font-semibold text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200" title="{{ __('Zoom out') }}">&minus;</button>
            <span class="min-w-12 text-center font-mono text-[11px] font-semibold text-gray-700 dark:text-gray-300" x-text="Math.round(scale * 100) + '%'">100%</span>
            <button type="button" @click="zoomBy(1.22)" class="cursor-pointer rounded border border-gray-200 bg-gray-50 px-2.5 py-1 font-semibold text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200" title="{{ __('Zoom in') }}">+</button>
            <button type="button" @click="resetView()" class="cursor-pointer rounded border border-gray-200 px-2.5 py-1 text-[11px] text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">{{ __('Reset Zoom') }}</button>
            <button type="button" @click="resetNodePositions()" class="cursor-pointer rounded border border-gray-200 px-2.5 py-1 text-[11px] text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">{{ __('Reset Dots') }}</button>
          </div>
        @endif
      </div>

      @if ($preparedNodes !== [])
        <div class="relative overflow-hidden rounded-lg border border-gray-100 bg-slate-950 select-none dark:border-gray-800">
          <svg
            x-ref="graphSvg"
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 900 560"
            class="h-[520px] w-full touch-none"
            :class="draggingIdx !== null ? 'cursor-grabbing' : (isPanning ? 'cursor-grabbing' : 'cursor-grab')"
            @wheel.prevent="onWheel($event)"
            @pointerdown="startPan($event)"
            @pointermove="onPointerMove($event)"
            @pointerup="endInteraction($event)"
            @pointercancel="endInteraction($event)"
          >
            <g transform="translate(0, 0) scale(1)" :transform="`translate(${panX}, ${panY}) scale(${scale})`">
              @foreach ($preparedEdges as $edgeIdx => $edge)
                <line
                  x1="{{ $edge['x1'] }}"
                  y1="{{ $edge['y1'] }}"
                  x2="{{ $edge['x2'] }}"
                  y2="{{ $edge['y2'] }}"
                  stroke="{{ $edge['is_confirmed'] ? '#6366f1' : '#64748b' }}"
                  stroke-width="{{ $edge['stroke_width'] }}"
                  @if (! $edge['is_confirmed']) stroke-dasharray="4 3" @endif
                  opacity="0.72"
                  class="cursor-pointer"
                  :x1="nodeX({{ $edge['source_idx'] }})"
                  :y1="nodeY({{ $edge['source_idx'] }})"
                  :x2="nodeX({{ $edge['target_idx'] }})"
                  :y2="nodeY({{ $edge['target_idx'] }})"
                  :stroke="edgeStroke({{ $edgeIdx }})"
                  :stroke-width="edgeWidth({{ $edgeIdx }})"
                  :opacity="edgeOpacity({{ $edgeIdx }})"
                  @click.stop="selectEdgeByIdx({{ $edgeIdx }})"
                >
                  <title>{{ $edge['source_label'] }} —[{{ $edge['relation_type'] }}]→ {{ $edge['target_label'] }} (x{{ $edge['total_occurrences'] }}, {{ $edge['verification_status'] }} — {{ __('click to inspect experiences & sources') }})</title>
                </line>
              @endforeach

              @foreach ($preparedNodes as $nodeIdx => $node)
                <g
                  class="cursor-pointer"
                  transform="translate({{ $node['x'] }}, {{ $node['y'] }})"
                  :transform="nodeTransform({{ $nodeIdx }})"
                  @pointerdown.stop="startNodeDrag($event, {{ $nodeIdx }})"
                  @mouseenter="hoveredIdx = {{ $nodeIdx }}"
                  @mouseleave="if (hoveredIdx === {{ $nodeIdx }}) hoveredIdx = null"
                  @dblclick.stop="focusNode({{ $nodeIdx }})"
                >
                  <circle
                    cx="0"
                    cy="0"
                    r="{{ $node['r'] + 5 }}"
                    fill="none"
                    stroke="{{ $node['fill'] }}"
                    stroke-width="2"
                    opacity="0"
                    :opacity="(selectedIdx === {{ $nodeIdx }} || hoveredIdx === {{ $nodeIdx }}) ? 0.45 : 0"
                  />
                  <circle
                    cx="0"
                    cy="0"
                    r="{{ $node['r'] }}"
                    fill="{{ $node['fill'] }}"
                    stroke="#0f172a"
                    stroke-width="2"
                    :r="selectedIdx === {{ $nodeIdx }} ? {{ $node['r'] + 3 }} : {{ $node['r'] }}"
                    :stroke="selectedIdx === {{ $nodeIdx }} ? '#ffffff' : '#0f172a'"
                    :stroke-width="selectedIdx === {{ $nodeIdx }} ? 3 : 2"
                  />
                  <text
                    x="0"
                    y="{{ $node['r'] + 13 }}"
                    text-anchor="middle"
                    fill="#e2e8f0"
                    font-size="10"
                    class="pointer-events-none font-medium"
                  >{{ $node['short_label'] }}</text>
                  <title>{{ $node['type_label'] }}: {{ $node['label'] }} ({{ $node['degree'] }} {{ __('connections') }})</title>
                </g>
              @endforeach
            </g>
          </svg>

          <!-- Legend overlay -->
          <div class="pointer-events-none absolute bottom-2.5 left-3 flex flex-wrap items-center gap-2.5 rounded-md bg-slate-900/85 px-2.5 py-1 text-[10px] text-slate-300 ring-1 ring-slate-800">
            <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-sky-400"></span>{{ __('Person') }}</span>
            <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-emerald-400"></span>{{ __('Place') }}</span>
            <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-amber-400"></span>{{ __('Event') }}</span>
            <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-rose-400"></span>{{ __('Decision') }}</span>
            <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-violet-400"></span>{{ __('Goal') }}</span>
            <span class="inline-flex items-center gap-1"><span class="size-2 rounded-full bg-teal-400"></span>{{ __('Context/Tag') }}</span>
          </div>
        </div>

        <!-- Selected Node & Relationship Provenance Inspector -->
        <div x-cloak x-show="selectedNode !== null" class="mt-3 space-y-3 rounded-lg border border-sky-200 bg-sky-50/70 px-3.5 py-3 text-xs dark:border-sky-900 dark:bg-sky-950/40">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
              <span class="rounded bg-sky-200/80 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-sky-950 dark:bg-sky-900 dark:text-sky-100" x-text="selectedNode?.type_label || selectedNode?.type"></span>
              <strong class="text-sm text-gray-900 dark:text-gray-100" x-text="selectedNode?.label"></strong>
              <span class="text-gray-500 dark:text-gray-400" x-text="`(${selectedNode?.degree || 0} {{ __('connections') }})`"></span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <a x-show="selectedNode?.people_url" :href="selectedNode?.people_url || '#'" class="rounded-md bg-emerald-600 px-3 py-1 font-semibold text-white hover:bg-emerald-500">
                {{ __('People Intelligence Profile') }}
              </a>
              <a :href="selectedNode?.focus_url || '#'" class="rounded-md bg-indigo-600 px-3 py-1 font-semibold text-white hover:bg-indigo-500">
                {{ __('Traverse 2-Hop Neighborhood') }}
              </a>
              <button type="button" @click="selectNode(null)" class="cursor-pointer rounded-md border border-gray-300 px-2 py-1 text-gray-600 hover:bg-white dark:border-gray-700 dark:text-gray-300">&times;</button>
            </div>
          </div>

          <div>
            <p class="mb-1.5 text-[11px] font-medium text-gray-600 dark:text-gray-300">{{ __('Click any relationship to inspect the exact shared experiences, dates, excerpts, and provenance sources:') }}</p>
            <div class="flex flex-wrap gap-1.5">
              <template x-for="conn in selectedConnections()" :key="conn.id">
                <button
                  type="button"
                  @click="selectEdge(conn)"
                  :class="selectedEdge && selectedEdge.id === conn.id ? 'border-amber-500 bg-amber-50 ring-1 ring-amber-400 dark:bg-amber-950/60 dark:border-amber-500' : 'border-sky-200/80 bg-white hover:border-indigo-400 dark:border-sky-800/60 dark:bg-gray-900 dark:hover:border-indigo-500'"
                  class="cursor-pointer rounded-md border px-2.5 py-1 text-left text-[11px] text-gray-700 transition dark:text-gray-300"
                >
                  <strong x-text="conn.source_label"></strong>
                  <em class="mx-1 text-indigo-600 dark:text-indigo-400" x-text="conn.relation_type"></em>
                  <strong x-text="conn.target_label"></strong>
                  <span class="ml-1.5 rounded bg-gray-100 px-1 py-0.5 font-mono text-[10px] text-gray-600 dark:bg-gray-800 dark:text-gray-300" x-text="`×${conn.total_occurrences || 1}`"></span>
                </button>
              </template>
            </div>
          </div>

          <!-- Relationship Experience & Provenance Detail Drawer -->
          <div x-show="selectedEdge !== null" class="space-y-2.5 rounded-lg border border-amber-200 bg-white p-3 dark:border-amber-800/70 dark:bg-gray-900">
            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-gray-100 pb-2 dark:border-gray-800">
              <div>
                <div class="text-xs font-semibold text-gray-900 dark:text-gray-100">
                  <span x-text="selectedEdge?.source_label"></span>
                  <span class="mx-1 text-amber-600 dark:text-amber-400" x-text="`—[${selectedEdge?.relation_type}]→`"></span>
                  <span x-text="selectedEdge?.target_label"></span>
                </div>
                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[10px]">
                  <span class="rounded bg-gray-100 px-1.5 py-0.5 font-semibold uppercase text-gray-700 dark:bg-gray-800 dark:text-gray-200" x-text="selectedEdge?.verification_status"></span>
                  <span class="rounded bg-indigo-100 px-1.5 py-0.5 text-indigo-800 dark:bg-indigo-900/60 dark:text-indigo-200" x-text="selectedEdge?.inference_level"></span>
                  <span x-show="selectedEdge?.confidence !== null" class="text-gray-500" x-text="`Conf: ${Math.round((selectedEdge?.confidence || 0) * 100)}%`"></span>
                  <span x-show="selectedEdge?.valid_from" class="text-gray-500" x-text="selectedEdge?.valid_until && selectedEdge.valid_until !== selectedEdge.valid_from ? `${selectedEdge.valid_from} → ${selectedEdge.valid_until}` : selectedEdge.valid_from"></span>
                  <template x-for="src in (selectedEdge?.provenance_sources || [])" :key="src">
                    <span class="rounded bg-emerald-100 px-1.5 py-0.5 font-medium text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200" x-text="`{{ __('Source') }}: ${src}`"></span>
                  </template>
                </div>
              </div>
              <div class="flex items-center gap-1.5">
                <form method="POST" :action="deleteEdgeUrl(selectedEdge?.id)" onsubmit="return confirm('{{ __('Delete this relationship?') }}');">
                  @csrf
                  @method('DELETE')
                  <button type="submit" class="cursor-pointer rounded border border-rose-200 bg-rose-50 px-2 py-0.5 text-[10px] font-medium text-rose-700 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300">{{ __('Delete Relationship') }}</button>
                </form>
                <button type="button" @click="selectedEdge = null" class="cursor-pointer rounded border border-gray-200 px-1.5 py-0.5 text-gray-500 hover:bg-gray-100 dark:border-gray-700">&times;</button>
              </div>
            </div>

            <template x-if="(selectedEdge?.occurrences || []).length > 0">
              <div class="max-h-72 space-y-2 overflow-y-auto pr-1">
                <template x-for="(occ, idx) in selectedEdge.occurrences" :key="idx">
                  <div class="flex flex-col justify-between gap-2 rounded-md border border-gray-100 bg-gray-50/80 p-2.5 sm:flex-row sm:items-start dark:border-gray-800 dark:bg-gray-950/60">
                    <div class="min-w-0 flex-1 space-y-0.5">
                      <div class="flex flex-wrap items-center gap-1.5">
                        <span class="font-mono text-[10px] font-semibold text-indigo-700 dark:text-indigo-300" x-text="occ.date"></span>
                        <span class="rounded bg-gray-200/80 px-1.5 py-0.5 text-[10px] text-gray-700 dark:bg-gray-800 dark:text-gray-300" x-text="occ.source_label"></span>
                      </div>
                      <p class="font-medium text-gray-900 dark:text-gray-100" x-text="occ.title"></p>
                      <p x-show="occ.excerpt" class="text-[11px] leading-relaxed text-gray-600 dark:text-gray-400" x-text="occ.excerpt"></p>
                    </div>
                    <a x-show="occ.url" :href="occ.url || '#'" class="shrink-0 self-start rounded bg-indigo-50 px-2.5 py-1 text-[11px] font-medium text-indigo-700 hover:bg-indigo-100 dark:bg-indigo-950 dark:text-indigo-300 dark:hover:bg-indigo-900">
                      {{ __('Open day →') }}
                    </a>
                  </div>
                </template>
              </div>
            </template>

            <template x-if="(selectedEdge?.occurrences || []).length === 0">
              <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ __('No detailed occurrences cached for this relationship yet. Click "Rebuild Graph from Journal" to index source excerpts.') }}</p>
            </template>
          </div>
        </div>
      @else
        <p class="py-8 text-center text-sm text-gray-500">{{ __('No graph relationships yet. Add journal entries, people, events, or manual relationships below.') }}</p>
      @endif

      @if (!empty($snapshot['stats']['top_hubs']))
        <div class="mt-4 border-t border-gray-100 pt-3 dark:border-gray-800">
          <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-xs font-semibold text-gray-700 dark:text-gray-200">{{ __('Most Connected Entities (Hubs)') }}</h3>
            <span class="text-[10px] text-gray-400">{{ __('Click any hub to inspect its relationships and provenance') }}</span>
          </div>
          <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
            @foreach ($snapshot['stats']['top_hubs'] as $hub)
              <button
                type="button"
                @click="selectNodeByKey('{{ $hub['key'] }}')"
                class="flex cursor-pointer flex-col items-start rounded-lg border border-gray-200 bg-gray-50/70 px-2.5 py-2 text-left text-[11px] transition hover:border-indigo-400 hover:bg-indigo-50/60 dark:border-gray-700 dark:bg-gray-950/60 dark:hover:border-indigo-600"
              >
                <span class="text-[9px] font-semibold uppercase tracking-wide text-gray-500">{{ __(ucfirst($hub['type'])) }}</span>
                <span class="mt-0.5 line-clamp-1 font-semibold text-gray-900 dark:text-gray-100">{{ $hub['label'] }}</span>
                <span class="font-mono text-[10px] text-indigo-600 dark:text-indigo-400">{{ $hub['degree'] }} {{ __('links') }}</span>
              </button>
            @endforeach
          </div>
        </div>
      @endif

      @if ($traversal !== null)
        <div class="mt-4 rounded-lg border border-indigo-200 bg-indigo-50/70 p-3 text-xs dark:border-indigo-900 dark:bg-indigo-950/40">
          <div class="flex items-center justify-between">
            <strong class="text-indigo-900 dark:text-indigo-200">{{ __('2-Hop Graph Traversal from :node', ['node' => $filters['focus']]) }}</strong>
            <a href="{{ route('journal.graph.index', ['slug' => $journal->slug]) }}" class="text-indigo-700 underline dark:text-indigo-300">{{ __('Clear traversal') }}</a>
          </div>
          <ul class="mt-2 space-y-1 text-gray-700 dark:text-gray-300">
            @foreach (array_slice($traversal['paths'], 0, 15) as $p)
              <li>[Hop {{ $p['depth'] }}] <strong>{{ $p['from_label'] }}</strong> &rarr; <em>{{ $p['relation'] }}</em> &rarr; <strong>{{ $p['to_label'] }}</strong> ({{ $p['verification_status'] }})</li>
            @endforeach
          </ul>
        </div>
      @endif
    </div>

    <!-- Positive vs Negative Life Impact Analyzer (Mission #11) -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
      <div class="rounded-xl border border-emerald-200 bg-white p-5 shadow-xs dark:border-emerald-900/60 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-emerald-800 dark:text-emerald-300">{{ __('People, Places & Circumstances to Encourage') }}</h2>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
          {{ __('Factors consistently associated with higher mood & energy versus your personal baseline (:mood / :energy).', ['mood' => $impacts['baseline']['mood'] ?? __('n/a'), 'energy' => $impacts['baseline']['energy'] ?? __('n/a')]) }}
        </p>
        <div class="mt-3 space-y-2">
          @forelse ($impacts['encourage'] as $item)
            <div class="flex items-center justify-between rounded-lg bg-emerald-50/70 px-3 py-2 text-xs dark:bg-emerald-950/30">
              <div>
                <span class="rounded bg-emerald-200/70 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-emerald-900 dark:bg-emerald-900 dark:text-emerald-100">{{ __(ucfirst($item['kind'])) }}</span>
                <strong class="ml-1 text-gray-900 dark:text-gray-100">{{ $item['label'] }}</strong>
                <span class="ml-1 text-gray-500">(n={{ $item['sample_size'] }})</span>
              </div>
              <span class="font-mono font-semibold text-emerald-700 dark:text-emerald-300">+{{ number_format($item['composite_impact'], 2) }} ({{ __('Mood') }} {{ sprintf('%+.2f', $item['mood_delta']) }})</span>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('More multi-day observations needed (min n=3) to surface statistically meaningful positive factors.') }}</p>
          @endforelse
        </div>
      </div>

      <div class="rounded-xl border border-rose-200 bg-white p-5 shadow-xs dark:border-rose-900/60 dark:bg-gray-900">
        <h2 class="text-sm font-semibold text-rose-800 dark:text-rose-300">{{ __('Circumstances, Places & Friction to Review or Reduce') }}</h2>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
          {{ __('Observational associations with lower mood or energy compared to your personal baseline (correlation ≠ causation).') }}
        </p>
        <div class="mt-3 space-y-2">
          @forelse ($impacts['eliminate_or_review'] as $item)
            <div class="flex items-center justify-between rounded-lg bg-rose-50/70 px-3 py-2 text-xs dark:bg-rose-950/30">
              <div>
                <span class="rounded bg-rose-200/70 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-rose-900 dark:bg-rose-900 dark:text-rose-100">{{ __(ucfirst($item['kind'])) }}</span>
                <strong class="ml-1 text-gray-900 dark:text-gray-100">{{ $item['label'] }}</strong>
                <span class="ml-1 text-gray-500">(n={{ $item['sample_size'] }})</span>
              </div>
              <span class="font-mono font-semibold text-rose-700 dark:text-rose-300">{{ sprintf('%+.2f', $item['composite_impact']) }} ({{ __('Mood') }} {{ sprintf('%+.2f', $item['mood_delta']) }})</span>
            </div>
          @empty
            <p class="text-xs text-gray-500">{{ __('No consistent negative impact factors detected above threshold.') }}</p>
          @endforelse
        </div>
      </div>
    </div>

    <!-- Manual Confirmed Relationship Editor -->
    <form method="POST" action="{{ route('journal.graph.edges.store', ['slug' => $journal->slug]) }}" class="space-y-3 rounded-xl border border-gray-200 bg-white p-5 shadow-xs dark:border-gray-700 dark:bg-gray-900">
      @csrf
      <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Add Confirmed Relationship') }}</h2>
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-5">
        <select name="source_node_type" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          @foreach ($nodeTypes as $nt)
            <option value="{{ $nt }}">{{ __(ucfirst($nt)) }}</option>
          @endforeach
        </select>
        <input type="text" name="source_label" required placeholder="{{ __('Source entity (e.g. Marco)') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <input type="text" name="relation_type" required placeholder="{{ __('works_at / influenced / occurred_at') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <select name="target_node_type" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          @foreach ($nodeTypes as $nt)
            <option value="{{ $nt }}" @selected($nt === 'organization')>{{ __(ucfirst($nt)) }}</option>
          @endforeach
        </select>
        <input type="text" name="target_label" required placeholder="{{ __('Target entity (e.g. Torino Lab)') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>
      <div class="flex flex-wrap items-center gap-3">
        <input type="date" name="valid_from" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <span class="text-xs text-gray-400">&rarr;</span>
        <input type="date" name="valid_until" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500">{{ __('Save Confirmed Edge') }}</button>
      </div>
    </form>
  </div>
</x-app-layout>
