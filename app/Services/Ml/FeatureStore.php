<?php

declare(strict_types=1);

namespace App\Services\Ml;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\MlFeatureSnapshot;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Extracts chronological, null-preserving feature matrices from encrypted Module* rows in PHP.
 * All lag and rolling features use strictly past observations (< t) to prevent target leakage.
 */
final class FeatureStore
{
    private const array MOOD_MAP = ['terrible' => 1.0, 'bad' => 2.0, 'okay' => 3.0, 'good' => 4.0, 'great' => 5.0];

    private const array ENERGY_MAP = ['very low' => 1.0, 'low' => 2.0, 'normal' => 3.0, 'high' => 4.0, 'very high' => 5.0];

    private const array SLEEP_QUALITY_MAP = ['terrible' => 1.0, 'poor' => 2.0, 'fair' => 3.0, 'good' => 4.0, 'great' => 5.0];

    private const array WORK_LOAD_MAP = ['light' => 1.0, 'medium' => 2.0, 'heavy' => 3.0];

    private const array COGNITIVE_MAP = ['very low' => 1.0, 'low' => 2.0, 'high' => 3.0, 'overwhelming' => 4.0];

    private const array SOCIAL_MAP = ['alone' => 0.0, 'few people' => 1.0, 'crowd' => 2.0];

    private const array ALCOHOL_MAP = ['none' => 0.0, 'light' => 1.0, 'moderate' => 2.0, 'heavy' => 3.0];

    /**
     * @return array{
     *   rows: array<int, array<string, float|string|null>>,
     *   feature_keys: array<int, string>,
     *   coverage: array<string, float>,
     *   window_from: string|null,
     *   window_to: string|null,
     *   row_count: int
     * }
     */
    public function buildDailyMatrix(
        Journal $journal,
        ?string $from = null,
        ?string $to = null,
        bool $includeSensitive = false,
        ?int $maxRows = null,
    ): array {
        $limit = $maxRows ?? (int) config('ml.max_training_rows', 5000);

        $query = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with([
                'moduleMood',
                'moduleEnergy',
                'moduleSleep',
                'modulePhysicalActivity',
                'moduleWork',
                'moduleCognitiveLoad',
                'moduleSocialDensity',
                'moduleHobbies',
            ]);

        if ($includeSensitive) {
            $query->with(['moduleSubstancesHabits']);
        }

        if ($from !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) {
            $fromInt = (int) str_replace('-', '', $from);
            $query->whereRaw('(year * 10000 + month * 100 + day) >= ?', [$fromInt]);
        }

        if ($to !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) === 1) {
            $toInt = (int) str_replace('-', '', $to);
            $query->whereRaw('(year * 10000 + month * 100 + day) <= ?', [$toInt]);
        }

        $entries = $query
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day')
            ->limit(max(1, $limit))
            ->get();

        $rows = [];
        $moodHist = [];
        $energyHist = [];
        $sleepHist = [];
        $workoutHist = [];

        foreach ($entries as $entry) {
            $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
            $dow = (int) Carbon::createFromDate($entry->year, $entry->month, $entry->day)->dayOfWeekIso;
            $angle = (2.0 * M_PI * ($dow - 1)) / 7.0;

            $mood = $this->mapNullable($entry->moduleMood?->mood, self::MOOD_MAP);
            $energy = $this->mapNullable($entry->moduleEnergy?->energy, self::ENERGY_MAP);
            $sleepMin = $entry->moduleSleep !== null && $entry->moduleSleep->sleep_duration_in_minutes !== null
                ? (int) $entry->moduleSleep->sleep_duration_in_minutes
                : null;
            $sleepHours = ($sleepMin !== null && $sleepMin > 0 && $sleepMin <= 1440) ? round($sleepMin / 60.0, 3) : null;
            $sleepQuality = $this->mapNullable($entry->moduleSleep?->sleep_quality, self::SLEEP_QUALITY_MAP);

            $didWorkout = $this->yesNoNullable($entry->modulePhysicalActivity?->has_done_physical_activity);
            $workoutMin = $entry->modulePhysicalActivity !== null && $entry->modulePhysicalActivity->duration_minutes !== null
                ? (float) (int) $entry->modulePhysicalActivity->duration_minutes
                : null;
            $worked = $this->yesNoNullable($entry->moduleWork?->worked);
            $workLoad = $this->mapNullable($entry->moduleWork?->work_load, self::WORK_LOAD_MAP);
            $workProc = $this->yesNoNullable($entry->moduleWork?->work_procrastinated);
            $cogLoad = $this->mapNullable($entry->moduleCognitiveLoad?->cognitive_load, self::COGNITIVE_MAP);
            $social = $this->mapNullable($entry->moduleSocialDensity?->social_density, self::SOCIAL_MAP);
            $didHobbies = $this->yesNoNullable($entry->moduleHobbies?->did_hobbies);
            $hobbyMin = $entry->moduleHobbies !== null && $entry->moduleHobbies->duration_minutes !== null
                ? (float) (int) $entry->moduleHobbies->duration_minutes
                : null;

            $row = [
                'date' => $dateStr,
                'mood_score' => $mood,
                'energy_score' => $energy,
                'sleep_hours' => $sleepHours,
                'sleep_quality_score' => $sleepQuality,
                'did_workout' => $didWorkout,
                'workout_duration_min' => $workoutMin,
                'worked' => $worked,
                'work_load_score' => $workLoad,
                'work_procrastinated' => $workProc,
                'cognitive_load_score' => $cogLoad,
                'social_density_score' => $social,
                'did_hobbies' => $didHobbies,
                'hobby_duration_min' => $hobbyMin,
                'day_of_week_sin' => round(sin($angle), 4),
                'day_of_week_cos' => round(cos($angle), 4),
                'is_weekend' => $dow >= 6 ? 1.0 : 0.0,
                // Strictly past observations (< t) — zero future leakage
                'mood_lag_1' => $this->lastNonNull($moodHist),
                'energy_lag_1' => $this->lastNonNull($energyHist),
                'sleep_lag_1' => $this->lastNonNull($sleepHist),
                'mood_rolling_7d' => $this->trailingMean($moodHist, 7),
                'energy_rolling_7d' => $this->trailingMean($energyHist, 7),
                'sleep_rolling_7d' => $this->trailingMean($sleepHist, 7),
                'workout_rolling_7d' => $this->trailingMean($workoutHist, 7),
            ];

            if ($includeSensitive && $entry->relationLoaded('moduleSubstancesHabits')) {
                $row['alcohol_level'] = $this->mapNullable($entry->moduleSubstancesHabits?->alcohol, self::ALCOHOL_MAP);
                $row['caffeine_cups'] = $entry->moduleSubstancesHabits !== null && $entry->moduleSubstancesHabits->caffeine_cups !== null
                    ? (float) (int) $entry->moduleSubstancesHabits->caffeine_cups
                    : null;
            }

            $rows[] = $row;

            $moodHist[] = $mood;
            $energyHist[] = $energy;
            $sleepHist[] = $sleepHours;
            $workoutHist[] = $didWorkout;
        }

        $featureKeys = $rows !== []
            ? array_values(array_filter(array_keys($rows[0]), static fn(string $k): bool => $k !== 'date'))
            : [];

        $coverage = [];
        $n = count($rows);
        foreach ($featureKeys as $k) {
            if ($n === 0) {
                $coverage[$k] = 0.0;

                continue;
            }
            $present = 0;
            foreach ($rows as $r) {
                if ($r[$k] !== null) {
                    $present++;
                }
            }
            $coverage[$k] = round(($present / $n) * 100.0, 1);
        }

        return [
            'rows' => $rows,
            'feature_keys' => $featureKeys,
            'coverage' => $coverage,
            'window_from' => $rows !== [] ? (string) $rows[0]['date'] : null,
            'window_to' => $rows !== [] ? (string) $rows[$n - 1]['date'] : null,
            'row_count' => $n,
        ];
    }

    /**
     * Persist metadata-only feature snapshot (coverage stats + hash, zero raw diary text).
     *
     * @param  array<string, mixed>  $matrix
     */
    public function persistSnapshot(Journal $journal, array $matrix): MlFeatureSnapshot
    {
        $signature = hash('sha256', (string) json_encode([
            'version' => FeatureRegistry::SCHEMA_VERSION,
            'window_from' => $matrix['window_from'] ?? null,
            'window_to' => $matrix['window_to'] ?? null,
            'row_count' => $matrix['row_count'] ?? 0,
            'coverage' => $matrix['coverage'] ?? [],
        ]));

        return MlFeatureSnapshot::query()->create([
            'journal_id' => $journal->id,
            'snapshot_uuid' => Str::uuid()->toString(),
            'feature_schema_version' => FeatureRegistry::SCHEMA_VERSION,
            'window_from' => $matrix['window_from'] ?? null,
            'window_to' => $matrix['window_to'] ?? null,
            'row_count' => (int) ($matrix['row_count'] ?? 0),
            'feature_keys' => array_values((array) ($matrix['feature_keys'] ?? [])),
            'coverage_stats' => (array) ($matrix['coverage'] ?? []),
            'content_sha256' => $signature,
            'computed_at' => now(),
        ]);
    }

    /**
     * @param  array<string, float>  $map
     */
    private function mapNullable(?string $value, array $map): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $map[$value] ?? null;
    }

    private function yesNoNullable(?string $value): ?float
    {
        return match ($value) {
            'yes' => 1.0,
            'no' => 0.0,
            default => null,
        };
    }

    /**
     * @param  array<int, float|null>  $history
     */
    private function lastNonNull(array $history): ?float
    {
        for ($i = count($history) - 1; $i >= 0; $i--) {
            if ($history[$i] !== null) {
                return $history[$i];
            }
        }

        return null;
    }

    /**
     * @param  array<int, float|null>  $history
     */
    private function trailingMean(array $history, int $window): ?float
    {
        $slice = array_slice($history, -$window);
        $valid = array_values(array_filter($slice, static fn(?float $v): bool => $v !== null));
        if ($valid === []) {
            return null;
        }

        return round(array_sum($valid) / count($valid), 4);
    }
}
