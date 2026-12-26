<?php

declare(strict_types=1);

namespace Tests\Feature\Ml;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\MlModel;
use App\Models\MlModelVersion;
use App\Models\ModuleEnergy;
use App\Models\ModuleMood;
use App\Models\ModuleSleep;
use App\Models\User;
use App\Services\Ml\EvaluationEngine;
use App\Services\Ml\FeatureRegistry;
use App\Services\Ml\FeatureStore;
use App\Services\Ml\MlArtifactStore;
use App\Services\Ml\MlConfiguration;
use App\Services\Ml\ModelRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

final class MlFoundationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_syncs_features_decrypts_in_php_preserves_nulls_and_prevents_future_leakage(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $count = app(FeatureRegistry::class)->syncToDatabase();
        $this->assertGreaterThanOrEqual(20, $count);

        // Synthetic test dataset: day 1 has mood only (sleep null), day 2 has sleep only (mood null)
        $e1 = JournalEntry::factory()->create(['journal_id' => $journal->id, 'year' => 2026, 'month' => 11, 'day' => 1]);
        ModuleMood::query()->create(['journal_entry_id' => $e1->id, 'mood' => 'great']);

        $e2 = JournalEntry::factory()->create(['journal_id' => $journal->id, 'year' => 2026, 'month' => 11, 'day' => 2]);
        ModuleSleep::query()->create(['journal_entry_id' => $e2->id, 'sleep_duration_in_minutes' => 450]);

        $e3 = JournalEntry::factory()->create(['journal_id' => $journal->id, 'year' => 2026, 'month' => 11, 'day' => 3]);
        ModuleEnergy::query()->create(['journal_entry_id' => $e3->id, 'energy' => 'low']);

        $store = app(FeatureStore::class);
        $matrix = $store->buildDailyMatrix($journal);

        $this->assertSame(3, $matrix['row_count']);
        $this->assertSame(5.0, $matrix['rows'][0]['mood_score']);
        $this->assertNull($matrix['rows'][0]['sleep_hours']);
        $this->assertNull($matrix['rows'][0]['mood_lag_1']); // no future leakage on day 1
        $this->assertSame(5.0, $matrix['rows'][1]['mood_lag_1']); // strictly past observation from day 1
        $this->assertNull($matrix['rows'][1]['mood_score']); // unknown preserved as null, never 0
        $this->assertSame(7.5, $matrix['rows'][1]['sleep_hours']);

        $snap = $store->persistSnapshot($journal, $matrix);
        $this->assertSame(3, $snap->row_count);
        $this->assertNotEmpty($snap->content_sha256);
    }

    #[Test]
    public function it_signs_artifacts_with_hmac_and_rejects_tampered_files(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $model = MlModel::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'model_key' => 'test_model',
            'name' => 'Test Model',
            'domain' => 'emotional',
            'task_type' => 'regression',
            'algorithm' => 'ridge_regression',
        ]);

        $artifactStore = app(MlArtifactStore::class);
        $meta = $artifactStore->save($journal->id, 'test_model', 1, ['weights' => ['a' => 1.25]]);

        $version = MlModelVersion::query()->create([
            'ml_model_id' => $model->id,
            'journal_id' => $journal->id,
            'version' => 1,
            'status' => 'candidate',
            'artifact_path' => $meta['artifact_path'],
            'artifact_sha256' => $meta['artifact_sha256'],
            'artifact_hmac' => $meta['artifact_hmac'],
            'artifact_bytes' => $meta['artifact_bytes'],
        ]);

        $loaded = $artifactStore->load($version);
        $this->assertSame(1.25, $loaded['weights']['a']);

        // Tamper file -> must throw RuntimeException
        Storage::disk('local')->put($meta['artifact_path'], '{"weights":{"a":999}}');
        $this->expectException(RuntimeException::class);
        $artifactStore->load($version);
    }

    #[Test]
    public function it_enforces_promotion_gates_rollback_and_temporal_splits(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id, 'ml_enabled' => false]);

        $this->assertFalse(app(MlConfiguration::class)->isEnabledForJournal($journal));

        $registry = app(ModelRegistry::class);
        $models = $registry->ensureDefaultModels($journal, $user);
        $this->assertCount(7, $models);

        $model = $models->firstOrFail();
        $badVer = MlModelVersion::query()->create([
            'ml_model_id' => $model->id,
            'journal_id' => $journal->id,
            'version' => 1,
            'status' => 'candidate',
            'artifact_path' => 'private/ml_artifacts/fake_v1.json',
            'evaluation_metrics' => ['mae' => 2.5],
            'beats_baseline' => false,
        ]);

        $caught = false;
        try {
            $registry->promoteVersion($model, $badVer);
        } catch (RuntimeException) {
            $caught = true;
        }
        $this->assertTrue($caught, 'Failing candidate must not be promoted.');

        $goodVer1 = MlModelVersion::query()->create([
            'ml_model_id' => $model->id,
            'journal_id' => $journal->id,
            'version' => 2,
            'status' => 'candidate',
            'artifact_path' => 'private/ml_artifacts/fake_v2.json',
            'evaluation_metrics' => ['mae' => 0.4],
            'beats_baseline' => true,
        ]);
        $goodVer2 = MlModelVersion::query()->create([
            'ml_model_id' => $model->id,
            'journal_id' => $journal->id,
            'version' => 3,
            'status' => 'candidate',
            'artifact_path' => 'private/ml_artifacts/fake_v3.json',
            'evaluation_metrics' => ['mae' => 0.3],
            'beats_baseline' => true,
        ]);

        $registry->promoteVersion($model, $goodVer1);
        $registry->promoteVersion($model, $goodVer2);
        $rolled = $registry->rollbackToVersion($model->fresh() ?? $model, 2);
        $this->assertSame('active', $rolled->status);
        $this->assertSame($goodVer1->id, $model->fresh()?->active_version_id);

        // Temporal split leakage check
        $rows = [];
        for ($d = 1; $d <= 10; $d++) {
            $rows[] = ['date' => sprintf('2026-10-%02d', $d), 'v' => $d];
        }
        $split = app(EvaluationEngine::class)->temporalSplit($rows, 0.20);
        $this->assertSame(8, count($split['train']));
        $this->assertSame(2, count($split['validation']));
        $this->assertLessThan($split['validation'][0]['date'], $split['train'][7]['date']);
    }
}
