<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

use App\Actions\GetJournalAnalytics;
use App\Models\Decision;
use App\Models\Goal;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Services\Intelligence\AutobiographicalAnalyzer;
use App\Services\Intelligence\DecisionIntelligenceService;
use App\Services\Intelligence\KnowledgeGraphService;
use App\Services\Intelligence\PeopleIntelligenceService;
use Illuminate\Support\Facades\DB;

/**
 * Single integration boundary between existing deterministic Analytics / PLIS services
 * and Owner Intelligence. Guarantees ZERO duplication of statistical calculations.
 */
final readonly class OwnerAnalyticsBridge
{
    public function __construct(
        private KnowledgeGraphService $graphService = new KnowledgeGraphService(),
        private PeopleIntelligenceService $peopleService = new PeopleIntelligenceService(),
        private DecisionIntelligenceService $decisionService = new DecisionIntelligenceService(),
    ) {}

    /**
     * Compute a lightweight hash representing the current state of journal inputs so
     * incremental recalculation runs can safely skip redundant full analyses.
     */
    public function computeInputSignature(Journal $journal, ?string $from = null, ?string $to = null): string
    {
        $entriesAgg = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->selectRaw('COUNT(*) as cnt, MAX(updated_at) as max_upd')
            ->first();

        $goalsAgg = Goal::query()
            ->where('journal_id', $journal->id)
            ->selectRaw('COUNT(*) as cnt, MAX(updated_at) as max_upd')
            ->first();

        $decisionsAgg = Decision::query()
            ->where('journal_id', $journal->id)
            ->selectRaw('COUNT(*) as cnt, MAX(updated_at) as max_upd')
            ->first();

        $richCount = DB::table('rich_texts')
            ->where('record_type', JournalEntry::class)
            ->count();

        $payload = implode('|', [
            'j:' . $journal->id,
            'r:' . ($from ?? 'all') . ':' . ($to ?? 'all'),
            'e:' . (int) ($entriesAgg->cnt ?? 0) . ':' . (string) ($entriesAgg->max_upd ?? ''),
            'g:' . (int) ($goalsAgg->cnt ?? 0) . ':' . (string) ($goalsAgg->max_upd ?? ''),
            'd:' . (int) ($decisionsAgg->cnt ?? 0) . ':' . (string) ($decisionsAgg->max_upd ?? ''),
            'rt:' . $richCount,
            'loc:' . app()->getLocale(),
            'v:1.1.0',
        ]);

        return hash('sha256', $payload);
    }

    /**
     * Collect unified read-only inputs from existing Analytics & Intelligence subsystems.
     *
     * @return array{
     *   analytics: array<string, mixed>,
     *   analytics_all: array<string, mixed>,
     *   life_impacts: array<string, mixed>,
     *   autobiographical: array<string, mixed>,
     *   people_directory: array<string, mixed>,
     *   decisions_summary: array<string, mixed>
     * }
     */
    public function gather(Journal $journal, ?string $from = null, ?string $to = null): array
    {
        $range = ($from !== null && $to !== null) ? 'custom' : 'all';

        $analytics = (new GetJournalAnalytics(
            journal: $journal,
            range: $range,
            from: $from,
            to: $to,
        ))->execute();

        $analyticsAll = ($range === 'all')
            ? $analytics
            : (new GetJournalAnalytics(journal: $journal, range: 'all'))->execute();

        $lifeImpacts = $this->graphService->analyzeLifeImpacts($journal, 3);
        $autobiographical = (new AutobiographicalAnalyzer())->analyze($journal, $from, $to);
        $peopleDirectory = $this->peopleService->getDirectory($journal, null, 'interactions');
        $decisionsSummary = $this->decisionService->retrospectiveSummary($journal);

        return [
            'analytics' => $analytics,
            'analytics_all' => $analyticsAll,
            'life_impacts' => $lifeImpacts,
            'autobiographical' => $autobiographical,
            'people_directory' => $peopleDirectory,
            'decisions_summary' => $decisionsSummary,
        ];
    }

    /**
     * Reusable period-scoped quantitative snapshot for Then vs. Now comparisons.
     *
     * @return array<string, mixed>
     */
    public function gatherPeriodSummary(Journal $journal, string $from, string $to): array
    {
        $analytics = (new GetJournalAnalytics(
            journal: $journal,
            range: 'custom',
            from: $from,
            to: $to,
        ))->execute();

        return [
            'from' => $from,
            'to' => $to,
            'entries_count' => (int) ($analytics['period']['entries_count'] ?? 0),
            'days_span' => (int) ($analytics['period']['days_span'] ?? 0),
            'coverage_pct' => (float) ($analytics['advanced']['data_coverage']['coverage_pct'] ?? 0.0),
            'summary' => $analytics['summary'] ?? [],
            'distributions' => $analytics['distributions'] ?? [],
            'streaks' => $analytics['streaks'] ?? [],
            'analytics_url' => route('journal.analytics.index', [
                'slug' => $journal->slug,
                'range' => 'custom',
                'from' => $from,
                'to' => $to,
            ]),
        ];
    }
}
