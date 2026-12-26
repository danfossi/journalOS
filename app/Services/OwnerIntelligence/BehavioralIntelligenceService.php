<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

use App\Models\IntelligenceBehavioralExperiment;
use App\Models\IntelligenceBehavioralLoop;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Advanced Behavioral Intelligence Engine.
 * Models explicit TRIGGER → CONTEXT → BEHAVIOR → IMMEDIATE → LONG-TERM loops,
 * classifies habit lifecycle states from rolling windows (strictly PHP-decrypted),
 * and generates user-controlled intervention experiments (never auto-adopted).
 */
final class BehavioralIntelligenceService
{
    /**
     * @return array{
     *   loops: Collection<int, IntelligenceBehavioralLoop>,
     *   habits: array<int, array<string, mixed>>,
     *   experiments: Collection<int, IntelligenceBehavioralExperiment>
     * }
     */
    public function analyze(Journal $journal, User $owner): array
    {
        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['moduleMood', 'moduleEnergy', 'moduleSleep', 'moduleWork', 'modulePhysicalActivity', 'moduleHobbies', 'moduleReading', 'moduleSubstancesHabits'])
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day')
            ->get();

        $procDays = [];
        $alcDays = [];
        $workoutDays = [];
        $sleepOkDays = [];
        $readingDays = [];
        $hobbyDays = [];

        $datesAll = [];
        foreach ($entries as $e) {
            $d = sprintf('%04d-%02d-%02d', $e->year, $e->month, $e->day);
            $datesAll[] = $d;

            if ($e->moduleWork?->work_load === 'heavy' && $e->moduleWork->work_procrastinated === 'yes') {
                $procDays[] = $d;
            }
            if (in_array($e->moduleSubstancesHabits?->alcohol, ['moderate', 'heavy'], true)) {
                $alcDays[] = $d;
            }
            if ($e->modulePhysicalActivity?->has_done_physical_activity === 'yes') {
                $workoutDays[] = $d;
            }
            if ($e->moduleSleep !== null && ($e->moduleSleep->sleep_duration_in_minutes ?? 0) >= 420) {
                $sleepOkDays[] = $d;
            }
            if ($e->moduleReading?->did_read_today === 'yes') {
                $readingDays[] = $d;
            }
            if ($e->moduleHobbies?->did_hobbies === 'yes') {
                $hobbyDays[] = $d;
            }
        }

        $total = $entries->count();

        if (count($procDays) >= 3) {
            $loop = IntelligenceBehavioralLoop::query()->updateOrCreate(
                ['journal_id' => $journal->id, 'loop_key' => 'workload_procrastination_loop'],
                [
                    'user_id' => $owner->id,
                    'title' => (string) __('Heavy workload → Procrastination / avoidance loop'),
                    'trigger_description' => (string) __('Heavy workload or ambiguous pressure'),
                    'context_description' => (string) __('Workdays with high task demand'),
                    'behavior_description' => (string) __('Work procrastination / task switching'),
                    'immediate_consequence' => (string) __('Short-term cognitive relief from task avoidance'),
                    'long_term_consequence' => (string) __('Compounded stress and potential energy drain on following days'),
                    'frequency_count' => count($procDays),
                    'habit_status' => 'watch',
                    'confidence' => round(min(0.85, 0.40 + count($procDays) * 0.04), 3),
                    'supporting_evidence' => array_map(static fn(string $d): array => ['date' => $d], array_slice($procDays, -10)),
                    'limitations' => (string) __('Correlation does not prove causation; fatigue or unclear task scope may drive both.'),
                    'first_seen_at' => $procDays[0],
                    'last_seen_at' => $procDays[count($procDays) - 1],
                ],
            );

            $this->suggestExperimentOnce(
                $journal,
                $owner,
                $loop,
                'Break heavy work into 25-minute single-task blocks',
                sprintf('Procrastination co-occurred with heavy workload on %d logged days.', count($procDays)),
                'Run one 25-minute uninterrupted focus block at the start of heavy workdays before checking chat/email.',
                'Lower perceived procrastination rate on heavy workdays.',
                'Track work_procrastinated = no on at least 60% of heavy workdays over 14 days.',
            );
        }

        if (count($alcDays) >= 3) {
            IntelligenceBehavioralLoop::query()->updateOrCreate(
                ['journal_id' => $journal->id, 'loop_key' => 'alcohol_recovery_loop'],
                [
                    'user_id' => $owner->id,
                    'title' => (string) __('Moderate/heavy alcohol → Recovery trade-off'),
                    'trigger_description' => (string) __('Social evenings or end-of-day unwinding'),
                    'context_description' => (string) __('Days with moderate or heavy alcohol intake'),
                    'behavior_description' => (string) __('Elevated alcohol consumption'),
                    'immediate_consequence' => (string) __('Temporary relaxation or social ease'),
                    'long_term_consequence' => (string) __('Potential sleep fragmentation and reduced next-day energy'),
                    'frequency_count' => count($alcDays),
                    'habit_status' => 'watch',
                    'confidence' => round(min(0.82, 0.40 + count($alcDays) * 0.04), 3),
                    'supporting_evidence' => array_map(static fn(string $d): array => ['date' => $d], array_slice($alcDays, -10)),
                    'limitations' => (string) __('Late bedtimes often co-occur with drinking events and confound energy effects.'),
                    'first_seen_at' => $alcDays[0],
                    'last_seen_at' => $alcDays[count($alcDays) - 1],
                ],
            );
        }

        if (count($workoutDays) >= 5) {
            $status = $this->classifyHabitLifecycle($datesAll, $workoutDays);
            $loop = IntelligenceBehavioralLoop::query()->updateOrCreate(
                ['journal_id' => $journal->id, 'loop_key' => 'workout_consistency_loop'],
                [
                    'user_id' => $owner->id,
                    'title' => (string) __('Physical activity → Energy & resilience habit'),
                    'trigger_description' => (string) __('Scheduled workout cue or routine slot'),
                    'context_description' => (string) __('Days with logged physical activity'),
                    'behavior_description' => (string) __('Completing a workout session'),
                    'immediate_consequence' => (string) __('Sense of accomplishment and activation'),
                    'long_term_consequence' => (string) __('Stronger baseline mood and physical recovery over time'),
                    'frequency_count' => count($workoutDays),
                    'habit_status' => $status,
                    'confidence' => round(min(0.90, 0.45 + count($workoutDays) * 0.03), 3),
                    'supporting_evidence' => array_map(static fn(string $d): array => ['date' => $d], array_slice($workoutDays, -10)),
                    'limitations' => (string) __('Observational association; higher energy days also increase workout likelihood.'),
                    'first_seen_at' => $workoutDays[0],
                    'last_seen_at' => $workoutDays[count($workoutDays) - 1],
                ],
            );

            if ($status === 'interrupted') {
                $this->suggestExperimentOnce(
                    $journal,
                    $owner,
                    $loop,
                    '15-minute minimum viable workout',
                    'Historical workout habit shows recent interruption.',
                    'Commit to a 15-minute walk, stretch, or bodyweight session on busy days to rebuild continuity.',
                    'Restore at least 3 active days per week without burnout.',
                    'Track has_done_physical_activity = yes on >= 6 days in next 14 days.',
                );
            }
        }

        $habits = [
            $this->summarizeHabit('workout', (string) __('Physical Activity'), $datesAll, $workoutDays, $total),
            $this->summarizeHabit('consistent_sleep', (string) __('Sleep >= 7h'), $datesAll, $sleepOkDays, $total),
            $this->summarizeHabit('reading', (string) __('Reading'), $datesAll, $readingDays, $total),
            $this->summarizeHabit('hobbies', (string) __('Hobbies & Leisure'), $datesAll, $hobbyDays, $total),
        ];

        return [
            'loops' => IntelligenceBehavioralLoop::query()->where('journal_id', $journal->id)->orderByDesc('frequency_count')->get(),
            'habits' => $habits,
            'experiments' => IntelligenceBehavioralExperiment::query()->where('journal_id', $journal->id)->orderByDesc('id')->get(),
        ];
    }

    public function updateExperiment(
        IntelligenceBehavioralExperiment $experiment,
        string $status,
        ?string $actualOutcome = null,
        ?int $rating = null,
    ): IntelligenceBehavioralExperiment {
        if (!in_array($status, IntelligenceBehavioralExperiment::STATUSES, true)) {
            throw new InvalidArgumentException("Unsupported experiment status: {$status}");
        }

        $updates = ['status' => $status];
        if ($status === 'adopted' && $experiment->started_at === null) {
            $updates['started_at'] = now()->toDateString();
            $updates['ends_at'] = now()->addDays($experiment->evaluation_days)->toDateString();
        }
        if (in_array($status, ['completed', 'abandoned'], true)) {
            $updates['evaluated_at'] = now();
        }
        if ($actualOutcome !== null && mb_trim($actualOutcome) !== '') {
            $updates['actual_outcome'] = mb_trim($actualOutcome);
        }
        if ($rating !== null) {
            $updates['outcome_rating'] = max(1, min(10, $rating));
        }

        $experiment->update($updates);

        return $experiment->refresh();
    }

    /**
     * @param  array<int, string>  $allDates
     * @param  array<int, string>  $hitDates
     */
    private function classifyHabitLifecycle(array $allDates, array $hitDates): string
    {
        $total = count($allDates);
        if ($total < 10) {
            return count($hitDates) >= 3 ? 'emerging' : 'watch';
        }

        $split = max(1, (int) floor($total * 0.7));
        $earlierTotal = $split;
        $recentTotal = $total - $split;
        $earlierCutoff = $allDates[$split - 1];

        $earlierHits = 0;
        $recentHits = 0;
        foreach ($hitDates as $d) {
            if ($d <= $earlierCutoff) {
                $earlierHits++;
            } else {
                $recentHits++;
            }
        }

        $earlyRate = $earlierHits / max(1, $earlierTotal);
        $recentRate = $recentHits / max(1, $recentTotal);

        if ($recentRate >= 0.45 && $earlyRate >= 0.35) {
            return 'stable';
        }
        if ($recentRate >= 0.35 && $earlyRate < 0.20) {
            return 'emerging';
        }
        if ($earlyRate >= 0.35 && $recentRate < 0.15) {
            return 'interrupted';
        }
        if ($earlyRate >= 0.20 && $recentRate >= 0.30 && $recentRate > $earlyRate + 0.08) {
            return 'recovered';
        }
        if ($earlyRate >= 0.05 && $recentRate < 0.05) {
            return 'failed_attempt';
        }

        return 'watch';
    }

    /**
     * @param  array<int, string>  $allDates
     * @param  array<int, string>  $hitDates
     * @return array<string, mixed>
     */
    private function summarizeHabit(string $key, string $label, array $allDates, array $hitDates, int $total): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'days_logged' => count($hitDates),
            'adherence_pct' => $total > 0 ? round((count($hitDates) / $total) * 100.0, 1) : 0.0,
            'status' => $this->classifyHabitLifecycle($allDates, $hitDates),
            'last_seen_at' => $hitDates !== [] ? $hitDates[count($hitDates) - 1] : null,
        ];
    }

    private function suggestExperimentOnce(
        Journal $journal,
        User $owner,
        IntelligenceBehavioralLoop $loop,
        string $title,
        string $problem,
        string $intervention,
        string $expected,
        string $criteria,
    ): void {
        IntelligenceBehavioralExperiment::query()->firstOrCreate(
            [
                'journal_id' => $journal->id,
                'loop_id' => $loop->id,
                'title' => $title,
            ],
            [
                'user_id' => $owner->id,
                'observed_problem' => $problem,
                'supporting_evidence' => $loop->supporting_evidence,
                'proposed_intervention' => $intervention,
                'expected_outcome' => $expected,
                'measurement_criteria' => $criteria,
                'evaluation_days' => 14,
                'status' => 'suggested',
            ],
        );
    }
}
