<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\KnowledgeValidationIssue;
use App\Models\OwnerIntelligenceFeedback;
use App\Models\OwnerIntelligenceItem;
use App\Models\OwnerIntelligencePattern;
use App\Models\OwnerIntelligenceReport;
use App\Services\Intelligence\KnowledgeValidationService;
use App\Services\Intelligence\TimelineHeadlineService;
use App\Services\OwnerIntelligence\LifePatternDiscoveryService;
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

        $evidenceDetails = [];
        if ($activeReport !== null && is_array($activeReport->evidence_references) && $activeReport->evidence_references !== []) {
            $dates = [];
            foreach ($activeReport->evidence_references as $rawDate) {
                $cleanDate = mb_trim((string) $rawDate);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $cleanDate) === 1) {
                    $dates[] = $cleanDate;
                }
            }
            $dates = array_values(array_unique($dates));

            if ($dates !== []) {
                $patternsByDate = [];
                $allPatterns = OwnerIntelligencePattern::query()
                    ->where('journal_id', $journal->id)
                    ->get(['title', 'evidence_dates']);
                foreach ($allPatterns as $pat) {
                    foreach ((array) ($pat->evidence_dates ?? []) as $pd) {
                        if (is_string($pd) && in_array($pd, $dates, true)) {
                            $patternsByDate[$pd][] = $pat->title;
                        }
                    }
                }

                $headlineService = new TimelineHeadlineService();
                $ownerSelfNames = $headlineService->ownerSelfNames($journal);
                $dateTuples = array_map(static function (string $d): int {
                    return (int) str_replace('-', '', $d);
                }, $dates);

                $entriesByDate = JournalEntry::query()
                    ->where('journal_id', $journal->id)
                    ->whereRaw('(year * 10000 + month * 100 + day) IN (' . implode(',', array_fill(0, count($dateTuples), '?')) . ')', $dateTuples)
                    ->with(['richTextNotes', 'moduleMood', 'moduleWork', 'modulePhysicalActivity', 'moduleHobbies', 'moduleTravel', 'lifeEvents', 'tags', 'people'])
                    ->get()
                    ->keyBy(static fn(JournalEntry $e): string => sprintf('%04d-%02d-%02d', $e->year, $e->month, $e->day));

                foreach ($dates as $dStr) {
                    [$yy, $mm, $dd] = array_map('intval', explode('-', $dStr));
                    $entry = $entriesByDate->get($dStr);
                    $headline = null;
                    $excerpt = null;
                    $mood = null;

                    if ($entry !== null) {
                        $plainNote = $entry->richTextNotes !== null
                            ? mb_trim(strip_tags(html_entity_decode((string) ($entry->richTextNotes->body ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
                            : '';
                        $headline = $headlineService->extractEntryHeadline($entry, $plainNote, $ownerSelfNames);
                        $excerpt = $plainNote !== '' ? $headlineService->extractCleanExcerpt($plainNote, 200) : null;
                        $mood = $entry->moduleMood?->mood;
                    }

                    $evidenceDetails[$dStr] = [
                        'date' => $dStr,
                        'url' => route('journal.entry.show', ['slug' => $journal->slug, 'year' => $yy, 'month' => $mm, 'day' => $dd]),
                        'has_entry' => $entry !== null,
                        'headline' => $headline,
                        'excerpt' => $excerpt,
                        'mood' => $mood,
                        'patterns' => array_values(array_unique($patternsByDate[$dStr] ?? [])),
                    ];
                }
            }
        }

        return view('app.journal.owner-intelligence.mirror', [
            'journal' => $journal,
            'reports' => $reports,
            'activeReport' => $activeReport,
            'evidenceDetails' => $evidenceDetails,
        ]);
    }

    public function destroyMirror(Request $request, string $slug, int $report): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        OwnerIntelligenceReport::query()
            ->where('journal_id', $journal->id)
            ->where('report_type', 'the_mirror')
            ->whereKey($report)
            ->firstOrFail()
            ->delete();

        return redirect()
            ->route('journal.owner-intelligence.mirror', ['slug' => $journal->slug])
            ->with('status', __('Self-Analysis Report deleted.'));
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
            ], static fn(?string $v): bool => $v !== null && mb_trim($v) !== '');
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

    public function validation(Request $request, KnowledgeValidationService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $status = is_string($request->query('status')) ? $request->query('status') : 'open';
        $type = is_string($request->query('type')) ? $request->query('type') : 'all';
        $severity = is_string($request->query('severity')) ? $request->query('severity') : 'all';

        $data = $service->dashboardData($journal, $status, $type, $severity);

        return view('app.journal.owner-intelligence.validation', [
            'journal' => $journal,
            'data' => $data,
            'filters' => [
                'status' => $status,
                'type' => $type,
                'severity' => $severity,
            ],
        ]);
    }

    public function scanValidation(Request $request, KnowledgeValidationService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $result = $service->scan($journal, $owner);

        return back()->with('status', __('Validation scan complete: :created new, :updated updated, :open open issues.', [
            'created' => $result['created'],
            'updated' => $result['updated'],
            'open' => $result['open_issues_count'],
        ]));
    }

    public function resolveValidation(
        Request $request,
        string $slug,
        int $issue,
        KnowledgeValidationService $service,
    ): RedirectResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $record = KnowledgeValidationIssue::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($issue);

        $validated = $request->validate([
            'action' => ['required', 'string', 'in:' . implode(',', KnowledgeValidationIssue::RESOLUTION_ACTIONS)],
            'note' => ['nullable', 'string', 'max:2000'],
            'winning_assertion_id' => ['nullable', 'integer'],
        ]);

        $service->resolveIssue(
            issue: $record,
            user: $owner,
            action: $validated['action'],
            note: $validated['note'] ?? null,
            winningAssertionId: isset($validated['winning_assertion_id']) ? (int) $validated['winning_assertion_id'] : null,
        );

        return back()->with('status', __('Validation issue updated (:action). Original evidence preserved.', [
            'action' => $validated['action'],
        ]));
    }

    public function patterns(Request $request): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $category = is_string($request->query('category')) ? $request->query('category') : 'all';
        $lifecycle = is_string($request->query('lifecycle')) ? $request->query('lifecycle') : 'all';

        $query = OwnerIntelligencePattern::query()->where('journal_id', $journal->id);
        if ($category !== 'all' && $category !== '') {
            $query->where('pattern_category', $category);
        }
        if ($lifecycle !== 'all' && $lifecycle !== '') {
            $query->where('lifecycle_status', $lifecycle);
        }

        $patterns = $query->orderByDesc('novelty_score')->orderByDesc('occurrences_count')->get();
        $counts = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->selectRaw('lifecycle_status, COUNT(*) as cnt')
            ->groupBy('lifecycle_status')
            ->pluck('cnt', 'lifecycle_status');

        return view('app.journal.owner-intelligence.patterns', [
            'journal' => $journal,
            'patterns' => $patterns,
            'counts' => $counts,
            'filters' => [
                'category' => $category,
                'lifecycle' => $lifecycle,
            ],
        ]);
    }

    public function discoverPatterns(Request $request, LifePatternDiscoveryService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $owner = $request->user();

        $res = $service->discover($journal, $owner);

        return back()->with('status', __('Pattern discovery finished: :discovered new, :updated updated, :dormant dormant (:days days analyzed).', [
            'discovered' => $res['discovered_count'],
            'updated' => $res['updated_count'],
            'dormant' => $res['dormant_count'],
            'days' => $res['sample_days'],
        ]));
    }

    public function updatePatternStatus(
        Request $request,
        string $slug,
        int $pattern,
        LifePatternDiscoveryService $service,
    ): RedirectResponse {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($pattern);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', OwnerIntelligencePattern::LIFECYCLE_STATUSES)],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $service->transitionLifecycle($record, $validated['status'], $validated['note'] ?? null);

        return back()->with('status', __('Pattern status updated to :status.', ['status' => $validated['status']]));
    }
}
