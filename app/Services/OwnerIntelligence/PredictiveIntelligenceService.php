<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

use App\Models\FinancialTransaction;
use App\Models\Goal;
use App\Models\IntelligenceModelEvaluation;
use App\Models\IntelligencePredictionRecord;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\OwnerIntelligenceModelRun;
use App\Models\OwnerIntelligencePattern;
use App\Models\OwnerIntelligencePrediction;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Predictive Personal Intelligence Engine with immutable forecast history,
 * statistical uncertainty bands, honest insufficient-evidence guards,
 * automated post-horizon outcome validation, and drift detection.
 */
final class PredictiveIntelligenceService
{
    public const string MODEL_IDENTIFIER = 'ewma-trend-v1';

    public const string MODEL_VERSION = '1.0.0';

    public const int MIN_SAMPLE = 14;

    public const int MIN_FINANCE_TX = 10;

    public const string INSUFFICIENT_MSG = 'Insufficient historical evidence to generate a reliable prediction.';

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

    /**
     * Generate immutable statistical forecasts across all 7 predictive domains.
     *
     * @return Collection<int, IntelligencePredictionRecord>
     */
    public function generateForecasts(
        Journal $journal,
        User $owner,
        string $horizonType = 'medium',
        ?OwnerIntelligenceModelRun $run = null,
    ): Collection {
        $safeHorizon = array_key_exists($horizonType, IntelligencePredictionRecord::HORIZON_DAYS)
            ? $horizonType
            : 'medium';
        $horizonDays = IntelligencePredictionRecord::HORIZON_DAYS[$safeHorizon];
        $now = now();
        $targetDate = $now->copy()->addDays($horizonDays)->toDateString();

        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->with(['moduleMood', 'moduleEnergy', 'moduleSleep', 'moduleWork', 'modulePhysicalActivity', 'moduleReading', 'moduleSocialDensity', 'people'])
            ->orderBy('year')
            ->orderBy('month')
            ->orderBy('day')
            ->get();

        $windowFrom = $entries->isNotEmpty()
            ? sprintf('%04d-%02d-%02d', $entries->first()->year, $entries->first()->month, $entries->first()->day)
            : null;
        $windowTo = $entries->isNotEmpty()
            ? sprintf('%04d-%02d-%02d', $entries->last()->year, $entries->last()->month, $entries->last()->day)
            : null;

        $moodSeries = [];
        $energySeries = [];
        $sleepSeries = [];
        $workoutFlags = [];
        $overloadFlags = [];
        $habitFlags = [];
        $socialCounts = [];

        foreach ($entries as $e) {
            $mRaw = $e->moduleMood?->mood;
            if (is_string($mRaw) && isset(self::MOOD_SCORES[$mRaw])) {
                $moodSeries[] = self::MOOD_SCORES[$mRaw];
            }
            $enRaw = $e->moduleEnergy?->energy;
            if (is_string($enRaw) && isset(self::ENERGY_SCORES[$enRaw])) {
                $energySeries[] = self::ENERGY_SCORES[$enRaw];
            }
            $sMins = $e->moduleSleep !== null ? (int) ($e->moduleSleep->sleep_duration_in_minutes ?? 0) : 0;
            if ($sMins > 0) {
                $sleepSeries[] = $sMins / 60.0;
            }
            if ($e->modulePhysicalActivity !== null) {
                $didPa = $e->modulePhysicalActivity->has_done_physical_activity === 'yes' ? 1.0 : 0.0;
                $workoutFlags[] = $didPa;
                $habitFlags[] = $didPa;
            }
            if ($e->moduleWork !== null && $e->moduleWork->worked === 'yes') {
                $overloadFlags[] = ($e->moduleWork->work_load === 'heavy' || $e->moduleWork->work_procrastinated === 'yes') ? 1.0 : 0.0;
            }
            $socialCounts[] = (float) $e->people->count();
        }

        $activeGoals = Goal::query()->where('journal_id', $journal->id)->where('status', 'active')->get();
        $completedGoals = Goal::query()->where('journal_id', $journal->id)->where('status', 'completed')->count();
        $abandonedGoals = Goal::query()->where('journal_id', $journal->id)->where('status', 'abandoned')->count();

        $confirmedTx = FinancialTransaction::query()
            ->where('journal_id', $journal->id)
            ->where('transaction_status', 'confirmed')
            ->get(['transaction_type', 'amount', 'transacted_at']);

        $patternIds = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->whereIn('lifecycle_status', ['validated', 'active', 'discovered'])
            ->orderByDesc('confidence')
            ->limit(5)
            ->pluck('id')
            ->all();

        $created = collect();

        $makeNumeric = function (
            string $category,
            string $metric,
            string $label,
            array $series,
            float $minBound,
            float $maxBound,
            string $unit,
            string $limitation,
        ) use ($journal, $owner, $run, $now, $windowFrom, $windowTo, $safeHorizon, $horizonDays, $targetDate, $patternIds, &$created): void {
            $n = count($series);
            if ($n < self::MIN_SAMPLE) {
                $rec = IntelligencePredictionRecord::query()->create([
                    'journal_id' => $journal->id,
                    'user_id' => $owner->id,
                    'model_run_id' => $run?->id,
                    'prediction_uuid' => (string) Str::uuid(),
                    'category' => $category,
                    'subject_metric' => $metric,
                    'statement' => (string) __(self::INSUFFICIENT_MSG),
                    'predicted_at' => $now,
                    'window_from' => $windowFrom,
                    'window_to' => $windowTo,
                    'horizon_type' => $safeHorizon,
                    'horizon_days' => $horizonDays,
                    'target_date' => $targetDate,
                    'generation_method' => 'statistical_forecast',
                    'model_identifier' => self::MODEL_IDENTIFIER,
                    'model_version' => self::MODEL_VERSION,
                    'is_sufficient_evidence' => false,
                    'sample_size' => $n,
                    'limitations' => (string) __('Requires at least :min observations (currently :count).', ['min' => self::MIN_SAMPLE, 'count' => $n]),
                    'validation_status' => 'insufficient_outcome_data',
                ]);
                $created->push($rec);
                $this->syncLegacySummary($journal, $owner, $run, $rec);

                return;
            }

            $ewma = $this->ewma($series, 0.25);
            $std = $this->stdDev($series);
            $se = max(0.05, $std / sqrt($n));
            $halfBand = round(1.96 * $se * (1.0 + ($horizonDays / 90.0) * 0.5), 3);
            $pred = round(max($minBound, min($maxBound, $ewma)), 3);
            $low = round(max($minBound, $pred - $halfBand), 3);
            $high = round(min($maxBound, $pred + $halfBand), 3);
            $conf = round(min(0.88, max(0.35, 0.45 + min(0.4, $n / 120.0) - ($horizonDays / 300.0))), 3);

            $rec = IntelligencePredictionRecord::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'model_run_id' => $run?->id,
                'prediction_uuid' => (string) Str::uuid(),
                'category' => $category,
                'subject_metric' => $metric,
                'statement' => (string) __('Projected :label over next :daysd: :pred:unit (95% band: :low–:high:unit).', [
                    'label' => $label,
                    'days' => $horizonDays,
                    'pred' => sprintf('%.2f', $pred),
                    'unit' => $unit,
                    'low' => sprintf('%.2f', $low),
                    'high' => sprintf('%.2f', $high),
                ]),
                'predicted_at' => $now,
                'window_from' => $windowFrom,
                'window_to' => $windowTo,
                'horizon_type' => $safeHorizon,
                'horizon_days' => $horizonDays,
                'target_date' => $targetDate,
                'predicted_value' => $pred,
                'uncertainty_low' => $low,
                'uncertainty_high' => $high,
                'confidence' => $conf,
                'generation_method' => 'statistical_forecast',
                'model_identifier' => self::MODEL_IDENTIFIER,
                'model_version' => self::MODEL_VERSION,
                'is_sufficient_evidence' => true,
                'sample_size' => $n,
                'supporting_evidence' => [['metric' => $metric, 'ewma' => round($ewma, 3), 'std_dev' => round($std, 3), 'sample_size' => $n]],
                'relevant_pattern_ids' => $patternIds,
                'limitations' => $limitation,
                'validation_status' => 'pending',
            ]);
            $created->push($rec);
            $this->syncLegacySummary($journal, $owner, $run, $rec);
        };

        $makeProbability = function (
            string $category,
            string $metric,
            string $label,
            array $flags,
            string $limitation,
        ) use ($journal, $owner, $run, $now, $windowFrom, $windowTo, $safeHorizon, $horizonDays, $targetDate, $patternIds, &$created): void {
            $n = count($flags);
            if ($n < self::MIN_SAMPLE) {
                $rec = IntelligencePredictionRecord::query()->create([
                    'journal_id' => $journal->id,
                    'user_id' => $owner->id,
                    'model_run_id' => $run?->id,
                    'prediction_uuid' => (string) Str::uuid(),
                    'category' => $category,
                    'subject_metric' => $metric,
                    'statement' => (string) __(self::INSUFFICIENT_MSG),
                    'predicted_at' => $now,
                    'window_from' => $windowFrom,
                    'window_to' => $windowTo,
                    'horizon_type' => $safeHorizon,
                    'horizon_days' => $horizonDays,
                    'target_date' => $targetDate,
                    'generation_method' => 'statistical_forecast',
                    'model_identifier' => self::MODEL_IDENTIFIER,
                    'model_version' => self::MODEL_VERSION,
                    'is_sufficient_evidence' => false,
                    'sample_size' => $n,
                    'limitations' => (string) __('Requires at least :min observations (currently :count).', ['min' => self::MIN_SAMPLE, 'count' => $n]),
                    'validation_status' => 'insufficient_outcome_data',
                ]);
                $created->push($rec);
                $this->syncLegacySummary($journal, $owner, $run, $rec);

                return;
            }

            $prob = round(max(0.0, min(1.0, $this->ewma($flags, 0.2))), 4);
            $se = sqrt(($prob * (1.0 - $prob)) / max(1, $n));
            $conf = round(min(0.85, max(0.35, 0.45 + min(0.35, $n / 120.0))), 3);

            $rec = IntelligencePredictionRecord::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'model_run_id' => $run?->id,
                'prediction_uuid' => (string) Str::uuid(),
                'category' => $category,
                'subject_metric' => $metric,
                'statement' => (string) __('Estimated probability of :label over next :daysd: :pct%.', [
                    'label' => $label,
                    'days' => $horizonDays,
                    'pct' => sprintf('%.0f', $prob * 100.0),
                ]),
                'predicted_at' => $now,
                'window_from' => $windowFrom,
                'window_to' => $windowTo,
                'horizon_type' => $safeHorizon,
                'horizon_days' => $horizonDays,
                'target_date' => $targetDate,
                'calibrated_probability' => $prob,
                'predicted_outcome' => $prob >= 0.5 ? 'likely' : 'unlikely',
                'uncertainty_low' => round(max(0.0, $prob - 1.96 * $se), 4),
                'uncertainty_high' => round(min(1.0, $prob + 1.96 * $se), 4),
                'confidence' => $conf,
                'generation_method' => 'statistical_forecast',
                'model_identifier' => self::MODEL_IDENTIFIER,
                'model_version' => self::MODEL_VERSION,
                'is_sufficient_evidence' => true,
                'sample_size' => $n,
                'supporting_evidence' => [['metric' => $metric, 'ewma_rate' => $prob, 'sample_size' => $n]],
                'relevant_pattern_ids' => $patternIds,
                'limitations' => $limitation,
                'validation_status' => 'pending',
            ]);
            $created->push($rec);
            $this->syncLegacySummary($journal, $owner, $run, $rec);
        };

        $makeNumeric('emotional_psychological', 'mood', (string) __('mood average'), $moodSeries, 1.0, 5.0, '/5', (string) __('Statistical EWMA projection; sudden life events are unmodeled.'));
        $makeNumeric('emotional_psychological', 'energy', (string) __('energy average'), $energySeries, 1.0, 5.0, '/5', (string) __('Statistical EWMA projection; does not detect acute illness onset.'));
        $makeNumeric('health_physical', 'sleep_hours', (string) __('sleep duration'), $sleepSeries, 2.0, 14.0, 'h', (string) __('Based on logged sleep duration; does not produce medical advice.'));
        $makeProbability('productivity', 'overload_risk', (string) __('work overload / procrastination'), $overloadFlags, (string) __('Estimated from historical heavy-workload and procrastination frequency.'));
        $makeProbability('habits', 'workout_adherence', (string) __('workout adherence'), $habitFlags, (string) __('Empirical EWMA rate; ignores upcoming travel or injury.'));
        $makeNumeric('social_relational', 'social_activity', (string) __('daily contact interactions'), $socialCounts, 0.0, 50.0, '', (string) __('Tracks logged interaction frequency only — never infers third-party internal mental states.'));

        // Goals completion probability
        $closedGoals = $completedGoals + $abandonedGoals;
        if ($activeGoals->isNotEmpty() && $closedGoals >= 3) {
            $compRate = round($completedGoals / $closedGoals, 4);
            $rec = IntelligencePredictionRecord::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'model_run_id' => $run?->id,
                'prediction_uuid' => (string) Str::uuid(),
                'category' => 'goals',
                'subject_metric' => 'goal_completion',
                'statement' => (string) __('Historical goal completion rate across :count closed goals suggests :pct% baseline completion probability.', ['count' => $closedGoals, 'pct' => sprintf('%.0f', $compRate * 100.0)]),
                'predicted_at' => $now,
                'window_from' => $windowFrom,
                'window_to' => $windowTo,
                'horizon_type' => $safeHorizon,
                'horizon_days' => $horizonDays,
                'target_date' => $targetDate,
                'calibrated_probability' => $compRate,
                'predicted_outcome' => $compRate >= 0.5 ? 'likely' : 'at_risk',
                'confidence' => round(min(0.80, 0.40 + $closedGoals * 0.04), 3),
                'generation_method' => 'statistical_forecast',
                'model_identifier' => self::MODEL_IDENTIFIER,
                'model_version' => self::MODEL_VERSION,
                'is_sufficient_evidence' => true,
                'sample_size' => $closedGoals,
                'limitations' => (string) __('Small historical goal sample may shift significantly with one new outcome.'),
                'validation_status' => 'pending',
            ]);
            $created->push($rec);
            $this->syncLegacySummary($journal, $owner, $run, $rec);
        } else {
            $rec = IntelligencePredictionRecord::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'model_run_id' => $run?->id,
                'prediction_uuid' => (string) Str::uuid(),
                'category' => 'goals',
                'subject_metric' => 'goal_completion',
                'statement' => self::INSUFFICIENT_MSG,
                'predicted_at' => $now,
                'window_from' => $windowFrom,
                'window_to' => $windowTo,
                'horizon_type' => $safeHorizon,
                'horizon_days' => $horizonDays,
                'target_date' => $targetDate,
                'generation_method' => 'statistical_forecast',
                'model_identifier' => self::MODEL_IDENTIFIER,
                'model_version' => self::MODEL_VERSION,
                'is_sufficient_evidence' => false,
                'sample_size' => $closedGoals,
                'limitations' => (string) __('Requires at least 1 active goal and 3 closed (completed/abandoned) goals.'),
                'validation_status' => 'insufficient_outcome_data',
            ]);
            $created->push($rec);
            $this->syncLegacySummary($journal, $owner, $run, $rec);
        }

        // Financial cashflow forecast (strictly confirmed transactions only)
        if ($confirmedTx->count() >= self::MIN_FINANCE_TX) {
            $income = (float) $confirmedTx->where('transaction_type', 'income')->sum('amount');
            $expense = (float) $confirmedTx->where('transaction_type', 'expense')->sum('amount');
            $net = round($income - $expense, 2);
            $rec = IntelligencePredictionRecord::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'model_run_id' => $run?->id,
                'prediction_uuid' => (string) Str::uuid(),
                'category' => 'financial',
                'subject_metric' => 'monthly_cashflow',
                'statement' => (string) __('Observed confirmed cashflow net: :net across :count confirmed transactions.', ['net' => sprintf('%.2f', $net), 'count' => $confirmedTx->count()]),
                'predicted_at' => $now,
                'window_from' => $windowFrom,
                'window_to' => $windowTo,
                'horizon_type' => $safeHorizon,
                'horizon_days' => $horizonDays,
                'target_date' => $targetDate,
                'predicted_value' => $net,
                'confidence' => round(min(0.75, 0.35 + $confirmedTx->count() / 100.0), 3),
                'generation_method' => 'statistical_forecast',
                'model_identifier' => self::MODEL_IDENTIFIER,
                'model_version' => self::MODEL_VERSION,
                'is_sufficient_evidence' => true,
                'sample_size' => $confirmedTx->count(),
                'limitations' => (string) __('Uses confirmed transactions only; omits unlogged recurring bills or irregular purchases.'),
                'validation_status' => 'pending',
            ]);
            $created->push($rec);
            $this->syncLegacySummary($journal, $owner, $run, $rec);
        } else {
            $rec = IntelligencePredictionRecord::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'model_run_id' => $run?->id,
                'prediction_uuid' => (string) Str::uuid(),
                'category' => 'financial',
                'subject_metric' => 'monthly_cashflow',
                'statement' => self::INSUFFICIENT_MSG,
                'predicted_at' => $now,
                'window_from' => $windowFrom,
                'window_to' => $windowTo,
                'horizon_type' => $safeHorizon,
                'horizon_days' => $horizonDays,
                'target_date' => $targetDate,
                'generation_method' => 'statistical_forecast',
                'model_identifier' => self::MODEL_IDENTIFIER,
                'model_version' => self::MODEL_VERSION,
                'is_sufficient_evidence' => false,
                'sample_size' => $confirmedTx->count(),
                'limitations' => (string) __('Requires at least :min confirmed financial transactions.', ['min' => self::MIN_FINANCE_TX]),
                'validation_status' => 'insufficient_outcome_data',
            ]);
            $created->push($rec);
            $this->syncLegacySummary($journal, $owner, $run, $rec);
        }

        return $created;
    }

    /**
     * Evaluate matured predictions against actual subsequent observations and update drift metrics.
     *
     * @return array{evaluated: int, insufficient: int, evaluations: Collection<int, IntelligenceModelEvaluation>}
     */
    public function evaluateMaturedPredictions(Journal $journal, User $owner): array
    {
        $today = now()->toDateString();
        $matured = IntelligencePredictionRecord::query()
            ->where('journal_id', $journal->id)
            ->where('validation_status', 'pending')
            ->where('is_sufficient_evidence', true)
            ->whereDate('target_date', '<=', $today)
            ->get();

        $evaluated = 0;
        $insufficient = 0;

        foreach ($matured as $pred) {
            $actual = $this->measureActualMetric($journal, $pred);
            if ($actual === null) {
                $pred->update([
                    'validation_status' => 'insufficient_outcome_data',
                    'evaluated_at' => now(),
                ]);
                $insufficient++;

                continue;
            }

            $absError = null;
            $brier = null;
            $classification = 'numeric_evaluated';

            if ($pred->predicted_value !== null) {
                $absError = round(abs($pred->predicted_value - $actual), 4);
            } elseif ($pred->calibrated_probability !== null) {
                $binaryActual = $actual >= 0.5 ? 1.0 : 0.0;
                $brier = round(($pred->calibrated_probability - $binaryActual) ** 2, 4);
                $predPos = $pred->calibrated_probability >= 0.5;
                $actPos = $binaryActual >= 0.5;
                $classification = match (true) {
                    $predPos && $actPos => 'true_positive',
                    $predPos && !$actPos => 'false_positive',
                    !$predPos && !$actPos => 'true_negative',
                    default => 'false_negative',
                };
            }

            $pred->update([
                'actual_value' => round($actual, 4),
                'actual_outcome' => $actual >= 0.5 ? 'observed_positive' : 'observed_low',
                'absolute_error' => $absError,
                'brier_score' => $brier,
                'outcome_classification' => $classification,
                'validation_status' => 'evaluated',
                'evaluated_at' => now(),
            ]);
            $evaluated++;
        }

        // Recompute per-domain/horizon evaluation summaries & drift detection
        $allEval = IntelligencePredictionRecord::query()
            ->where('journal_id', $journal->id)
            ->where('validation_status', 'evaluated')
            ->orderBy('evaluated_at')
            ->get()
            ->groupBy(static fn(IntelligencePredictionRecord $p): string => $p->category . '|' . $p->horizon_type . '|' . $p->model_identifier);

        foreach ($allEval as $group) {
            $first = $group->first();
            $cnt = $group->count();
            $maes = $group->pluck('absolute_error')->filter(static fn($v): bool => $v !== null)->values()->all();
            $briers = $group->pluck('brier_score')->filter(static fn($v): bool => $v !== null)->values()->all();
            $fp = $group->where('outcome_classification', 'false_positive')->count();
            $fn = $group->where('outcome_classification', 'false_negative')->count();
            $tp = $group->where('outcome_classification', 'true_positive')->count();
            $tn = $group->where('outcome_classification', 'true_negative')->count();
            $binaryTotal = $tp + $tn + $fp + $fn;

            $driftDetected = false;
            $driftScore = null;
            $errSeries = $maes !== [] ? $maes : $briers;
            if (count($errSeries) >= 4) {
                $mid = (int) floor(count($errSeries) / 2);
                $earlyMean = array_sum(array_slice($errSeries, 0, $mid)) / max(1, $mid);
                $lateMean = array_sum(array_slice($errSeries, $mid)) / max(1, count($errSeries) - $mid);
                if ($earlyMean > 0.001) {
                    $driftScore = round(($lateMean - $earlyMean) / $earlyMean, 4);
                    $driftDetected = $driftScore > 0.25;
                }
            }

            IntelligenceModelEvaluation::query()->updateOrCreate(
                [
                    'journal_id' => $journal->id,
                    'domain_category' => $first->category,
                    'horizon_type' => $first->horizon_type,
                    'model_identifier' => $first->model_identifier,
                ],
                [
                    'user_id' => $owner->id,
                    'model_version' => $first->model_version,
                    'evaluated_count' => $cnt,
                    'accuracy_rate' => $binaryTotal > 0 ? round(($tp + $tn) / $binaryTotal, 4) : null,
                    'mean_absolute_error' => $maes !== [] ? round(array_sum($maes) / count($maes), 4) : null,
                    'mean_brier_score' => $briers !== [] ? round(array_sum($briers) / count($briers), 4) : null,
                    'false_positives' => $fp,
                    'false_negatives' => $fn,
                    'drift_detected' => $driftDetected,
                    'drift_score' => $driftScore,
                    'evaluated_at' => now(),
                ],
            );
        }

        return [
            'evaluated' => $evaluated,
            'insufficient' => $insufficient,
            'evaluations' => IntelligenceModelEvaluation::query()->where('journal_id', $journal->id)->get(),
        ];
    }

    private function measureActualMetric(Journal $journal, IntelligencePredictionRecord $pred): ?float
    {
        $fromInt = (int) str_replace('-', '', $pred->predicted_at->toDateString());
        $toInt = (int) str_replace('-', '', $pred->target_date->toDateString());

        $entries = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->whereRaw('(year * 10000 + month * 100 + day) BETWEEN ? AND ?', [$fromInt, $toInt])
            ->with(['moduleMood', 'moduleEnergy', 'moduleSleep', 'moduleWork', 'modulePhysicalActivity', 'people'])
            ->get();

        if ($entries->isEmpty()) {
            return null;
        }

        $vals = [];
        foreach ($entries as $e) {
            match ($pred->subject_metric) {
                'mood' => ($m = $e->moduleMood?->mood) !== null && isset(self::MOOD_SCORES[$m]) ? $vals[] = self::MOOD_SCORES[$m] : null,
                'energy' => ($en = $e->moduleEnergy?->energy) !== null && isset(self::ENERGY_SCORES[$en]) ? $vals[] = self::ENERGY_SCORES[$en] : null,
                'sleep_hours' => $e->moduleSleep !== null && ((int) ($e->moduleSleep->sleep_duration_in_minutes ?? 0)) > 0 ? $vals[] = ((int) $e->moduleSleep->sleep_duration_in_minutes) / 60.0 : null,
                'workout_adherence' => $e->modulePhysicalActivity !== null ? $vals[] = ($e->modulePhysicalActivity->has_done_physical_activity === 'yes' ? 1.0 : 0.0) : null,
                'overload_risk' => $e->moduleWork?->worked === 'yes' ? $vals[] = (($e->moduleWork->work_load === 'heavy' || $e->moduleWork->work_procrastinated === 'yes') ? 1.0 : 0.0) : null,
                'social_activity' => $vals[] = (float) $e->people->count(),
                default => null,
            };
        }

        return $vals !== [] ? (array_sum($vals) / count($vals)) : null;
    }

    private function syncLegacySummary(
        Journal $journal,
        User $owner,
        ?OwnerIntelligenceModelRun $run,
        IntelligencePredictionRecord $rec,
    ): void {
        OwnerIntelligencePrediction::query()->updateOrCreate(
            [
                'journal_id' => $journal->id,
                'prediction_key' => $rec->category . '_' . $rec->subject_metric . '_' . $rec->horizon_type,
            ],
            [
                'user_id' => $owner->id,
                'model_run_id' => $run?->id,
                'prediction_type' => $rec->category,
                'title' => str_replace('_', ' ', ucfirst($rec->subject_metric)) . " ({$rec->horizon_type})",
                'description' => $rec->statement,
                'is_sufficient_evidence' => $rec->is_sufficient_evidence,
                'estimated_probability' => $rec->calibrated_probability,
                'horizon_days' => $rec->horizon_days,
                'confidence' => $rec->confidence,
                'sample_size' => $rec->sample_size,
                'supporting_evidence' => $rec->supporting_evidence,
                'limitations' => $rec->limitations,
                'recalculated_at' => now(),
            ],
        );
    }

    /**
     * @param  array<int, float>  $series
     */
    private function ewma(array $series, float $alpha): float
    {
        $value = $series[0];
        $cnt = count($series);
        for ($i = 1; $i < $cnt; $i++) {
            $value = ($alpha * $series[$i]) + ((1.0 - $alpha) * $value);
        }

        return $value;
    }

    /**
     * @param  array<int, float>  $series
     */
    private function stdDev(array $series): float
    {
        $n = count($series);
        if ($n < 2) {
            return 0.0;
        }
        $mean = array_sum($series) / $n;
        $sumSq = 0.0;
        foreach ($series as $v) {
            $sumSq += ($v - $mean) ** 2;
        }

        return sqrt($sumSq / ($n - 1));
    }
}
