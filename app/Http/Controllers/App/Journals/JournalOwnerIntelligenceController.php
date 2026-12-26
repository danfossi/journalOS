<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\OwnerIntelligenceFeedback;
use App\Models\OwnerIntelligenceItem;
use App\Models\OwnerIntelligenceReport;
use App\Services\OwnerIntelligence\OwnerDomainRegistry;
use App\Services\OwnerIntelligence\OwnerIntelligenceEngine;
use App\Services\OwnerIntelligence\OwnerKnowledgeStore;
use App\Services\OwnerIntelligence\TheMirrorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class JournalOwnerIntelligenceController extends Controller
{
    public function index(Request $request, OwnerIntelligenceEngine $engine): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $overview = $engine->getOverview($journal);

        $comparison = null;
        $compareInputs = [
            'from_a' => is_string($request->query('from_a')) ? $request->query('from_a') : now()->subYears(1)->startOfYear()->toDateString(),
            'to_a' => is_string($request->query('to_a')) ? $request->query('to_a') : now()->subYears(1)->endOfYear()->toDateString(),
            'from_b' => is_string($request->query('from_b')) ? $request->query('from_b') : now()->startOfYear()->toDateString(),
            'to_b' => is_string($request->query('to_b')) ? $request->query('to_b') : now()->toDateString(),
        ];

        if ($request->filled('from_a') && $request->filled('to_a') && $request->filled('from_b') && $request->filled('to_b')) {
            $validated = $request->validate([
                'from_a' => ['required', 'date_format:Y-m-d'],
                'to_a' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_a'],
                'from_b' => ['required', 'date_format:Y-m-d'],
                'to_b' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_b'],
            ]);
            $comparison = $engine->comparePeriods(
                $journal,
                $validated['from_a'],
                $validated['to_a'],
                $validated['from_b'],
                $validated['to_b'],
            );
            $compareInputs = $validated;
        }

        return view('app.journal.owner-intelligence.index', [
            'journal' => $journal,
            'overview' => $overview,
            'comparison' => $comparison,
            'compareInputs' => $compareInputs,
        ]);
    }

    public function domain(Request $request, string $slug, string $domain, OwnerIntelligenceEngine $engine): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        if (!OwnerDomainRegistry::isValid($domain)) {
            abort(404);
        }

        $detail = $engine->getDomainDetail($journal, $domain);
        $overview = $engine->getOverview($journal);

        return view('app.journal.owner-intelligence.domain', [
            'journal' => $journal,
            'detail' => $detail,
            'allDomains' => $overview['domains'],
        ]);
    }

    public function mirror(Request $request): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $reports = OwnerIntelligenceReport::query()
            ->where('journal_id', $journal->id)
            ->where('report_type', 'the_mirror')
            ->orderByDesc('version')
            ->get();

        $selectedVersion = $request->query('version');
        $activeReport = $selectedVersion !== null && is_numeric($selectedVersion)
            ? $reports->firstWhere('version', (int) $selectedVersion) ?? $reports->first()
            : $reports->first();

        return view('app.journal.owner-intelligence.mirror', [
            'journal' => $journal,
            'reports' => $reports,
            'activeReport' => $activeReport,
        ]);
    }

    public function analyze(Request $request, OwnerIntelligenceEngine $engine): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $force = $request->boolean('force', false);
        $run = $engine->runAnalysis(
            journal: $journal,
            owner: $owner,
            runType: $force ? 'full' : 'incremental',
            force: $force,
        );

        return back()->with('status', __('Owner Intelligence analysis completed in :ms ms.', [
            'ms' => (int) ($run->duration_ms ?? 0),
        ]));
    }

    public function generateMirror(Request $request, TheMirrorService $mirrorService): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $useAi = $request->boolean('use_ai', false);
        $report = $mirrorService->generate($journal, $owner, $useAi);

        return redirect()
            ->route('journal.owner-intelligence.mirror', ['slug' => $journal->slug, 'version' => $report->version])
            ->with('status', __('Generated :title.', ['title' => $report->title]));
    }

    public function storeIdentity(Request $request, OwnerKnowledgeStore $store): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $validated = $request->validate([
            'category' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'value_text' => ['required', 'string', 'max:2000'],
            'attribute_key' => ['nullable', 'string', 'max:120'],
        ]);

        $attrKey = !empty($validated['attribute_key'])
            ? Str::slug($validated['attribute_key'], '_')
            : 'declared_' . Str::slug($validated['category'] . '_' . $validated['title'], '_');

        $store->declareIdentityAttribute(
            journal: $journal,
            owner: $owner,
            category: $validated['category'],
            attributeKey: mb_substr($attrKey, 0, 120),
            title: $validated['title'],
            valueText: $validated['value_text'],
            domainKey: 'identity',
        );

        return back()->with('status', __('Self-declared identity attribute saved.'));
    }

    public function feedback(
        Request $request,
        string $slug,
        int $item,
        OwnerKnowledgeStore $store,
    ): RedirectResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $record = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($item);

        $validated = $request->validate([
            'action' => ['required', 'string', 'in:' . implode(',', OwnerIntelligenceFeedback::ACTIONS)],
            'note' => ['nullable', 'string', 'max:2000'],
            'corrected_summary' => ['nullable', 'string', 'max:5000'],
            'corrected_title' => ['nullable', 'string', 'max:255'],
        ]);

        $correctedValue = null;
        if ($validated['action'] === 'correct') {
            $correctedValue = array_filter([
                'title' => $validated['corrected_title'] ?? null,
                'summary' => $validated['corrected_summary'] ?? null,
            ], static fn (?string $v): bool => $v !== null && mb_trim($v) !== '');
        }

        $store->recordFeedback(
            journal: $journal,
            owner: $owner,
            item: $record,
            action: $validated['action'],
            note: $validated['note'] ?? null,
            correctedValue: $correctedValue,
        );

        return back()->with('status', __('Feedback recorded (:action). Original provenance preserved.', ['action' => $validated['action']]));
    }

    public function destroyItem(
        Request $request,
        string $slug,
        int $item,
        OwnerKnowledgeStore $store,
    ): RedirectResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $record = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($item);

        $store->recordFeedback($journal, $owner, $record, 'delete', 'Deleted from Owner Intelligence UI');

        return back()->with('status', __('Intelligence item and its supporting evidence deleted.'));
    }
}
