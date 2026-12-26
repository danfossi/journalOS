<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Enums\InferenceLevel;
use App\Enums\VerificationStatus;
use App\Models\AssertionRevision;
use App\Models\DataAssertion;
use App\Models\Journal;
use App\Models\JournalEntity;
use App\Models\JournalEntry;
use App\Models\KnowledgeQualitySnapshot;
use App\Models\KnowledgeValidationIssue;
use App\Models\LifeEvent;
use App\Models\OwnerIntelligenceItem;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Cross-platform Knowledge Validation & Explainable Data Quality Engine.
 * Preserves original assertions/evidence during conflict resolution and strictly
 * separates Completeness, Validation, and Consistency scores.
 */
final class KnowledgeValidationService
{
    private const float LOW_CONFIDENCE_THRESHOLD = 0.60;

    private const int STALE_ASSERTION_DAYS = 180;

    private const float DUPLICATE_EVENT_SIMILARITY_PCT = 80.0;

    private const int MIN_CRITICAL_RECENT_DAYS = 14;

    private const int RECENT_WINDOW_DAYS = 90;

    /**
     * Execute an idempotent validation scan and refresh explainable quality snapshots.
     *
     * @return array{
     *   detected: int,
     *   created: int,
     *   updated: int,
     *   open_issues_count: int,
     *   by_type: array<string, int>,
     *   overall_snapshot: KnowledgeQualitySnapshot
     * }
     */
    public function scan(Journal $journal, User $owner): array
    {
        $created = 0;
        $updated = 0;
        $detected = 0;
        $byType = [];

        $recordIssue = function (array $payload) use ($journal, $owner, &$created, &$updated, &$detected, &$byType): void {
            $detected++;
            $issueType = (string) $payload['issue_type'];
            $byType[$issueType] = ($byType[$issueType] ?? 0) + 1;

            $existing = KnowledgeValidationIssue::query()
                ->where('journal_id', $journal->id)
                ->where('issue_key', $payload['issue_key'])
                ->first();

            if ($existing !== null) {
                if (in_array($existing->status, ['resolved', 'rejected'], true)) {
                    return;
                }

                $existing->update([
                    'severity' => $payload['severity'],
                    'title' => $payload['title'],
                    'description' => $payload['description'],
                    'proposed_resolution' => $payload['proposed_resolution'] ?? $existing->proposed_resolution,
                    'evidence_snapshot' => array_merge(
                        is_array($existing->evidence_snapshot) ? $existing->evidence_snapshot : [],
                        is_array($payload['evidence_snapshot'] ?? null) ? $payload['evidence_snapshot'] : [],
                    ),
                ]);
                $updated++;

                return;
            }

            KnowledgeValidationIssue::query()->create(array_merge($payload, [
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'status' => 'open',
                'detected_at' => now(),
            ]));
            $created++;
        };

        $this->scanAssertions($journal, $recordIssue);
        $this->scanDuplicateEvents($journal, $recordIssue);
        $this->scanJournalEntries($journal, $recordIssue);
        $this->scanOwnerIntelligenceItems($journal, $recordIssue);

        $snapshots = $this->computeQualityScores($journal, $owner);

        $openCount = KnowledgeValidationIssue::query()
            ->where('journal_id', $journal->id)
            ->whereIn('status', ['open', 'confirmed'])
            ->count();

        return [
            'detected' => $detected,
            'created' => $created,
            'updated' => $updated,
            'open_issues_count' => $openCount,
            'by_type' => $byType,
            'overall_snapshot' => $snapshots['overall'],
        ];
    }

    /**
     * Compute and persist explainable quality snapshots separated into
     * Completeness, Validation, and Consistency scores.
     *
     * @return array{
     *   overall: KnowledgeQualitySnapshot,
     *   domains: array<int, KnowledgeQualitySnapshot>,
     *   periods: array<int, KnowledgeQualitySnapshot>
     * }
     */
    public function computeQualityScores(Journal $journal, User $owner): array
    {
        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['moduleMood', 'moduleSleep', 'moduleWork', 'modulePhysicalActivity'])
            ->get();

        $assertions = DataAssertion::query()
            ->where('journal_id', $journal->id)
            ->whereNull('invalidated_at')
            ->whereNull('superseded_by_assertion_id')
            ->get();

        $openIssues = KnowledgeValidationIssue::query()
            ->where('journal_id', $journal->id)
            ->whereIn('status', ['open', 'confirmed'])
            ->get();

        $entryCount = $entries->count();
        $today = now()->toDateString();
        $cutoff = now()->subDays(self::RECENT_WINDOW_DAYS)->toDateString();
        $recentEntries = $entries->filter(static function (JournalEntry $e) use ($cutoff, $today): bool {
            $d = sprintf('%04d-%02d-%02d', $e->year, $e->month, $e->day);

            return $d >= $cutoff && $d <= $today;
        });

        $completenessModules = ['mood', 'sleep', 'work', 'physical_activity'];
        $filledSlots = 0;
        $totalSlots = max(1, $recentEntries->count() * count($completenessModules));
        $domainFilled = array_fill_keys($completenessModules, 0);

        foreach ($recentEntries as $e) {
            if ($e->moduleMood !== null) {
                $filledSlots++;
                $domainFilled['mood']++;
            }
            if ($e->moduleSleep !== null) {
                $filledSlots++;
                $domainFilled['sleep']++;
            }
            if ($e->moduleWork !== null) {
                $filledSlots++;
                $domainFilled['work']++;
            }
            if ($e->modulePhysicalActivity !== null) {
                $filledSlots++;
                $domainFilled['physical_activity']++;
            }
        }

        $completenessScore = $recentEntries->isNotEmpty()
            ? round(min(100.0, ($filledSlots / $totalSlots) * 100.0), 2)
            : 0.0;

        $totalAssertions = $assertions->count();
        $verifiedOrObserved = $assertions->filter(static function (DataAssertion $a): bool {
            return $a->verification_status === VerificationStatus::Verified
                || $a->inference_level === InferenceLevel::Observed;
        })->count();

        $validationScore = $totalAssertions > 0
            ? round(($verifiedOrObserved / $totalAssertions) * 100.0, 2)
            : ($entryCount > 0 ? 50.0 : 0.0);

        $conflictOrImpossibleCount = $openIssues
            ->whereIn('issue_type', ['conflicting_assertions', 'impossible_value', 'temporal_inconsistency', 'duplicate_event'])
            ->count();
        $consistencyPenalty = min(100.0, $conflictOrImpossibleCount * 8.0);
        $consistencyScore = round(max(0.0, 100.0 - $consistencyPenalty), 2);

        $overallScore = round(($completenessScore * 0.30) + ($validationScore * 0.40) + ($consistencyScore * 0.30), 2);

        $overall = KnowledgeQualitySnapshot::query()->updateOrCreate(
            [
                'journal_id' => $journal->id,
                'scope_type' => 'knowledge_base',
                'scope_key' => 'overall',
            ],
            [
                'user_id' => $owner->id,
                'completeness_score' => $completenessScore,
                'validation_score' => $validationScore,
                'consistency_score' => $consistencyScore,
                'overall_quality_score' => $overallScore,
                'open_issues_count' => $openIssues->count(),
                'explanation' => [
                    'note' => 'Completeness measures data presence only and is never confused with factual correctness.',
                    'recent_window_days' => self::RECENT_WINDOW_DAYS,
                    'recent_entries_count' => $recentEntries->count(),
                    'total_entries_count' => $entryCount,
                    'active_assertions_count' => $totalAssertions,
                    'verified_or_observed_assertions' => $verifiedOrObserved,
                    'consistency_issue_count' => $conflictOrImpossibleCount,
                ],
                'computed_at' => now(),
            ],
        );

        $domainSnapshots = [];
        foreach ($completenessModules as $domainKey) {
            $domCompleteness = $recentEntries->isNotEmpty()
                ? round(($domainFilled[$domainKey] / max(1, $recentEntries->count())) * 100.0, 2)
                : 0.0;
            $domAssertions = $assertions->where('domain', $domainKey);
            $domVerified = $domAssertions->filter(static fn(DataAssertion $a): bool => $a->verification_status === VerificationStatus::Verified || $a->inference_level === InferenceLevel::Observed)->count();
            $domValidation = $domAssertions->isNotEmpty()
                ? round(($domVerified / $domAssertions->count()) * 100.0, 2)
                : ($domainFilled[$domainKey] > 0 ? 50.0 : 0.0);
            $domIssues = $openIssues->where('domain', $domainKey);
            $domConsistency = round(max(0.0, 100.0 - min(100.0, $domIssues->count() * 12.0)), 2);

            $domainSnapshots[] = KnowledgeQualitySnapshot::query()->updateOrCreate(
                [
                    'journal_id' => $journal->id,
                    'scope_type' => 'domain',
                    'scope_key' => $domainKey,
                ],
                [
                    'user_id' => $owner->id,
                    'completeness_score' => $domCompleteness,
                    'validation_score' => $domValidation,
                    'consistency_score' => $domConsistency,
                    'overall_quality_score' => round(($domCompleteness * 0.30) + ($domValidation * 0.40) + ($domConsistency * 0.30), 2),
                    'open_issues_count' => $domIssues->count(),
                    'explanation' => [
                        'recent_filled_days' => $domainFilled[$domainKey],
                        'recent_entries_count' => $recentEntries->count(),
                        'active_assertions' => $domAssertions->count(),
                        'open_issues' => $domIssues->count(),
                    ],
                    'computed_at' => now(),
                ],
            );
        }

        $periodSnapshots = [];
        $byYear = $entries->groupBy(static fn(JournalEntry $e): int => $e->year)->sortKeysDesc()->take(5);
        foreach ($byYear as $year => $yearEntries) {
            $yearFilled = 0;
            $yearSlots = max(1, $yearEntries->count() * count($completenessModules));
            foreach ($yearEntries as $ye) {
                $yearFilled += ($ye->moduleMood !== null ? 1 : 0)
                    + ($ye->moduleSleep !== null ? 1 : 0)
                    + ($ye->moduleWork !== null ? 1 : 0)
                    + ($ye->modulePhysicalActivity !== null ? 1 : 0);
            }
            $yrComp = round(($yearFilled / $yearSlots) * 100.0, 2);
            $yrStr = (string) $year;
            $yrAssertions = $assertions->filter(static function (DataAssertion $a) use ($yrStr): bool {
                $d = $a->valid_from?->format('Y') ?? $a->observed_at?->format('Y') ?? $a->created_at->format('Y');

                return $d === $yrStr;
            });
            $yrVerified = $yrAssertions->filter(static fn(DataAssertion $a): bool => $a->verification_status === VerificationStatus::Verified || $a->inference_level === InferenceLevel::Observed)->count();
            $yrVal = $yrAssertions->isNotEmpty() ? round(($yrVerified / $yrAssertions->count()) * 100.0, 2) : 50.0;

            $periodSnapshots[] = KnowledgeQualitySnapshot::query()->updateOrCreate(
                [
                    'journal_id' => $journal->id,
                    'scope_type' => 'period',
                    'scope_key' => $yrStr,
                ],
                [
                    'user_id' => $owner->id,
                    'completeness_score' => $yrComp,
                    'validation_score' => $yrVal,
                    'consistency_score' => $consistencyScore,
                    'overall_quality_score' => round(($yrComp * 0.30) + ($yrVal * 0.40) + ($consistencyScore * 0.30), 2),
                    'open_issues_count' => 0,
                    'explanation' => [
                        'entries_count' => $yearEntries->count(),
                        'active_assertions' => $yrAssertions->count(),
                    ],
                    'computed_at' => now(),
                ],
            );
        }

        return [
            'overall' => $overall,
            'domains' => $domainSnapshots,
            'periods' => $periodSnapshots,
        ];
    }

    /**
     * Resolve, confirm, reject, or defer a validation issue without destroying original evidence.
     */
    public function resolveIssue(
        KnowledgeValidationIssue $issue,
        User $user,
        string $action,
        ?string $note = null,
        ?int $winningAssertionId = null,
    ): KnowledgeValidationIssue {
        if (!in_array($action, KnowledgeValidationIssue::RESOLUTION_ACTIONS, true)) {
            throw new InvalidArgumentException("Unsupported resolution action: {$action}");
        }

        return DB::transaction(function () use ($issue, $user, $action, $note, $winningAssertionId): KnowledgeValidationIssue {
            $snapshot = is_array($issue->evidence_snapshot) ? $issue->evidence_snapshot : [];
            /** @var array<int, array<string, mixed>> $history */
            $history = is_array($snapshot['resolution_history'] ?? null) ? $snapshot['resolution_history'] : [];
            $history[] = [
                'action' => $action,
                'note' => $note,
                'winning_assertion_id' => $winningAssertionId,
                'user_id' => $user->id,
                'at' => now()->toIso8601String(),
            ];
            $snapshot['resolution_history'] = $history;

            if ($action === 'resolve' && $issue->issue_type === 'conflicting_assertions' && $winningAssertionId !== null) {
                $loserId = $winningAssertionId === $issue->subject_id ? $issue->related_subject_id : $issue->subject_id;
                $winner = DataAssertion::query()->where('journal_id', $issue->journal_id)->find($winningAssertionId);
                $loser = $loserId !== null
                    ? DataAssertion::query()->where('journal_id', $issue->journal_id)->find($loserId)
                    : null;

                if ($winner !== null && $loser !== null) {
                    $this->createAssertionRevision($winner, 'conflict_resolved_winner', $note ?? 'Selected during conflict resolution', $user);
                    $this->createAssertionRevision($loser, 'conflict_superseded', $note ?? 'Superseded during conflict resolution (original preserved)', $user);

                    $winner->update([
                        'verification_status' => VerificationStatus::Verified,
                        'version' => $winner->version + 1,
                    ]);
                    $loser->update([
                        'superseded_by_assertion_id' => $winner->id,
                        'version' => $loser->version + 1,
                    ]);
                }
            } elseif (in_array($action, ['confirm', 'reject'], true) && $issue->subject_type === 'data_assertion' && $issue->subject_id !== null) {
                $assertion = DataAssertion::query()->where('journal_id', $issue->journal_id)->find($issue->subject_id);
                if ($assertion !== null) {
                    $this->createAssertionRevision(
                        $assertion,
                        $action === 'confirm' ? 'validation_confirmed' : 'validation_rejected',
                        $note ?? "Issue {$action}ed via Knowledge Validation",
                        $user,
                    );
                    $assertion->update([
                        'verification_status' => $action === 'confirm' ? VerificationStatus::Verified : VerificationStatus::Rejected,
                        'version' => $assertion->version + 1,
                    ]);
                }
            } elseif (in_array($action, ['confirm', 'reject'], true) && $issue->subject_type === 'owner_intelligence_item' && $issue->subject_id !== null) {
                $item = OwnerIntelligenceItem::query()->where('journal_id', $issue->journal_id)->find($issue->subject_id);
                if ($item !== null) {
                    $item->update([
                        'verification_status' => $action === 'confirm' ? 'confirmed' : 'rejected',
                    ]);
                }
            }

            $statusMap = [
                'confirm' => 'confirmed',
                'resolve' => 'resolved',
                'reject' => 'rejected',
                'defer' => 'deferred',
            ];

            $issue->update([
                'status' => $statusMap[$action],
                'resolution_note' => $note ?? $issue->resolution_note,
                'evidence_snapshot' => $snapshot,
                'resolved_by_user_id' => $user->id,
                'resolved_at' => in_array($action, ['resolve', 'reject', 'confirm'], true) ? now() : null,
                'deferred_until' => $action === 'defer' ? now()->addDays(14) : null,
            ]);

            return $issue->refresh();
        });
    }

    /**
     * Explainable entry-level data quality summary.
     *
     * @return array{completeness_pct: float, missing_modules: array<int, string>, open_issues_count: int}
     */
    public function scoreEntry(JournalEntry $entry): array
    {
        $entry->loadMissing(['moduleMood', 'moduleSleep', 'moduleWork', 'modulePhysicalActivity']);
        $missing = [];
        $filled = 0;

        foreach (['mood' => $entry->moduleMood, 'sleep' => $entry->moduleSleep, 'work' => $entry->moduleWork, 'physical_activity' => $entry->modulePhysicalActivity] as $key => $rel) {
            if ($rel !== null) {
                $filled++;
            } else {
                $missing[] = $key;
            }
        }

        $issues = KnowledgeValidationIssue::query()
            ->where('journal_id', $entry->journal_id)
            ->where('subject_type', 'journal_entry')
            ->where('subject_id', $entry->id)
            ->whereIn('status', ['open', 'confirmed'])
            ->count();

        return [
            'completeness_pct' => round(($filled / 4.0) * 100.0, 2),
            'missing_modules' => $missing,
            'open_issues_count' => $issues,
        ];
    }

    /**
     * Explainable person-level data quality summary.
     *
     * @return array{has_dossier: bool, alias_count: int, completeness_pct: float}
     */
    public function scorePerson(JournalEntity $entity): array
    {
        $entity->loadMissing('aliases');
        $dossier = is_array($entity->metadata['dossier'] ?? null) ? $entity->metadata['dossier'] : [];
        $bio = is_array($dossier['biographical'] ?? null) ? $dossier['biographical'] : [];
        $psych = is_array($dossier['psychological'] ?? null) ? $dossier['psychological'] : [];

        $slots = 4;
        $filled = ($bio !== [] ? 1 : 0)
            + (!empty($bio['relationship_role']) ? 1 : 0)
            + (!empty($psych['writing_and_communication_style']) || !empty($psych['behavioral_patterns']) ? 1 : 0)
            + ($entity->aliases->isNotEmpty() ? 1 : 0);

        return [
            'has_dossier' => $dossier !== [],
            'alias_count' => $entity->aliases->count(),
            'completeness_pct' => round(($filled / $slots) * 100.0, 2),
        ];
    }

    /**
     * @return array{
     *   overall: KnowledgeQualitySnapshot|null,
     *   domains: Collection<int, KnowledgeQualitySnapshot>,
     *   periods: Collection<int, KnowledgeQualitySnapshot>,
     *   issues: Collection<int, KnowledgeValidationIssue>,
     *   counts: array<string, int>
     * }
     */
    public function dashboardData(
        Journal $journal,
        ?string $status = null,
        ?string $type = null,
        ?string $severity = null,
    ): array {
        $snapshots = KnowledgeQualitySnapshot::query()
            ->where('journal_id', $journal->id)
            ->get();

        $issuesQuery = KnowledgeValidationIssue::query()
            ->where('journal_id', $journal->id)
            ->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END")
            ->orderByDesc('detected_at');

        if ($status !== null && $status !== '' && $status !== 'all') {
            $issuesQuery->where('status', $status);
        }
        if ($type !== null && $type !== '' && $type !== 'all') {
            $issuesQuery->where('issue_type', $type);
        }
        if ($severity !== null && $severity !== '' && $severity !== 'all') {
            $issuesQuery->where('severity', $severity);
        }

        $allCounts = KnowledgeValidationIssue::query()
            ->where('journal_id', $journal->id)
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        return [
            'overall' => $snapshots->firstWhere('scope_type', 'knowledge_base'),
            'domains' => $snapshots->where('scope_type', 'domain')->values(),
            'periods' => $snapshots->where('scope_type', 'period')->sortByDesc('scope_key')->values(),
            'issues' => $issuesQuery->limit(150)->get(),
            'counts' => [
                'open' => (int) ($allCounts['open'] ?? 0),
                'confirmed' => (int) ($allCounts['confirmed'] ?? 0),
                'resolved' => (int) ($allCounts['resolved'] ?? 0),
                'rejected' => (int) ($allCounts['rejected'] ?? 0),
                'deferred' => (int) ($allCounts['deferred'] ?? 0),
            ],
        ];
    }

    /**
     * @param  callable(array<string, mixed>): void  $recordIssue
     */
    private function scanAssertions(Journal $journal, callable $recordIssue): void
    {
        $assertions = DataAssertion::query()
            ->where('journal_id', $journal->id)
            ->whereNull('invalidated_at')
            ->whereNull('superseded_by_assertion_id')
            ->where('verification_status', '!=', VerificationStatus::Rejected->value)
            ->with('evidences')
            ->orderBy('id')
            ->get();

        $staleCutoff = now()->subDays(self::STALE_ASSERTION_DAYS);

        foreach ($assertions as $a) {
            if ($a->valid_from !== null && $a->valid_to !== null && $a->valid_to->lt($a->valid_from)) {
                $recordIssue([
                    'issue_key' => 'temporal_assertion_' . $a->id,
                    'issue_type' => 'temporal_inconsistency',
                    'severity' => 'high',
                    'subject_type' => 'data_assertion',
                    'subject_id' => $a->id,
                    'domain' => $a->domain,
                    'title' => (string) __('Invalid validity window on assertion #:id', ['id' => $a->id]),
                    'description' => (string) __('Assertion ":attr" ends (:to) before it starts (:from).', [
                        'attr' => $a->attribute_key,
                        'from' => $a->valid_from->toDateString(),
                        'to' => $a->valid_to->toDateString(),
                    ]),
                    'proposed_resolution' => (string) __('Verify original source timestamps and correct valid_from / valid_to.'),
                    'evidence_snapshot' => [
                        'assertion' => $a->snapshotState(),
                    ],
                ]);
            }

            if ($a->confidence !== null && ($a->confidence < 0.0 || $a->confidence > 1.0)) {
                $recordIssue([
                    'issue_key' => 'impossible_conf_' . $a->id,
                    'issue_type' => 'impossible_value',
                    'severity' => 'medium',
                    'subject_type' => 'data_assertion',
                    'subject_id' => $a->id,
                    'domain' => $a->domain,
                    'title' => (string) __('Out-of-range confidence on assertion #:id', ['id' => $a->id]),
                    'description' => (string) __('Confidence value :val must be between 0.0 and 1.0.', ['val' => $a->confidence]),
                    'proposed_resolution' => (string) __('Normalize confidence to [0.0, 1.0] or reject the assertion.'),
                    'evidence_snapshot' => ['assertion' => $a->snapshotState()],
                ]);
            }

            if (
                $a->inference_level === InferenceLevel::Inferred
                && $a->verification_status === VerificationStatus::Unverified
                && $a->confidence !== null
                && $a->confidence < self::LOW_CONFIDENCE_THRESHOLD
            ) {
                $recordIssue([
                    'issue_key' => 'low_conf_assertion_' . $a->id,
                    'issue_type' => 'low_confidence_inference',
                    'severity' => 'low',
                    'subject_type' => 'data_assertion',
                    'subject_id' => $a->id,
                    'domain' => $a->domain,
                    'title' => (string) __('Low-confidence inference: :attr', ['attr' => $a->attribute_key]),
                    'description' => (string) __('Inferred assertion has confidence :conf (< 0.60) and remains unverified.', [
                        'conf' => number_format($a->confidence, 2),
                    ]),
                    'proposed_resolution' => (string) __('Confirm against primary evidence, reject, or defer until more evidence arrives.'),
                    'evidence_snapshot' => ['assertion' => $a->snapshotState()],
                ]);
            }

            $refDate = $a->observed_at ?? $a->created_at;
            if ($a->verification_status === VerificationStatus::Unverified && $refDate->lt($staleCutoff)) {
                $recordIssue([
                    'issue_key' => 'stale_assertion_' . $a->id,
                    'issue_type' => 'stale_assertion',
                    'severity' => 'low',
                    'subject_type' => 'data_assertion',
                    'subject_id' => $a->id,
                    'domain' => $a->domain,
                    'title' => (string) __('Stale unverified assertion: :attr', ['attr' => $a->attribute_key]),
                    'description' => (string) __('Assertion recorded on :date has remained unverified for over :days days.', [
                        'date' => $refDate->toDateString(),
                        'days' => self::STALE_ASSERTION_DAYS,
                    ]),
                    'proposed_resolution' => (string) __('Confirm if still accurate, reject, or supersede with a current assertion.'),
                    'evidence_snapshot' => ['assertion' => $a->snapshotState()],
                ]);
            }
        }

        $grouped = $assertions->groupBy(static function (DataAssertion $a): string {
            if ($a->conflict_group_key !== null && $a->conflict_group_key !== '') {
                return 'cg:' . $a->conflict_group_key;
            }

            return implode('|', [
                $a->domain,
                $a->attribute_key,
                (string) ($a->subject_entity_id ?? 'self'),
                (string) ($a->journal_entry_id ?? 'global'),
            ]);
        });

        foreach ($grouped as $groupKey => $items) {
            if ($items->count() < 2) {
                continue;
            }

            $values = $items->values();
            $count = $values->count();
            for ($i = 0; $i < $count; $i++) {
                for ($j = $i + 1; $j < $count; $j++) {
                    /** @var DataAssertion $a */
                    $a = $values[$i];
                    /** @var DataAssertion $b */
                    $b = $values[$j];

                    $valA = $this->normalizedAssertionValue($a);
                    $valB = $this->normalizedAssertionValue($b);
                    if ($valA === $valB || !$this->assertionsOverlap($a, $b)) {
                        continue;
                    }

                    $pairIds = [$a->id, $b->id];
                    sort($pairIds);
                    $conflictKey = $a->conflict_group_key ?? ('auto_' . md5($groupKey));

                    if ($a->conflict_group_key === null) {
                        $a->update(['conflict_group_key' => $conflictKey]);
                    }
                    if ($b->conflict_group_key === null) {
                        $b->update(['conflict_group_key' => $conflictKey]);
                    }

                    $preferred = $this->rankAssertionReliability($a) >= $this->rankAssertionReliability($b) ? $a : $b;

                    $recordIssue([
                        'issue_key' => 'conflict_' . $pairIds[0] . '_' . $pairIds[1],
                        'issue_type' => 'conflicting_assertions',
                        'severity' => 'high',
                        'subject_type' => 'data_assertion',
                        'subject_id' => $pairIds[0],
                        'related_subject_id' => $pairIds[1],
                        'domain' => $a->domain,
                        'title' => (string) __('Conflicting assertions for :domain.:attr', [
                            'domain' => $a->domain,
                            'attr' => $a->attribute_key,
                        ]),
                        'description' => (string) __('Source #:idA reports ":valA" while #:idB reports ":valB". Both original assertions are preserved.', [
                            'idA' => $a->id,
                            'valA' => $valA,
                            'idB' => $b->id,
                            'valB' => $valB,
                        ]),
                        'proposed_resolution' => (string) __('Prefer assertion #:id (:level, conf :conf) pending user confirmation.', [
                            'id' => $preferred->id,
                            'level' => $preferred->inference_level->value,
                            'conf' => number_format((float) ($preferred->confidence ?? 0.5), 2),
                        ]),
                        'evidence_snapshot' => [
                            'assertion_a' => $a->snapshotState(),
                            'assertion_b' => $b->snapshotState(),
                            'recommended_winner_id' => $preferred->id,
                        ],
                    ]);
                }
            }
        }
    }

    /**
     * @param  callable(array<string, mixed>): void  $recordIssue
     */
    private function scanDuplicateEvents(Journal $journal, callable $recordIssue): void
    {
        $events = LifeEvent::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_event_id')
            ->whereNotNull('event_date')
            ->orderBy('event_date')
            ->orderBy('id')
            ->get();

        $grouped = $events->groupBy(static fn(LifeEvent $e): string => $e->event_date->toDateString() . '|' . $e->event_type);

        foreach ($grouped as $group) {
            if ($group->count() < 2) {
                continue;
            }
            $list = $group->values();
            $cnt = $list->count();
            for ($i = 0; $i < $cnt; $i++) {
                for ($j = $i + 1; $j < $cnt; $j++) {
                    /** @var LifeEvent $a */
                    $a = $list[$i];
                    /** @var LifeEvent $b */
                    $b = $list[$j];
                    $pct = 0.0;
                    similar_text(mb_strtolower($a->name), mb_strtolower($b->name), $pct);
                    if ($pct < self::DUPLICATE_EVENT_SIMILARITY_PCT) {
                        continue;
                    }

                    $pair = [$a->id, $b->id];
                    sort($pair);

                    $recordIssue([
                        'issue_key' => 'dup_event_' . $pair[0] . '_' . $pair[1],
                        'issue_type' => 'duplicate_event',
                        'severity' => 'medium',
                        'subject_type' => 'life_event',
                        'subject_id' => $pair[0],
                        'related_subject_id' => $pair[1],
                        'domain' => 'events',
                        'title' => (string) __('Suspected duplicate events on :date', [
                            'date' => $a->event_date->toDateString(),
                        ]),
                        'description' => (string) __('":nameA" (#:idA) and ":nameB" (#:idB) are :pct% similar. No automatic merge performed.', [
                            'nameA' => $a->name,
                            'idA' => $a->id,
                            'nameB' => $b->name,
                            'idB' => $b->id,
                            'pct' => number_format($pct, 1),
                        ]),
                        'proposed_resolution' => (string) __('Review both events and merge manually or mark as distinct.'),
                        'evidence_snapshot' => [
                            'event_a' => ['id' => $a->id, 'name' => $a->name, 'date' => $a->event_date->toDateString(), 'type' => $a->event_type],
                            'event_b' => ['id' => $b->id, 'name' => $b->name, 'date' => $b->event_date->toDateString(), 'type' => $b->event_type],
                            'similarity_pct' => round($pct, 1),
                        ],
                    ]);
                }
            }
        }
    }

    /**
     * @param  callable(array<string, mixed>): void  $recordIssue
     */
    private function scanJournalEntries(Journal $journal, callable $recordIssue): void
    {
        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['moduleSleep', 'modulePhysicalActivity', 'moduleMood'])
            ->get();

        $todayStr = now()->toDateString();
        $recentCutoff = now()->subDays(self::RECENT_WINDOW_DAYS)->toDateString();
        $recentMoodCount = 0;
        $recentSleepCount = 0;

        foreach ($entries as $entry) {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);

            if ($dateStr > $todayStr) {
                $recordIssue([
                    'issue_key' => 'future_entry_' . $entry->id,
                    'issue_type' => 'temporal_inconsistency',
                    'severity' => 'high',
                    'subject_type' => 'journal_entry',
                    'subject_id' => $entry->id,
                    'domain' => 'journal',
                    'title' => (string) __('Future-dated journal entry (:date)', ['date' => $dateStr]),
                    'description' => (string) __('Entry #:id is dated after today (:today).', ['id' => $entry->id, 'today' => $todayStr]),
                    'proposed_resolution' => (string) __('Verify the entry date or move planned events into Life Events with status planned.'),
                    'evidence_snapshot' => ['entry_id' => $entry->id, 'date' => $dateStr],
                ]);
            }

            if ($entry->moduleSleep !== null) {
                $mins = (int) ($entry->moduleSleep->sleep_duration_in_minutes ?? 0);
                if ($mins > 0 && ($mins < 60 || $mins > 960)) {
                    $recordIssue([
                        'issue_key' => 'impossible_sleep_' . $entry->id,
                        'issue_type' => 'impossible_value',
                        'severity' => 'high',
                        'subject_type' => 'journal_entry',
                        'subject_id' => $entry->id,
                        'domain' => 'sleep',
                        'title' => (string) __('Suspicious sleep duration on :date', ['date' => $dateStr]),
                        'description' => (string) __('Recorded sleep duration is :mins minutes (:hrs h), outside the typical 1h–16h range.', [
                            'mins' => $mins,
                            'hrs' => number_format($mins / 60.0, 1),
                        ]),
                        'proposed_resolution' => (string) __('Check bedtime/wake-up times for AM/PM or date-boundary errors.'),
                        'evidence_snapshot' => ['entry_id' => $entry->id, 'date' => $dateStr, 'sleep_duration_in_minutes' => $mins],
                    ]);
                }
            }

            if ($entry->modulePhysicalActivity !== null) {
                $paMins = (int) ($entry->modulePhysicalActivity->duration_minutes ?? 0);
                if ($paMins > 720) {
                    $recordIssue([
                        'issue_key' => 'impossible_activity_' . $entry->id,
                        'issue_type' => 'impossible_value',
                        'severity' => 'medium',
                        'subject_type' => 'journal_entry',
                        'subject_id' => $entry->id,
                        'domain' => 'physical_activity',
                        'title' => (string) __('Suspicious workout duration on :date', ['date' => $dateStr]),
                        'description' => (string) __('Recorded workout duration is :mins minutes (> 12h).', ['mins' => $paMins]),
                        'proposed_resolution' => (string) __('Verify whether total daily active time was entered instead of workout duration.'),
                        'evidence_snapshot' => ['entry_id' => $entry->id, 'date' => $dateStr, 'duration_minutes' => $paMins],
                    ]);
                }
            }

            if ($dateStr >= $recentCutoff && $dateStr <= $todayStr) {
                if ($entry->moduleMood !== null) {
                    $recentMoodCount++;
                }
                if ($entry->moduleSleep !== null) {
                    $recentSleepCount++;
                }
            }
        }

        if ($entries->isNotEmpty() && $recentMoodCount < self::MIN_CRITICAL_RECENT_DAYS) {
            $recordIssue([
                'issue_key' => 'missing_recent_mood_' . now()->format('Y-m'),
                'issue_type' => 'missing_critical_data',
                'severity' => 'low',
                'subject_type' => 'domain',
                'subject_id' => null,
                'domain' => 'mood',
                'title' => (string) __('Low recent mood coverage (:cnt days in last 90d)', ['cnt' => $recentMoodCount]),
                'description' => (string) __('Missing mood records limit predictive and emotional trend reliability. Missing observations are never treated as negative mood.'),
                'proposed_resolution' => (string) __('Log mood more consistently before relying on mood forecasts.'),
                'evidence_snapshot' => ['domain' => 'mood', 'recent_count' => $recentMoodCount, 'threshold' => self::MIN_CRITICAL_RECENT_DAYS],
            ]);
        }

        if ($entries->isNotEmpty() && $recentSleepCount < self::MIN_CRITICAL_RECENT_DAYS) {
            $recordIssue([
                'issue_key' => 'missing_recent_sleep_' . now()->format('Y-m'),
                'issue_type' => 'missing_critical_data',
                'severity' => 'low',
                'subject_type' => 'domain',
                'subject_id' => null,
                'domain' => 'sleep',
                'title' => (string) __('Low recent sleep coverage (:cnt days in last 90d)', ['cnt' => $recentSleepCount]),
                'description' => (string) __('Missing sleep records limit recovery and lagged energy analysis. Missing observations are never treated as poor sleep.'),
                'proposed_resolution' => (string) __('Log bedtime and wake-up time or enable mobile sleep collection.'),
                'evidence_snapshot' => ['domain' => 'sleep', 'recent_count' => $recentSleepCount, 'threshold' => self::MIN_CRITICAL_RECENT_DAYS],
            ]);
        }
    }

    /**
     * @param  callable(array<string, mixed>): void  $recordIssue
     */
    private function scanOwnerIntelligenceItems(Journal $journal, callable $recordIssue): void
    {
        $lowConfItems = OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('is_current', true)
            ->where('is_hidden', false)
            ->where('classification', 'inferred')
            ->where('verification_status', 'unverified')
            ->whereNotNull('confidence')
            ->where('confidence', '<', self::LOW_CONFIDENCE_THRESHOLD)
            ->get();

        foreach ($lowConfItems as $item) {
            $recordIssue([
                'issue_key' => 'low_conf_oi_' . $item->id,
                'issue_type' => 'low_confidence_inference',
                'severity' => 'low',
                'subject_type' => 'owner_intelligence_item',
                'subject_id' => $item->id,
                'domain' => $item->domain_key,
                'title' => (string) __('Low-confidence inference: :title', ['title' => $item->title]),
                'description' => (string) __('Owner Intelligence hypothesis has confidence :conf (< 0.60) and awaits user review.', [
                    'conf' => number_format((float) $item->confidence, 2),
                ]),
                'proposed_resolution' => (string) __('Confirm, reject, or defer after gathering additional observations.'),
                'evidence_snapshot' => [
                    'item_id' => $item->id,
                    'domain_key' => $item->domain_key,
                    'summary' => $item->summary,
                    'confidence' => $item->confidence,
                ],
            ]);
        }
    }

    private function normalizedAssertionValue(DataAssertion $a): string
    {
        if ($a->value_text !== null && mb_trim($a->value_text) !== '') {
            return mb_strtolower(mb_trim($a->value_text));
        }

        return (string) json_encode($a->value_json);
    }

    private function assertionsOverlap(DataAssertion $a, DataAssertion $b): bool
    {
        if ($a->journal_entry_id !== null && $b->journal_entry_id !== null && $a->journal_entry_id === $b->journal_entry_id) {
            return true;
        }

        $aFrom = $a->valid_from?->getTimestamp();
        $aTo = $a->valid_to?->getTimestamp();
        $bFrom = $b->valid_from?->getTimestamp();
        $bTo = $b->valid_to?->getTimestamp();

        if ($aFrom === null && $bFrom === null) {
            return true;
        }

        $startA = $aFrom ?? PHP_INT_MIN;
        $endA = $aTo ?? PHP_INT_MAX;
        $startB = $bFrom ?? PHP_INT_MIN;
        $endB = $bTo ?? PHP_INT_MAX;

        return $startA <= $endB && $startB <= $endA;
    }

    private function rankAssertionReliability(DataAssertion $a): float
    {
        $statusBonus = match ($a->verification_status) {
            VerificationStatus::Verified => 1.0,
            VerificationStatus::Unverified => 0.3,
            VerificationStatus::Rejected => -1.0,
        };
        $levelBonus = match ($a->inference_level) {
            InferenceLevel::Observed => 0.5,
            InferenceLevel::Extracted => 0.35,
            InferenceLevel::Calculated => 0.25,
            InferenceLevel::Inferred => 0.1,
        };

        return $statusBonus + $levelBonus + ((float) ($a->confidence ?? 0.5) * 0.5);
    }

    private function createAssertionRevision(DataAssertion $assertion, string $changeType, string $reason, User $user): void
    {
        AssertionRevision::query()->create([
            'assertion_id' => $assertion->id,
            'version' => $assertion->version,
            'previous_state' => $assertion->snapshotState(),
            'change_type' => $changeType,
            'change_reason' => mb_substr($reason, 0, 255),
            'changed_by_user_id' => $user->id,
            'changed_at' => now(),
        ]);
    }
}
