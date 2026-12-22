<?php

declare(strict_types=1);

namespace App\Services\Tracking;

use App\Actions\Tracking\ManageGoal;
use App\Models\Goal;
use App\Models\HealthMetric;
use App\Models\Journal;
use App\Models\JournalEntry;
use Illuminate\Support\Facades\Date;

final class GoalSyncService
{
    /** @var array<string, string> */
    public const array LINKED_MODULES = [
        'physical_activity' => 'Physical Activity (workouts / sessions)',
        'steps' => 'Steps & Walking Distance (km)',
        'sleep' => 'Sleep (nights >= 7h / avg hours)',
        'reading' => 'Reading (days read)',
        'hobbies' => 'Hobbies & Leisure (days)',
        'journal' => 'Journal Consistency (days logged)',
        'mood' => 'Positive Mood (good / great days)',
        'work' => 'Work Days Logged',
    ];

    /**
     * Recompute current_value deterministically for every active goal linked to a JournalOS module.
     */
    public function syncLinkedGoals(Journal $journal): int
    {
        $goals = Goal::query()
            ->where('journal_id', $journal->id)
            ->whereIn('status', ['active', 'paused'])
            ->whereNotNull('linked_module')
            ->where('linked_module', '!=', '')
            ->get();

        $todayStr = now()->toDateString();
        $yearStart = now()->startOfYear()->toDateString();
        $updated = 0;

        foreach ($goals as $goal) {
            $module = mb_strtolower(mb_trim((string) $goal->linked_module));
            $from = $goal->start_date !== null ? $goal->start_date->toDateString() : $yearStart;
            $to = $goal->target_date !== null ? min($goal->target_date->toDateString(), $todayStr) : $todayStr;
            if ($from > $to) {
                $from = $to;
            }

            $value = $this->computeModuleValue($journal, $module, $from, $to, mb_strtolower((string) ($goal->unit ?? '')));
            if ($value === null) {
                continue;
            }

            $goal->current_value = round($value, 2);
            if ($goal->target_value !== null && $goal->current_value >= $goal->target_value && $goal->status === 'active') {
                $goal->status = 'completed';
                $goal->completed_at = now();
            }
            $goal->save();

            foreach ($goal->milestones()->whereNull('completed_at')->get() as $milestone) {
                if ($milestone->target_value !== null && $goal->current_value >= $milestone->target_value) {
                    $milestone->completed_at = now();
                    $milestone->save();
                }
            }

            $updated++;
        }

        return $updated;
    }

    /**
     * Inspect the journal's actual historical data for the current year and create relevant
     * auto-synced starter goals for modules that have real data (without duplicating existing goals).
     */
    public function bootstrapSuggestedGoals(Journal $journal): int
    {
        $year = now()->year;
        $startDate = sprintf('%04d-01-01', $year);
        $targetDate = sprintf('%04d-12-31', $year);
        $todayStr = now()->toDateString();

        $existingModules = Goal::query()
            ->where('journal_id', $journal->id)
            ->whereNotNull('linked_module')
            ->pluck('linked_module')
            ->map(static fn(string $m): string => mb_strtolower(mb_trim($m)))
            ->all();

        $created = 0;

        $candidates = [
            [
                'module' => 'journal',
                'category' => 'personal_development',
                'title' => sprintf('Giorni tracciati nel diario (%d)', $year),
                'description' => 'Costanza nella registrazione quotidiana sul diario personale.',
                'target_value' => 300,
                'unit' => 'days',
                'milestones' => [
                    ['title' => '50 giorni', 'target_value' => 50],
                    ['title' => '150 giorni', 'target_value' => 150],
                    ['title' => '300 giorni', 'target_value' => 300],
                ],
                'has_data' => $this->countJournalDays($journal, $startDate, $todayStr) > 0,
            ],
            [
                'module' => 'physical_activity',
                'category' => 'fitness',
                'title' => sprintf('Allenamenti nell\'anno (%d)', $year),
                'description' => 'Sessioni di attività fisica registrate nel journal.',
                'target_value' => 100,
                'unit' => 'sessions',
                'milestones' => [
                    ['title' => '25 allenamenti', 'target_value' => 25],
                    ['title' => '50 allenamenti', 'target_value' => 50],
                    ['title' => '100 allenamenti', 'target_value' => 100],
                ],
                'has_data' => ($this->computeModuleValue($journal, 'physical_activity', $startDate, $todayStr, 'sessions') ?? 0.0) > 0.0,
            ],
            [
                'module' => 'sleep',
                'category' => 'health',
                'title' => sprintf('Notti con almeno 7 ore di sonno (%d)', $year),
                'description' => 'Numero di notti con durata valida >= 420 minuti (7h).',
                'target_value' => 200,
                'unit' => 'nights',
                'milestones' => [
                    ['title' => '50 notti', 'target_value' => 50],
                    ['title' => '100 notti', 'target_value' => 100],
                    ['title' => '200 notti', 'target_value' => 200],
                ],
                'has_data' => ($this->computeModuleValue($journal, 'sleep', $startDate, $todayStr, 'nights') ?? 0.0) > 0.0,
            ],
            [
                'module' => 'steps',
                'category' => 'fitness',
                'title' => sprintf('Distanza percorsa a piedi (%d)', $year),
                'description' => 'Chilometri totali percorsi a piedi rilevati dallo smartphone / Health Connect.',
                'target_value' => 500,
                'unit' => 'km',
                'milestones' => [
                    ['title' => '100 km', 'target_value' => 100],
                    ['title' => '250 km', 'target_value' => 250],
                    ['title' => '500 km', 'target_value' => 500],
                ],
                'has_data' => ($this->computeModuleValue($journal, 'steps', $startDate, $todayStr, 'km') ?? 0.0) > 0.0,
            ],
            [
                'module' => 'hobbies',
                'category' => 'hobbies',
                'title' => sprintf('Giorni dedicati agli hobby (%d)', $year),
                'description' => 'Giorni in cui hai dedicato tempo ad hobby e tempo libero.',
                'target_value' => 100,
                'unit' => 'days',
                'milestones' => [],
                'has_data' => ($this->computeModuleValue($journal, 'hobbies', $startDate, $todayStr, 'days') ?? 0.0) > 0.0,
            ],
            [
                'module' => 'reading',
                'category' => 'learning',
                'title' => sprintf('Giorni di lettura (%d)', $year),
                'description' => 'Giorni con sessioni di lettura tracciate.',
                'target_value' => 60,
                'unit' => 'days',
                'milestones' => [],
                'has_data' => ($this->computeModuleValue($journal, 'reading', $startDate, $todayStr, 'days') ?? 0.0) > 0.0,
            ],
        ];

        foreach ($candidates as $cand) {
            if (!$cand['has_data'] || in_array($cand['module'], $existingModules, true)) {
                continue;
            }

            ManageGoal::create(
                journal: $journal,
                attributes: [
                    'category' => $cand['category'],
                    'title' => $cand['title'],
                    'description' => $cand['description'],
                    'start_date' => $startDate,
                    'target_date' => $targetDate,
                    'target_value' => $cand['target_value'],
                    'current_value' => 0,
                    'unit' => $cand['unit'],
                    'linked_module' => $cand['module'],
                ],
                milestones: $cand['milestones'],
            );
            $created++;
        }

        $this->syncLinkedGoals($journal);

        return $created;
    }

    private function countJournalDays(Journal $journal, string $from, string $to): int
    {
        $fromInt = (int) Date::parse($from)->format('Ymd');
        $toInt = (int) Date::parse($to)->format('Ymd');

        return JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->where('has_content', true)
            ->whereRaw('(year * 10000 + month * 100 + day) BETWEEN ? AND ?', [$fromInt, $toInt])
            ->count();
    }

    private function computeModuleValue(
        Journal $journal,
        string $module,
        string $from,
        string $to,
        string $unit,
    ): ?float {
        $fromInt = (int) Date::parse($from)->format('Ymd');
        $toInt = (int) Date::parse($to)->format('Ymd');

        if ($module === 'journal') {
            return (float) $this->countJournalDays($journal, $from, $to);
        }

        if ($module === 'steps') {
            $fromStart = Date::parse($from)->startOfDay();
            $toEnd = Date::parse($to)->endOfDay();

            if ($unit === 'km') {
                return (float) HealthMetric::query()
                    ->where('journal_id', $journal->id)
                    ->where('metric_type', 'walking_distance')
                    ->whereBetween('measured_at', [$fromStart, $toEnd])
                    ->sum('value');
            }

            if (str_contains($unit, 'avg') || str_contains($unit, 'giorno')) {
                $avg = HealthMetric::query()
                    ->where('journal_id', $journal->id)
                    ->where('metric_type', 'steps')
                    ->whereBetween('measured_at', [$fromStart, $toEnd])
                    ->avg('value');

                return $avg !== null ? (float) $avg : 0.0;
            }

            return (float) HealthMetric::query()
                ->where('journal_id', $journal->id)
                ->where('metric_type', 'steps')
                ->whereBetween('measured_at', [$fromStart, $toEnd])
                ->where('value', '>=', 8000)
                ->count();
        }

        $entriesQuery = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->whereRaw('(year * 10000 + month * 100 + day) BETWEEN ? AND ?', [$fromInt, $toInt]);

        return match ($module) {
            'physical_activity' => $this->computePhysicalActivityValue($entriesQuery, $unit),
            'sleep' => $this->computeSleepValue($entriesQuery, $unit),
            'reading' => (float) $entriesQuery->with('moduleReading')->whereHas('moduleReading')->get()
                ->filter(static fn(JournalEntry $e): bool => $e->moduleReading?->did_read_today === 'yes')->count(),
            'hobbies' => (float) $entriesQuery->with('moduleHobbies')->whereHas('moduleHobbies')->get()
                ->filter(static fn(JournalEntry $e): bool => $e->moduleHobbies?->did_hobbies === 'yes')->count(),
            'mood' => (float) $entriesQuery->with('moduleMood')->whereHas('moduleMood')->get()
                ->filter(static fn(JournalEntry $e): bool => in_array($e->moduleMood?->mood, ['good', 'great'], true))->count(),
            'work' => (float) $entriesQuery->with('moduleWork')->whereHas('moduleWork')->get()
                ->filter(static fn(JournalEntry $e): bool => $e->moduleWork?->worked === 'yes')->count(),
            default => null,
        };
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<JournalEntry>  $query
     */
    private function computePhysicalActivityValue($query, string $unit): float
    {
        $entries = $query->with('modulePhysicalActivity')
            ->whereHas('modulePhysicalActivity')
            ->get()
            ->filter(static fn(JournalEntry $e): bool => $e->modulePhysicalActivity?->has_done_physical_activity === 'yes');

        if ($unit === 'min' || $unit === 'minutes') {
            return (float) $entries->sum(static fn(JournalEntry $e): int => $e->modulePhysicalActivity !== null ? (int) ($e->modulePhysicalActivity->duration_minutes ?? 0) : 0);
        }

        if ($unit === 'hours' || $unit === 'h') {
            return round($entries->sum(static fn(JournalEntry $e): int => $e->modulePhysicalActivity !== null ? (int) ($e->modulePhysicalActivity->duration_minutes ?? 0) : 0) / 60.0, 2);
        }

        return (float) $entries->count();
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<JournalEntry>  $query
     */
    private function computeSleepValue($query, string $unit): float
    {
        $entries = $query->with('moduleSleep')->whereHas('moduleSleep')->get();
        $validMinutes = [];
        foreach ($entries as $entry) {
            $raw = $entry->moduleSleep?->sleep_duration_in_minutes;
            if ($raw !== null && is_numeric($raw)) {
                $mins = (int) $raw;
                if ($mins >= 120 && $mins <= 960) {
                    $validMinutes[] = $mins;
                }
            }
        }

        if ($validMinutes === []) {
            return 0.0;
        }

        if ($unit === 'hours' || $unit === 'h') {
            return round((array_sum($validMinutes) / count($validMinutes)) / 60.0, 2);
        }

        return (float) count(array_filter($validMinutes, static fn(int $m): bool => $m >= 420));
    }
}
