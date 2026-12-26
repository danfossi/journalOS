<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\KnowledgeGraphEdge;
use App\Services\Intelligence\KnowledgeGraphService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalKnowledgeGraphController extends Controller
{
    public function index(Request $request, KnowledgeGraphService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $nodeType = is_string($request->query('type')) ? $request->query('type') : 'all';
        $relationType = is_string($request->query('relation')) && $request->query('relation') !== '' ? $request->query('relation') : 'all';
        $asOfDate = is_string($request->query('as_of')) && $request->query('as_of') !== '' ? $request->query('as_of') : null;
        $search = is_string($request->query('q')) && mb_trim($request->query('q')) !== '' ? mb_trim($request->query('q')) : null;
        $focusNode = is_string($request->query('focus')) && $request->query('focus') !== '' ? $request->query('focus') : null;

        $snapshot = $service->getGraphSnapshot($journal, $nodeType, $asOfDate, $search, 140, $relationType);
        $impacts = $service->analyzeLifeImpacts($journal);
        $traversal = $focusNode !== null ? $service->traverse($journal, $focusNode, 2) : null;

        $relationTypes = KnowledgeGraphEdge::query()
            ->where('journal_id', $journal->id)
            ->distinct()
            ->orderBy('relation_type')
            ->pluck('relation_type')
            ->all();

        $totalAllEdges = KnowledgeGraphEdge::query()->where('journal_id', $journal->id)->count();
        $totalConfirmedEdges = KnowledgeGraphEdge::query()->where('journal_id', $journal->id)->where('verification_status', 'verified')->count();

        return view('app.journal.graph.index', [
            'journal' => $journal,
            'snapshot' => $snapshot,
            'impacts' => $impacts,
            'traversal' => $traversal,
            'filters' => [
                'type' => $nodeType,
                'relation' => $relationType,
                'as_of' => $asOfDate ?? '',
                'q' => $search ?? '',
                'focus' => $focusNode ?? '',
            ],
            'nodeTypes' => KnowledgeGraphEdge::NODE_TYPES,
            'relationTypes' => $relationTypes,
            'totalAllEdges' => $totalAllEdges,
            'totalConfirmedEdges' => $totalConfirmedEdges,
        ]);
    }

    public function sync(Request $request, KnowledgeGraphService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $res = $service->syncGraphFromJournal($journal);

        return back()->with('status', __('Knowledge Graph synchronized (:count total relationships).', ['count' => $res['total_edges']]));
    }

    public function storeEdge(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'source_node_type' => ['required', 'string', 'in:' . implode(',', KnowledgeGraphEdge::NODE_TYPES)],
            'source_label' => ['required', 'string', 'max:200'],
            'relation_type' => ['required', 'string', 'max:64'],
            'target_node_type' => ['required', 'string', 'in:' . implode(',', KnowledgeGraphEdge::NODE_TYPES)],
            'target_label' => ['required', 'string', 'max:200'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
        ]);

        $rel = mb_strtolower(str_replace(' ', '_', mb_trim($validated['relation_type'])));

        KnowledgeGraphEdge::query()->updateOrCreate([
            'journal_id' => $journal->id,
            'source_node_type' => $validated['source_node_type'],
            'source_node_id' => abs(crc32(mb_strtolower($validated['source_label']))),
            'relation_type' => $rel,
            'target_node_type' => $validated['target_node_type'],
            'target_node_id' => abs(crc32(mb_strtolower($validated['target_label']))),
        ], [
            'source_label' => mb_trim($validated['source_label']),
            'target_label' => mb_trim($validated['target_label']),
            'weight' => 2.0,
            'valid_from' => $validated['valid_from'] ?? null,
            'valid_until' => $validated['valid_until'] ?? null,
            'inference_level' => 'observed',
            'verification_status' => 'verified',
            'confidence' => 1.0,
        ]);

        return back()->with('status', __('Confirmed relationship added to Knowledge Graph.'));
    }

    public function destroyEdge(Request $request, string $slug, int $edge): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        KnowledgeGraphEdge::query()
            ->where('journal_id', $journal->id)
            ->whereKey($edge)
            ->delete();

        return back()->with('status', __('Relationship removed from Knowledge Graph.'));
    }
}
