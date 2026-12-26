<?php

declare(strict_types=1);

namespace Tests\Feature\Ml;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\MlFeedback;
use App\Models\MlModel;
use App\Models\MlModelVersion;
use App\Models\MlPrediction;
use App\Models\ModuleMood;
use App\Models\User;
use App\Services\Ml\ContinuousLearningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MlContinuousLearningTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_evaluates_matured_predictions_detects_mae_drift_and_runs_maintenance_command(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id, 'ml_enabled' => true]);

        $model = MlModel::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'model_key' => 'mood_forecaster',
            'name' => 'Mood Forecaster',
            'domain' => 'emotional',
            'task_type' => 'forecasting',
            'algorithm' => 'temporal_lagged_ridge',
            'status' => 'active',
            'last_trained_at' => now()->subDays(10),
        ]);

        $ver = MlModelVersion::query()->create([
            'ml_model_id' => $model->id,
            'journal_id' => $journal->id,
            'version' => 1,
            'status' => 'active',
            'evaluation_metrics' => ['mae' => 0.40],
            'beats_baseline' => true,
        ]);
        $model->update(['active_version_id' => $ver->id]);

        // Synthetic 6 matured days where actual mood=5.0 vs predicted=3.0 (MAE=2.0 >> 0.40 * 1.25)
        for ($d = 1; $d <= 6; $d++) {
            $dt = now()->subDays($d);
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $dt->year,
                'month' => $dt->month,
                'day' => $dt->day,
            ]);
            ModuleMood::query()->create(['journal_entry_id' => $entry->id, 'mood' => 'great']);

            MlPrediction::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $user->id,
                'ml_model_id' => $model->id,
                'ml_model_version_id' => $ver->id,
                'prediction_uuid' => 'ml-cl-' . $d,
                'prediction_type' => 'forecasting',
                'domain' => 'emotional',
                'target_metric' => 'mood_score',
                'target_date' => $dt->toDateString(),
                'predicted_value' => 3.0,
                'validation_status' => 'unverified',
                'predicted_at' => $dt->copy()->subDay(),
            ]);
        }

        // Eligible feedback rows
        for ($f = 1; $f <= 5; $f++) {
            MlFeedback::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $user->id,
                'ml_model_id' => $model->id,
                'feedback_type' => 'correct',
                'corrected_value' => 5.0,
                'is_eligible_for_training' => true,
            ]);
        }

        $service = app(ContinuousLearningService::class);
        $eval = $service->evaluateMaturedPredictions($journal);
        $this->assertSame(6, $eval['evaluated']);

        $drift = $service->detectDrift($journal, $model->fresh() ?? $model);
        $this->assertTrue($drift['drift_detected']);
        $this->assertSame(2.0, $drift['recent_mae']);

        $eligibility = $service->assessRetrainingEligibility($journal, $model->fresh() ?? $model);
        $this->assertTrue($eligibility['eligible']);
        $this->assertContains('mae_drift_detected', $eligibility['reasons']);
        $this->assertContains('eligible_feedback>=5', $eligibility['reasons']);

        // Scheduler command executes cleanly
        $this->artisan('journalos:run-predictive-intelligence', ['--journal-id' => $journal->id])
            ->assertExitCode(0);
    }
}
