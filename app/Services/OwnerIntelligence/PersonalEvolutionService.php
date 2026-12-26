<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

use App\Models\Goal;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\OwnerIntelligenceItem;
use App\Models\OwnerIntelligencePattern;
use App\Models\OwnerIntelligenceSnapshot;
use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Longitudinal Personal Evolution & Belief/Knowledge Evolution Engine.
 * Reuses existing owner_intelligence_snapshots (snapshot_type = 'evolution_snapshot'),
 * owner_intelligence_items (domain_key = 'identity'), and OwnerAnalyticsBridge.
 */
final readonly class PersonalEvolutionService
{
    public const array KNOWLEDGE_CATEGORIES = [
        'personal_value',
        'declared_principle',
        'belief',
        'opinion',
        'preference',
        'interest',
        'priority',
        'aspiration',
        'boundary',
        'self_perception',
    ];

    /**
     * Sensitive belief categories MUST be explicitly declared by the owner —
     * never inferred from indirect behavioral evidence.
     */
    public const array DECLARED_ONLY_CATEGORIES = [
        'personal_value',
        'declared_principle',
        'belief',
        'boundary',
        'self_perception',
    ];

    private const array MOOD_SCORES = [
        'terrible' => 1.0,
        'bad' => 2.0,
        'okay' => 3.0,
        'good' => 4.0,
        'great' => 5.0,
    ];

    private const array ENERGY_SCORES = [
        'very low' => 1.0,
        'low' => 2.0,
        'normal' => 3.0,
        'high' => 4.0,
        'very high' => 5.0,
    ];

    public function __construct(
        private OwnerAnalyticsBridge $bridge = new OwnerAnalyticsBridge(),
        private OwnerKnowledgeStore $store = new OwnerKnowledgeStore(),
    ) {}

    public function captureSnapshot(
        Journal $journal,
        User $owner,
        ?string $from = null,
        ?string $to = null,
        ?string $label = null,
    ): OwnerIntelligenceSnapshot {
        $periodFrom = $from ?? now()->subYear()->toDateString();
        $periodTo = $to ?? now()->toDateString();
        $periodLabel = $label !== null && mb_trim($label) !== ''
            ? mb_trim($label)
            : "{$periodFrom} → {$periodTo}";

        $bridgeSummary = $this->bridge->gatherPeriodSummary($journal, $periodFrom, $periodTo);
        $metrics = $this->extractDimensionMetrics($journal, $periodFrom, $periodTo);

        $beliefs = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('domain_key', 'identity')
            ->whereIn('category', self::KNOWLEDGE_CATEGORIES)
            ->where('is_current', true)
            ->where('is_hidden', false)
            ->get(['category', 'title', 'summary', 'classification', 'valid_from']);

        $prev = OwnerIntelligenceSnapshot::query()
            ->where('journal_id', $journal->id)
            ->where('snapshot_type', 'evolution_snapshot')
            ->latest('version')
            ->first();

        return OwnerIntelligenceSnapshot::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $owner->id,
            'snapshot_type' => 'evolution_snapshot',
            'period_label' => mb_substr($periodLabel, 0, 80),
            'period_from' => $periodFrom,
            'period_to' => $periodTo,
            'version' => $prev !== null ? ($prev->version + 1) : 1,
            'overall_coverage_pct' => (float) ($bridgeSummary['coverage_pct'] ?? 0.0),
            'domain_summaries' => $metrics,
            'key_characteristics' => $beliefs->map(static fn(OwnerIntelligenceItem $b): array => [
                'category' => $b->category,
                'title' => $b->title,
                'classification' => $b->classification,
            ])->values()->all(),
            'important_changes' => [
                'entries_count' => $metrics['entries_count'],
                'top_hobbies' => $metrics['lifestyle']['hobbies'],
                'top_contacts' => $metrics['social']['top_contacts'],
                'active_goals' => $metrics['professional']['active_goals'],
            ],
            'metadata' => [
                'analytics_url' => $bridgeSummary['analytics_url'] ?? null,
                'captured_via' => 'personal_evolution_service',
            ],
        ]);
    }

    /**
     * Compare two historical periods across 6 dimensions with explicit tracking-methodology guards.
     *
     * @return array<string, mixed>
     */
    public function comparePeriods(
        Journal $journal,
        string $fromA,
        string $toA,
        string $fromB,
        string $toB,
    ): array {
        $sumA = $this->bridge->gatherPeriodSummary($journal, $fromA, $toA);
        $sumB = $this->bridge->gatherPeriodSummary($journal, $fromB, $toB);
        $mA = $this->extractDimensionMetrics($journal, $fromA, $toA);
        $mB = $this->extractDimensionMetrics($journal, $fromB, $toB);

        $covA = (float) ($sumA['coverage_pct'] ?? 0.0);
        $covB = (float) ($sumB['coverage_pct'] ?? 0.0);
        $cntA = (int) ($mA['entries_count'] ?? 0);
        $cntB = (int) ($mB['entries_count'] ?? 0);

        $methodologyWarning = abs($covA - $covB) >= 20.0 || $cntA < 10 || $cntB < 10;
        $warningText = $methodologyWarning
            ? (string) __('Tracking coverage differs substantially between periods (:cntA entries / :covA% vs :cntB entries / :covB%). Observed differences may reflect tracking gaps rather than genuine life changes.', [
                'cntA' => $cntA,
                'covA' => number_format($covA, 1),
                'cntB' => $cntB,
                'covB' => number_format($covB, 1),
            ])
            : null;

        $changes = [];
        $pushNumeric = static function (
            string $dimension,
            string $metric,
            ?float $valA,
            ?float $valB,
            string $unit = '',
        ) use (&$changes, $cntA, $cntB, $fromA, $toA, $fromB, $toB): void {
            if ($valA === null && $valB === null) {
                return;
            }
            $delta = ($valA !== null && $valB !== null) ? round($valB - $valA, 2) : null;
            $changes[] = [
                'dimension' => $dimension,
                'metric' => $metric,
                'value_a' => $valA,
                'value_b' => $valB,
                'delta' => $delta,
                'unit' => $unit,
                'magnitude' => $delta === null ? 'insufficient_pair' : (abs($delta) >= 0.5 ? 'large' : (abs($delta) >= 0.2 ? 'moderate' : 'small')),
                'confidence' => min(0.90, max(0.25, min($cntA, $cntB) / 30.0)),
                'period_a' => "{$fromA} → {$toA}",
                'period_b' => "{$fromB} → {$toB}",
            ];
        };

        $pushNumeric('psychological_emotional', 'avg_mood', $mA['emotional']['avg_mood'], $mB['emotional']['avg_mood'], '/5');
        $pushNumeric('psychological_emotional', 'avg_energy', $mA['emotional']['avg_energy'], $mB['emotional']['avg_energy'], '/5');
        $pushNumeric('lifestyle', 'avg_sleep_hours', $mA['lifestyle']['avg_sleep_hours'], $mB['lifestyle']['avg_sleep_hours'], 'h');
        $pushNumeric('behavioral', 'workout_rate_pct', $mA['behavioral']['workout_rate_pct'], $mB['behavioral']['workout_rate_pct'], '%');
        $pushNumeric('behavioral', 'hobby_rate_pct', $mA['behavioral']['hobby_rate_pct'], $mB['behavioral']['hobby_rate_pct'], '%');
        $pushNumeric('professional', 'procrastination_rate_pct', $mA['professional']['procrastination_rate_pct'], $mB['professional']['procrastination_rate_pct'], '%');

        $hobbiesA = array_keys($mA['lifestyle']['hobbies']);
        $hobbiesB = array_keys($mB['lifestyle']['hobbies']);
        $contactsA = array_keys($mA['social']['top_contacts']);
        $contactsB = array_keys($mB['social']['top_contacts']);

        return [
            'period_a' => ['from' => $fromA, 'to' => $toA, 'coverage_pct' => $covA, 'metrics' => $mA],
            'period_b' => ['from' => $fromB, 'to' => $toB, 'coverage_pct' => $covB, 'metrics' => $mB],
            'tracking_methodology_warning' => $methodologyWarning,
            'tracking_methodology_explanation' => $warningText,
            'changes' => $changes,
            'dimensions' => [
                'identity_values' => [
                    'declared_beliefs_count' => OwnerIntelligenceItem::query()
                        ->where('journal_id', $journal->id)
                        ->where('domain_key', 'identity')
                        ->whereIn('category', self::KNOWLEDGE_CATEGORIES)
                        ->where('is_current', true)
                        ->count(),
                ],
                'behavioral' => [
                    'gained_hobbies' => array_values(array_diff($hobbiesB, $hobbiesA)),
                    'abandoned_hobbies' => array_values(array_diff($hobbiesA, $hobbiesB)),
                    'workout_delta_pct' => ($mA['behavioral']['workout_rate_pct'] !== null && $mB['behavioral']['workout_rate_pct'] !== null)
                        ? round($mB['behavioral']['workout_rate_pct'] - $mA['behavioral']['workout_rate_pct'], 1)
                        : null,
                ],
                'psychological_emotional' => [
                    'mood_delta' => ($mA['emotional']['avg_mood'] !== null && $mB['emotional']['avg_mood'] !== null)
                        ? round($mB['emotional']['avg_mood'] - $mA['emotional']['avg_mood'], 2)
                        : null,
                    'energy_delta' => ($mA['emotional']['avg_energy'] !== null && $mB['emotional']['avg_energy'] !== null)
                        ? round($mB['emotional']['avg_energy'] - $mA['emotional']['avg_energy'], 2)
                        : null,
                ],
                'social' => [
                    'new_top_contacts' => array_values(array_diff($contactsB, $contactsA)),
                    'faded_top_contacts' => array_values(array_diff($contactsA, $contactsB)),
                ],
                'professional' => [
                    'work_modes_a' => $mA['professional']['work_modes'],
                    'work_modes_b' => $mB['professional']['work_modes'],
                ],
                'lifestyle' => [
                    'sleep_delta_hours' => ($mA['lifestyle']['avg_sleep_hours'] !== null && $mB['lifestyle']['avg_sleep_hours'] !== null)
                        ? round($mB['lifestyle']['avg_sleep_hours'] - $mA['lifestyle']['avg_sleep_hours'], 2)
                        : null,
                ],
            ],
        ];
    }

    /**
     * Record or evolve a personal value, principle, belief, interest, priority, or boundary.
     * Sensitive belief categories strictly require classification = 'declared'.
     */
    public function recordKnowledgeBelief(
        Journal $journal,
        User $owner,
        string $category,
        string $title,
        string $statement,
        string $classification = 'declared',
        ?string $validFrom = null,
        ?string $attributeKey = null,
    ): OwnerIntelligenceItem {
        if (!in_array($category, self::KNOWLEDGE_CATEGORIES, true)) {
            throw new InvalidArgumentException("Invalid knowledge category: {$category}");
        }

        if (in_array($category, self::DECLARED_ONLY_CATEGORIES, true) && $classification !== 'declared') {
            throw new InvalidArgumentException("Category '{$category}' must be explicitly declared, never inferred from indirect behavior.");
        }

        $safeCls = in_array($classification, ['declared', 'observed', 'inferred'], true) ? $classification : 'declared';
        $attrKey = $attributeKey !== null && mb_trim($attributeKey) !== ''
            ? Str::slug($attributeKey, '_')
            : 'belief_' . Str::slug($category . '_' . $title, '_');

        return $this->store->upsertItem($journal, $owner, [
            'domain_key' => 'identity',
            'category' => $category,
            'attribute_key' => mb_substr($attrKey, 0, 120),
            'title' => mb_substr(mb_trim($title), 0, 255),
            'summary' => mb_trim($statement),
            'structured_value' => [
                'statement' => mb_trim($statement),
                'category' => $category,
                'recorded_on' => now()->toDateString(),
            ],
            'classification' => $safeCls,
            'missing_state' => 'true',
            'confidence' => $safeCls === 'declared' ? 1.0 : 0.65,
            'verification_status' => $safeCls === 'declared' ? 'confirmed' : 'unverified',
            'sample_size' => 1,
            'first_observed_at' => $validFrom ?? now()->toDateString(),
            'last_observed_at' => now()->toDateString(),
            'valid_from' => $validFrom ?? now()->toDateString(),
        ]);
    }

    /**
     * Query current & historical beliefs/values (optionally as of a past date).
     *
     * @return array<string, mixed>
     */
    public function getBeliefEvolution(Journal $journal, ?string $asOfDate = null): array
    {
        $all = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('domain_key', 'identity')
            ->whereIn('category', self::KNOWLEDGE_CATEGORIES)
            ->where('is_hidden', false)
            ->orderByDesc('version')
            ->orderBy('category')
            ->get();

        $asOfItems = $asOfDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOfDate) === 1
            ? $all->filter(static function (OwnerIntelligenceItem $item) use ($asOfDate): bool {
                $from = $item->valid_from?->toDateString() ?? $item->first_observed_at?->toDateString();
                $until = $item->valid_until?->toDateString();
                if ($from !== null && $from > $asOfDate) {
                    return false;
                }
                if ($until !== null && $until < $asOfDate) {
                    return false;
                }

                return true;
            })->values()
            : $all->where('is_current', true)->values();

        $stableValues = $all->where('is_current', true)
            ->whereIn('category', ['personal_value', 'declared_principle'])
            ->values();

        $contradictions = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->where('pattern_type', 'self_contradiction')
            ->get(['id', 'title', 'description', 'evidence_dates']);

        return [
            'as_of_date' => $asOfDate,
            'active_or_as_of' => $asOfItems,
            'history' => $all->where('is_current', false)->values(),
            'stable_values' => $stableValues,
            'value_action_contradictions' => $contradictions,
            'categories' => self::KNOWLEDGE_CATEGORIES,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractDimensionMetrics(Journal $journal, string $from, string $to): array
    {
        $fromInt = (int) str_replace('-', '', $from);
        $toInt = (int) str_replace('-', '', $to);

        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->whereRaw('(year * 10000 + month * 100 + day) BETWEEN ? AND ?', [$fromInt, $toInt])
            ->with(['moduleMood', 'moduleEnergy', 'moduleSleep', 'modulePhysicalActivity', 'moduleHobbies', 'moduleWork', 'people'])
            ->get();

        $moods = [];
        $energies = [];
        $sleeps = [];
        $workoutDays = 0;
        $hobbyDays = 0;
        $procrastinated = 0;
        $workedDays = 0;
        $workModes = [];
        $hobbies = [];
        $contacts = [];

        foreach ($entries as $e) {
            $mRaw = $e->moduleMood?->mood;
            if (is_string($mRaw) && isset(self::MOOD_SCORES[$mRaw])) {
                $moods[] = self::MOOD_SCORES[$mRaw];
            }
            $eRaw = $e->moduleEnergy?->energy;
            if (is_string($eRaw) && isset(self::ENERGY_SCORES[$eRaw])) {
                $energies[] = self::ENERGY_SCORES[$eRaw];
            }
            $sMins = $e->moduleSleep !== null ? (int) ($e->moduleSleep->sleep_duration_in_minutes ?? 0) : 0;
            if ($sMins > 0) {
                $sleeps[] = $sMins / 60.0;
            }
            if ($e->modulePhysicalActivity?->has_done_physical_activity === 'yes') {
                $workoutDays++;
            }
            if ($e->moduleHobbies?->did_hobbies === 'yes') {
                $hobbyDays++;
                foreach ((array) ($e->moduleHobbies->hobby_types ?? []) as $ht) {
                    if (is_string($ht) && $ht !== '') {
                        $hobbies[$ht] = ($hobbies[$ht] ?? 0) + 1;
                    }
                }
            }
            if ($e->moduleWork?->worked === 'yes') {
                $workedDays++;
                $wm = (string) ($e->moduleWork->work_mode ?? 'unspecified');
                $workModes[$wm] = ($workModes[$wm] ?? 0) + 1;
                if ($e->moduleWork->work_procrastinated === 'yes') {
                    $procrastinated++;
                }
            }
            foreach ($e->people as $person) {
                /** @var JournalPerson $person */
                $contacts[$person->name] = ($contacts[$person->name] ?? 0) + 1;
            }
        }

        arsort($hobbies);
        arsort($contacts);
        $count = $entries->count();

        $activeGoals = Goal::query()
            ->where('journal_id', $journal->id)
            ->where('status', 'active')
            ->count();

        return [
            'entries_count' => $count,
            'emotional' => [
                'avg_mood' => $moods !== [] ? round(array_sum($moods) / count($moods), 2) : null,
                'avg_energy' => $energies !== [] ? round(array_sum($energies) / count($energies), 2) : null,
            ],
            'behavioral' => [
                'workout_rate_pct' => $count > 0 ? round(($workoutDays / $count) * 100.0, 1) : null,
                'hobby_rate_pct' => $count > 0 ? round(($hobbyDays / $count) * 100.0, 1) : null,
            ],
            'lifestyle' => [
                'avg_sleep_hours' => $sleeps !== [] ? round(array_sum($sleeps) / count($sleeps), 2) : null,
                'hobbies' => array_slice($hobbies, 0, 8, true),
            ],
            'social' => [
                'top_contacts' => array_slice($contacts, 0, 8, true),
            ],
            'professional' => [
                'worked_days' => $workedDays,
                'work_modes' => $workModes,
                'procrastination_rate_pct' => $workedDays > 0 ? round(($procrastinated / $workedDays) * 100.0, 1) : null,
                'active_goals' => $activeGoals,
            ],
        ];
    }
}
