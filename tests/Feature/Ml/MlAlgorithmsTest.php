<?php

declare(strict_types=1);

namespace Tests\Feature\Ml;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\LifeEvent;
use App\Models\MlModel;
use App\Models\ModuleEnergy;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSleep;
use App\Models\ModuleSocialDensity;
use App\Models\ModuleWork;
use App\Models\User;
use App\Services\Ml\Algorithms\IsolationForestDetector;
use App\Services\Ml\Algorithms\KMeansClusterer;
use App\Services\Ml\Algorithms\LogisticRegressionClassifier;
use App\Services\Ml\Algorithms\NaiveBayesTextClassifier;
use App\Services\Ml\Algorithms\RidgeRegressor;
use App\Services\Ml\Algorithms\SemanticSimilarityService;
use App\Services\Ml\MlEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MlAlgorithmsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function pure_php_algorithms_produce_accurate_explainable_outputs_on_synthetic_data(): void
    {
        // 1. Ridge Regression (synthetic linear relationship: y = 2 + 1.5*x1 - 0.8*x2)
        $regRows = [];
        $regTargets = [];
        for ($i = 1; $i <= 40; $i++) {
            $x1 = ($i % 7) + 1.0;
            $x2 = ($i % 5) * 0.5;
            $regRows[] = ['x1' => $x1, 'x2' => $x2];
            $regTargets[] = 2.0 + (1.5 * $x1) - (0.8 * $x2);
        }
        $ridge = new RidgeRegressor();
        $rModel = $ridge->fit($regRows, ['x1', 'x2'], $regTargets, 0.05);
        $rPred = $ridge->predict($rModel, ['x1' => 4.0, 'x2' => 1.0]);
        $this->assertEqualsWithDelta(7.2, $rPred, 0.25);
        $this->assertArrayHasKey('x1', $ridge->explain($rModel, ['x1' => 4.0, 'x2' => 1.0]));

        // 2. Logistic Regression (synthetic separable risk data)
        $clsRows = [];
        $clsLabels = [];
        for ($i = 0; $i < 40; $i++) {
            $sleep = $i < 20 ? 5.0 + ($i % 3) * 0.2 : 8.0 + ($i % 3) * 0.2;
            $load = $i < 20 ? 3.0 : 1.0;
            $clsRows[] = ['sleep' => $sleep, 'load' => $load];
            $clsLabels[] = $i < 20 ? 1 : 0;
        }
        $logReg = new LogisticRegressionClassifier();
        $lModel = $logReg->fit($clsRows, ['sleep', 'load'], $clsLabels);
        $this->assertGreaterThan(0.8, $logReg->predictProba($lModel, ['sleep' => 4.8, 'load' => 3.0]));
        $this->assertLessThan(0.2, $logReg->predictProba($lModel, ['sleep' => 8.5, 'load' => 1.0]));

        // 3. Naive Bayes bilingual text classifier
        $nb = new NaiveBayesTextClassifier();
        $nbModel = $nb->fit(
            ['palestra gambe pesi', 'corsa parco cardio', 'riunione server deploy', 'emergenza database backup', 'cena amici ristorante', 'aperitivo marco festa'],
            ['workout', 'workout', 'work', 'work', 'social', 'social'],
        );
        $this->assertSame('workout', $nb->predict($nbModel, 'sessione pesi palestra')['label']);
        $this->assertSame('work', $nb->predict($nbModel, 'deploy server produzione')['label']);

        // 4. K-Means++ clustering
        $kmRows = [];
        for ($i = 0; $i < 30; $i++) {
            $kmRows[] = $i < 15 ? ['a' => 1.0 + ($i % 3) * 0.1, 'b' => 1.0] : ['a' => 10.0 + ($i % 3) * 0.1, 'b' => 10.0];
        }
        $km = new KMeansClusterer();
        $kmModel = $km->fit($kmRows, ['a', 'b'], 2, 42);
        $this->assertGreaterThan(0.7, $kmModel['silhouette_score']);

        // 5. Isolation Forest anomaly detection
        $ifRows = [];
        for ($i = 0; $i < 50; $i++) {
            $ifRows[] = ['mood' => 3.5 + (($i % 3) - 1) * 0.2, 'sleep' => 7.5 + (($i % 3) - 1) * 0.2];
        }
        $iforest = new IsolationForestDetector();
        $ifModel = $iforest->fit($ifRows, ['mood', 'sleep'], 60, 32, 0.62, 42);
        $normalScore = $iforest->score($ifModel, ['mood' => 3.5, 'sleep' => 7.5]);
        $outlierScore = $iforest->score($ifModel, ['mood' => 0.2, 'sleep' => 1.5]);
        $this->assertGreaterThan($normalScore['score'], $outlierScore['score']);

        // 6. Semantic similarity
        $sim = new SemanticSimilarityService();
        $this->assertGreaterThan(0.6, $sim->compare('Cena al ristorante Tablo con Marco', 'Cena Tablo con Marco')['score']);
        $this->assertLessThan(0.3, $sim->compare('Cena al ristorante Tablo', 'Backup server postgres')['score']);
    }

    #[Test]
    public function unified_ml_engine_trains_promotes_infers_records_feedback_and_abstains_gracefully(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id, 'ml_enabled' => true]);

        // Synthetic 45-day journal dataset
        for ($d = 1; $d <= 45; $d++) {
            $dayDate = now()->subDays(50 - $d);
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $dayDate->year,
                'month' => $dayDate->month,
                'day' => $dayDate->day,
            ]);
            $good = $d % 2 === 0;
            ModuleMood::query()->create(['journal_entry_id' => $entry->id, 'mood' => $good ? 'good' : 'okay']);
            ModuleEnergy::query()->create(['journal_entry_id' => $entry->id, 'energy' => $good ? 'high' : 'low']);
            ModuleSleep::query()->create(['journal_entry_id' => $entry->id, 'sleep_duration_in_minutes' => $good ? 460 : 340]);
            ModulePhysicalActivity::query()->create(['journal_entry_id' => $entry->id, 'has_done_physical_activity' => $good ? 'yes' : 'no']);
            ModuleWork::query()->create(['journal_entry_id' => $entry->id, 'worked' => 'yes', 'work_load' => $good ? 'light' : 'heavy']);
            ModuleSocialDensity::query()->create(['journal_entry_id' => $entry->id, 'social_density' => $good ? 'few people' : 'alone']);
        }

        // Train life event classifier fails gracefully when insufficient events
        $engine = app(MlEngine::class);
        $failRun = $engine->trainModel($journal, $user, 'event_category_classifier');
        $this->assertSame('failed', $failRun->status);
        $this->assertStringContainsString('Insufficient', (string) $failRun->error_message);

        // Add 20 life events -> now trains & classifies
        for ($i = 1; $i <= 20; $i++) {
            LifeEvent::query()->create([
                'journal_id' => $journal->id,
                'event_type' => $i <= 10 ? 'workout' : 'work',
                'name' => $i <= 10 ? "Palestra sessione {$i}" : "Deploy server task {$i}",
                'event_date' => now()->subDays(25 - $i)->toDateString(),
                'status' => 'actual',
            ]);
        }

        $evRun = $engine->trainModel($journal, $user, 'event_category_classifier');
        $this->assertSame('completed', $evRun->status);

        $evInfer = $engine->infer($journal, $user, 'event_category_classifier', ['text' => 'Palestra pesi']);
        $this->assertTrue($evInfer['ok']);
        $this->assertSame('workout', $evInfer['predicted_label']);
        $this->assertNotNull($evInfer['prediction_id']);

        // Feedback loop records eligible training sample & confirms prediction
        $model = MlModel::query()->where('journal_id', $journal->id)->where('model_key', 'event_category_classifier')->firstOrFail();
        $fb = $engine->recordFeedback($journal, $user, 'confirm', (int) $evInfer['prediction_id'], $model->id, 'workout');
        $this->assertTrue($fb->is_eligible_for_training);

        // Train clustering + anomaly + forecaster
        $clRun = $engine->trainModel($journal, $user, 'behavioral_day_clusters');
        $this->assertSame('completed', $clRun->status);

        $ifRun = $engine->trainModel($journal, $user, 'multivariate_anomaly_detector');
        $this->assertSame('completed', $ifRun->status);

        $moodRun = $engine->trainModel($journal, $user, 'mood_forecaster');
        $this->assertSame('completed', $moodRun->status);

        $status = $engine->status($journal);
        $this->assertTrue($status['enabled']);
        $this->assertGreaterThanOrEqual(2, $status['active_models_count']);

        // Kill switch disables inference gracefully
        $journal->update(['ml_enabled' => false]);
        $disabledInfer = $engine->infer($journal->fresh() ?? $journal, $user, 'event_category_classifier', ['text' => 'Palestra']);
        $this->assertFalse($disabledInfer['ok']);
        $this->assertSame('disabled', $disabledInfer['status']);
    }
}
