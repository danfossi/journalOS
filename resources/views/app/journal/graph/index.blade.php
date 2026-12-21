<?php
/**
 * @var \App\Models\Journal $journal
 * @var array{nodes: array<int, array<string, mixed>>, edges: array<int, array<string, mixed>>, stats: array<string, mixed>} $snapshot
 * @var array<string, mixed> $impacts
 * @var array{visited_nodes: array<int, string>, paths: array<int, array<string, mixed>>}|null $traversal
 * @var array{type: string, as_of: string, q: string, focus: string} $filters
 * @var array<int, string> $nodeTypes
 */

$preparedNodes = array_map(static function (array $node) use ($journal): array {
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
        'label' => (string) $node['label'],
        'short_label' => \Illuminate\Support\Str::limit((string) $node['label'], 22),
        'degree' => $degree,
        'r' => min(18, 6 + $degree),
        'fill' => $fill,
        'x' => (float) ($node['x'] ?? 450.0),
        'y' => (float) ($node['y'] ?? 280.0),
        'default_x' => (float) ($node['x'] ?? 450.0),
        'default_y' => (float) ($node['y'] ?? 280.0),
        'focus_url' => route('journal.graph.index', ['slug' => $journal->slug, 'focus' => $node['key']]),
    ];
}, $snapshot['nodes']);

$preparedEdges = array_map(static function (array $edge): array {
    return [
        'id' => (int) $edge['id'],
        'source' => (string) $edge['source'],
        'target' => (string) $edge['target'],
        'source_label' => (string) $edge['source_label'],
        'target_label' => (string) $edge['target_label'],
        'relation_type' => (string) $edge['relation_type'],
        'weight' => (float) ($edge['weight'] ?? 1.0),
        'stroke_width' => min(3.5, 1.0 + (((float) ($edge['weight'] ?? 1.0)) * 0.25)),
        'is_confirmed' => (bool) ($edge['is_confirmed'] ?? false),
        'verification_status' => (string) ($edge['verification_status'] ?? 'unverified'),
    ];
}, $snapshot['edges']);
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

    <!-- Filters -->
    <form method="GET" action="{{ route('journal.graph.index', ['slug' => $journal->slug]) }}" class="grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs sm:grid-cols-4 dark:border-gray-700 dark:bg-gray-900">
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Search entity or relation') }}</label>
        <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('Person, place, project...') }}" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
      </div>
      <div>
        <label class="mb-1 block text-xs font-medium text-gray-600 dark:text-gray-300">{{ __('Entity Type') }}</label>
        <select name="type" class="w-full rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          <option value="all">{{ __('All node types') }}</option>
          @foreach ($nodeTypes as $nt)
            <option value="{{ $nt }}" @selected($filters['type'] === $nt)>{{ ucfirst($nt) }}</option>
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

    <!-- SVG Interactive Graph Canvas (Zoom, Pan & Draggable Independent Nodes) -->
    <div
      class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs dark:border-gray-700 dark:bg-gray-900"
      x-data="{
        storageKey: 'journalos_kg_pos_{{ $journal->id }}',
        nodes: {{ Js::from($preparedNodes) }},
        edges: {{ Js::from($preparedEdges) }},
        nodeMap: {},
        scale: 1,
        panX: 0,
        panY: 0,
        isPanning: false,
        panStartX: 0,
        panStartY: 0,
        draggingKey: null,
        dragStartClientX: 0,
        dragStartClientY: 0,
        dragNodeOriginX: 0,
        dragNodeOriginY: 0,
        dragMoved: false,
        selectedNode: null,
        hoveredKey: null,

        init() {
          this.rebuildMap();
          try {
            const saved = JSON.parse(localStorage.getItem(this.storageKey) || '{}');
            for (const n of this.nodes) {
              if (saved[n.key] && typeof saved[n.key].x === 'number' && typeof saved[n.key].y === 'number') {
                n.x = saved[n.key].x;
                n.y = saved[n.key].y;
              }
            }
          } catch (e) {}
        },

        rebuildMap() {
          this.nodeMap = {};
          for (const n of this.nodes) {
            this.nodeMap[n.key] = n;
          }
        },

        savePositions() {
          try {
            const saved = JSON.parse(localStorage.getItem(this.storageKey) || '{}');
            for (const n of this.nodes) {
              saved[n.key] = { x: Math.round(n.x * 10) / 10, y: Math.round(n.y * 10) / 10 };
            }
            localStorage.setItem(this.storageKey, JSON.stringify(saved));
          } catch (e) {}
        },

        nodeX(key) {
          return this.nodeMap[key] ? this.nodeMap[key].x : 450;
        },

        nodeY(key) {
          return this.nodeMap[key] ? this.nodeMap[key].y : 280;
        },

        isEdgeHighlighted(edge) {
          const active = this.hoveredKey || (this.selectedNode ? this.selectedNode.key : null);
          return active && (edge.source === active || edge.target === active);
        },

        svgUnitsPerPixel() {
          const svg = this.$refs.graphSvg;
          if (!svg) return { rx: 1, ry: 1 };
          const rect = svg.getBoundingClientRect();
          return {
            rx: 900 / Math.max(1, rect.width),
            ry: 560 / Math.max(1, rect.height),
          };
        },

        zoomBy(factor, pivotSvgX = 450, pivotSvgY = 280) {
          const nextScale = Math.min(4.5, Math.max(0.3, Math.round(this.scale * factor * 100) / 100));
          const ratio = nextScale / this.scale;
          this.panX = pivotSvgX - (pivotSvgX - this.panX) * ratio;
          this.panY = pivotSvgY - (pivotSvgY - this.panY) * ratio;
          this.scale = nextScale;
        },

        onWheel(e) {
          const svg = this.$refs.graphSvg;
          if (!svg) return;
          const rect = svg.getBoundingClientRect();
          const pivotX = ((e.clientX - rect.left) / Math.max(1, rect.width)) * 900;
          const pivotY = ((e.clientY - rect.top) / Math.max(1, rect.height)) * 560;
          const factor = e.deltaY < 0 ? 1.14 : 0.88;
          this.zoomBy(factor, pivotX, pivotY);
        },

        startPan(e) {
          if (this.draggingKey) return;
          this.isPanning = true;
          this.panStartX = e.clientX;
          this.panStartY = e.clientY;
        },

        startNodeDrag(e, node) {
          this.draggingKey = node.key;
          this.dragStartClientX = e.clientX;
          this.dragStartClientY = e.clientY;
          this.dragNodeOriginX = node.x;
          this.dragNodeOriginY = node.y;
          this.dragMoved = false;
        },

        onPointerMove(e) {
          const { rx, ry } = this.svgUnitsPerPixel();
          if (this.draggingKey && this.nodeMap[this.draggingKey]) {
            const dxPx = e.clientX - this.dragStartClientX;
            const dyPx = e.clientY - this.dragStartClientY;
            if (Math.abs(dxPx) > 3 || Math.abs(dyPx) > 3) {
              this.dragMoved = true;
            }
            const target = this.nodeMap[this.draggingKey];
            target.x = this.dragNodeOriginX + (dxPx * rx) / this.scale;
            target.y = this.dragNodeOriginY + (dyPx * ry) / this.scale;
            return;
          }
          if (this.isPanning) {
            const dx = (e.clientX - this.panStartX) * rx;
            const dy = (e.clientY - this.panStartY) * ry;
            this.panX += dx;
            this.panY += dy;
            this.panStartX = e.clientX;
            this.panStartY = e.clientY;
          }
        },

        endInteraction(node = null) {
          if (this.draggingKey) {
            const wasMoved = this.dragMoved;
            const draggedNode = this.nodeMap[this.draggingKey] || node;
            this.draggingKey = null;
            if (wasMoved) {
              this.savePositions();
            } else if (draggedNode) {
              this.selectedNode = draggedNode;
            }
          }
          this.isPanning = false;
        },

        resetView() {
          this.scale = 1;
          this.panX = 0;
          this.panY = 0;
        },

        resetNodePositions() {
          for (const n of this.nodes) {
            n.x = n.default_x;
            n.y = n.default_y;
          }
          try { localStorage.removeItem(this.storageKey); } catch (e) {}
          this.resetView();
        }
      }"
    >
      <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-500 dark:text-gray-400">
        <div>
          <strong>{{ $snapshot['stats']['nodes_count'] }}</strong> {{ __('nodes') }} &middot;
          <strong>{{ $snapshot['stats']['edges_count'] }}</strong> {{ __('relationships') }}
          <span class="hidden sm:inline">({{ $snapshot['stats']['confirmed_edges'] }} {{ __('confirmed [solid], others observed/inferred [dashed]') }})</span>
          <span class="ml-2 text-[11px] text-indigo-600 dark:text-indigo-400">&bull; {{ __('Scroll to zoom, drag background to pan, drag any dot to move independently') }}</span>
        </div>

        @if ($snapshot['nodes'] !== [])
          <div class="flex items-center gap-1.5">
            <button type="button" @click="zoomBy(0.82)" class="cursor-pointer rounded border border-gray-200 bg-gray-50 px-2.5 py-1 font-semibold text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200" title="{{ __('Zoom out') }}">&minus;</button>
            <span class="min-w-12 text-center font-mono text-[11px] font-semibold text-gray-700 dark:text-gray-300" x-text="Math.round(scale * 100) + '%'">100%</span>
            <button type="button" @click="zoomBy(1.22)" class="cursor-pointer rounded border border-gray-200 bg-gray-50 px-2.5 py-1 font-semibold text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200" title="{{ __('Zoom in') }}">+</button>
            <button type="button" @click="resetView()" class="cursor-pointer rounded border border-gray-200 px-2.5 py-1 text-[11px] text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">{{ __('Reset Zoom') }}</button>
            <button type="button" @click="resetNodePositions()" class="cursor-pointer rounded border border-gray-200 px-2.5 py-1 text-[11px] text-gray-600 hover:bg-gray-100 dark:border-gray-700 dark:text-gray-300 dark:hover:bg-gray-800">{{ __('Reset Dots') }}</button>
          </div>
        @endif
      </div>

      @if ($snapshot['nodes'] !== [])
        <div class="relative overflow-hidden rounded-lg border border-gray-100 bg-slate-950 select-none dark:border-gray-800">
          <svg
            x-ref="graphSvg"
            viewBox="0 0 900 560"
            class="h-[500px] w-full touch-none"
            :class="draggingKey ? 'cursor-grabbing' : (isPanning ? 'cursor-grabbing' : 'cursor-grab')"
            @wheel.prevent="onWheel($event)"
            @pointerdown="startPan($event)"
            @pointermove="onPointerMove($event)"
            @pointerup="endInteraction()"
            @pointerleave="endInteraction()"
          >
            <g :transform="`translate(${panX}, ${panY}) scale(${scale})`">
              <template x-for="edge in edges" :key="edge.id">
                <line
                  :x1="nodeX(edge.source)"
                  :y1="nodeY(edge.source)"
                  :x2="nodeX(edge.target)"
                  :y2="nodeY(edge.target)"
                  :stroke="isEdgeHighlighted(edge) ? '#38bdf8' : (edge.is_confirmed ? '#6366f1' : '#475569')"
                  :stroke-width="isEdgeHighlighted(edge) ? edge.stroke_width + 1.2 : edge.stroke_width"
                  :stroke-dasharray="edge.is_confirmed ? null : '4 3'"
                  :opacity="isEdgeHighlighted(edge) ? 0.98 : 0.68"
                >
                  <title x-text="`${edge.source_label} —[${edge.relation_type}]→ ${edge.target_label} (${edge.verification_status})`"></title>
                </line>
              </template>

              <template x-for="node in nodes" :key="node.key">
                <g
                  class="cursor-pointer"
                  @pointerdown.stop="startNodeDrag($event, node)"
                  @pointerup.stop="endInteraction(node)"
                  @mouseenter="hoveredKey = node.key"
                  @mouseleave="if (hoveredKey === node.key) hoveredKey = null"
                  @dblclick.stop="window.location.href = node.focus_url"
                >
                  <circle
                    :cx="node.x"
                    :cy="node.y"
                    :r="(selectedNode && selectedNode.key === node.key) ? node.r + 3 : node.r"
                    :fill="node.fill"
                    :stroke="(selectedNode && selectedNode.key === node.key) ? '#ffffff' : '#0f172a'"
                    :stroke-width="(selectedNode && selectedNode.key === node.key) ? 3 : 2"
                  />
                  <text
                    :x="node.x"
                    :y="node.y + node.r + 12"
                    text-anchor="middle"
                    fill="#e2e8f0"
                    font-size="10"
                    class="pointer-events-none font-medium"
                    x-text="node.short_label"
                  ></text>
                  <title x-text="`${node.type.toUpperCase()}: ${node.label} (${node.degree} links — drag to move, click to inspect, double-click to traverse)`"></title>
                </g>
              </template>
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

        <!-- Selected Node Inspector -->
        <div x-cloak x-show="selectedNode" class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-sky-200 bg-sky-50/70 px-3.5 py-2.5 text-xs dark:border-sky-900 dark:bg-sky-950/40">
          <div class="flex items-center gap-2">
            <span class="rounded bg-sky-200/80 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-sky-950 dark:bg-sky-900 dark:text-sky-100" x-text="selectedNode?.type"></span>
            <strong class="text-gray-900 dark:text-gray-100" x-text="selectedNode?.label"></strong>
            <span class="text-gray-500 dark:text-gray-400" x-text="`(${selectedNode?.degree || 0} {{ __('connections') }})`"></span>
          </div>
          <div class="flex items-center gap-2">
            <a :href="selectedNode?.focus_url || '#'" class="rounded-md bg-indigo-600 px-3 py-1 font-semibold text-white hover:bg-indigo-500">
              {{ __('Traverse 2-Hop Neighborhood') }}
            </a>
            <button type="button" @click="selectedNode = null" class="cursor-pointer rounded-md border border-gray-300 px-2 py-1 text-gray-600 hover:bg-white dark:border-gray-700 dark:text-gray-300">&times;</button>
          </div>
        </div>
      @else
        <p class="py-8 text-center text-sm text-gray-500">{{ __('No graph relationships yet. Add journal entries, people, events, or manual relationships below.') }}</p>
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
          {{ __('Factors consistently associated with higher mood & energy versus your personal baseline (:mood / :energy).', ['mood' => $impacts['baseline']['mood'] ?? 'n/a', 'energy' => $impacts['baseline']['energy'] ?? 'n/a']) }}
        </p>
        <div class="mt-3 space-y-2">
          @forelse ($impacts['encourage'] as $item)
            <div class="flex items-center justify-between rounded-lg bg-emerald-50/70 px-3 py-2 text-xs dark:bg-emerald-950/30">
              <div>
                <span class="rounded bg-emerald-200/70 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-emerald-900 dark:bg-emerald-900 dark:text-emerald-100">{{ $item['kind'] }}</span>
                <strong class="ml-1 text-gray-900 dark:text-gray-100">{{ $item['label'] }}</strong>
                <span class="ml-1 text-gray-500">(n={{ $item['sample_size'] }})</span>
              </div>
              <span class="font-mono font-semibold text-emerald-700 dark:text-emerald-300">+{{ number_format($item['composite_impact'], 2) }} (Mood {{ sprintf('%+.2f', $item['mood_delta']) }})</span>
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
                <span class="rounded bg-rose-200/70 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-rose-900 dark:bg-rose-900 dark:text-rose-100">{{ $item['kind'] }}</span>
                <strong class="ml-1 text-gray-900 dark:text-gray-100">{{ $item['label'] }}</strong>
                <span class="ml-1 text-gray-500">(n={{ $item['sample_size'] }})</span>
              </div>
              <span class="font-mono font-semibold text-rose-700 dark:text-rose-300">{{ sprintf('%+.2f', $item['composite_impact']) }} (Mood {{ sprintf('%+.2f', $item['mood_delta']) }})</span>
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
            <option value="{{ $nt }}">{{ ucfirst($nt) }}</option>
          @endforeach
        </select>
        <input type="text" name="source_label" required placeholder="{{ __('Source entity (e.g. Marco)') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <input type="text" name="relation_type" required placeholder="{{ __('works_at / influenced / occurred_at') }}" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100" />
        <select name="target_node_type" class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100">
          @foreach ($nodeTypes as $nt)
            <option value="{{ $nt }}" @selected($nt === 'organization')>{{ ucfirst($nt) }}</option>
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
