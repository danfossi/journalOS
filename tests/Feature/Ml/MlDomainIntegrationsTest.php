<?php

declare(strict_types=1);

namespace Tests\Feature\Ml;

use App\Enums\EntityType;
use App\Models\Journal;
use App\Models\JournalEntity;
use App\Models\JournalEntry;
use App\Models\LifeEvent;
use App\Models\ModuleEnergy;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSleep;
use App\Models\ModuleSocialDensity;
use App\Models\ModuleWork;
use App\Models\User;
use App\Services\Ml\Domains\AnalyticsMlService;
use App\Services\Ml\Domains\DomainMlService;
use App\Services\Ml\Domains\KnowledgeMlService;
use App\Services\Ml\Domains\SimulationMlBridge;
use App\Services\Ml\MlEngine;
use App\Services\OwnerIntelligence\TheMirrorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MlDomainIntegrationsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_integrates_ml_across_knowledge_analytics_owner_domains_and_simulations(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id, 'ml_enabled' => true]);

        // Synthetic 45-day dataset
        for ($d = 1; $d <= 45; $d++) {
            $dt = now()->subDays(50 - $d);
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $dt->year,
                'month' => $dt->month,
                'day' => $dt->day,
            ]);
            $good = $d % 2 === 0;
            ModuleMood::query()->create(['journal_entry_id' => $entry->id, 'mood' => $good ? 'good' : 'okay']);
            ModuleEnergy::query()->create(['journal_entry_id' => $entry->id, 'energy' => $good ? 'high' : 'low']);
            ModuleSleep::query()->create(['journal_entry_id' => $entry->id, 'sleep_duration_in_minutes' => $good ? 465 : 340]);
            ModulePhysicalActivity::query()->create(['journal_entry_id' => $entry->id, 'has_done_physical_activity' => $good ? 'yes' : 'no']);
            ModuleWork::query()->create(['journal_entry_id' => $entry->id, 'worked' => 'yes', 'work_load' => $good ? 'light' : 'heavy']);
            ModuleSocialDensity::query()->create(['journal_entry_id' => $entry->id, 'social_density' => $good ? 'few people' : 'alone']);
        }

        // Synthetic events including a duplicate pair within 1 day + alias entities
        for ($i = 1; $i <= 18; $i++) {
            LifeEvent::query()->create([
                'journal_id' => $journal->id,
                'event_type' => $i <= 9 ? 'workout' : 'work',
                'name' => $i <= 9 ? "Palestra pesi {$i}" : "Deploy server {$i}",
                'event_date' => now()->subDays(30 - $i)->toDateString(),
                'status' => 'actual',
            ]);
        }
        LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'event_type' => 'dining',
            'name' => 'Cena ristorante Tablo con Marco',
            'event_date' => now()->subDays(2)->toDateString(),
            'status' => 'actual',
        ]);
        LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'event_type' => 'dining',
            'name' => 'Cena Tablo con Marco',
            'event_date' => now()->subDays(1)->toDateString(),
            'status' => 'actual',
        ]);

        JournalEntity::query()->create([
            'journal_id' => $journal->id,
            'entity_type' => EntityType::Person,
            'canonical_name' => 'Marco Rossi',
            'normalized_name' => 'marco rossi',
        ]);
        JournalEntity::query()->create([
            'journal_id' => $journal->id,
            'entity_type' => EntityType::Person,
            'canonical_name' => 'Marco Ross',
            'normalized_name' => 'marco ross',
        ]);

        // Train models via unified MlEngine
        $engine = app(MlEngine::class);
        $engine->trainModel($journal, $user, 'event_category_classifier');
        $engine->trainModel($journal, $user, 'mood_forecaster');
        $engine->trainModel($journal, $user, 'energy_forecaster');
        $engine->trainModel($journal, $user, 'behavioral_day_clusters');
        $engine->trainModel($journal, $user, 'multivariate_anomaly_detector');

        // Phase 3: Knowledge ML (suggest-only, zero auto-merge)
        $knowledge = app(KnowledgeMlService::class);
        $cls = $knowledge->classifyEvent($journal, $user, 'Palestra pesi gambe');
        $this->assertTrue($cls['ok']);
        $this->assertSame('workout', $cls['predicted_label']);
        $this->assertTrue($cls['requires_user_confirmation']);

        $dupes = $knowledge->findDuplicateEventCandidates($journal);
        $this->assertTrue($dupes['enabled']);
        $this->assertNotEmpty($dupes['candidates']);
        $this->assertSame(0, LifeEvent::query()->where('journal_id', $journal->id)->whereNotNull('merged_into_event_id')->count());

        $aliases = $knowledge->suggestEntityAliases($journal);
        $this->assertNotEmpty($aliases['candidates']);
        $this->assertSame(0, JournalEntity::query()->where('journal_id', $journal->id)->whereNotNull('merged_into_entity_id')->count());

        // Phase 4: Analytics ML Overlay
        $overlay = app(AnalyticsMlService::class)->analyzeOverlay($journal, $user, 60);
        $this->assertTrue($overlay['enabled']);
        $this->assertIsArray($overlay['feature_importances']);
        $this->assertNotNull($overlay['clusters']);

        // Phase 5: Owner Intelligence & 20-Section Self-Analysis Integration
        $report = app(TheMirrorService::class)->generate($journal, $user, false, 'monthly');
        $this->assertCount(20, $report->sections);
        $this->assertGreaterThan(0, (int) ($report->metadata['ml_active_models_count'] ?? 0));

        // Phase 6: Domain-specific abstention on sparse domains
        $domains = app(DomainMlService::class)->domainReadinessAndInsights($journal, $user);
        $this->assertTrue($domains['enabled']);
        $this->assertSame('insufficient_data', $domains['domains']['nutrition']['status']);
        $this->assertSame('insufficient_data', $domains['domains']['finance']['status']);
        $this->assertSame('insufficient_data', $domains['domains']['goals']['status']);
        $this->assertSame('insufficient_data', $domains['domains']['decisions']['status']);
        $this->assertSame('restricted_privacy', $domains['domains']['habits_substances']['status']);

        // Phase 7: Simulation ML Bridge + Next-day forecasts
        $simBridge = app(SimulationMlBridge::class);
        $forecasts = $simBridge->generateLatestForecasts($journal, $user);
        $this->assertTrue($forecasts['enabled']);

        $whatIf = $simBridge->projectWhatIf($journal, $user, 'mood_forecaster', ['mood_lag_1' => 2.0, 'sleep_lag_1' => 5.5], ['sleep_lag_1' => 8.0]);
        if ($whatIf['ok']) {
            $this->assertSame('ml_model_projection', $whatIf['projection_type']);
            $this->assertStringContainsString('association does not prove causation', $whatIf['disclaimer']);
        }

        // Graceful degradation when ML is disabled
        $journal->update(['ml_enabled' => false]);
        $disabledOverlay = app(AnalyticsMlService::class)->analyzeOverlay($journal->fresh() ?? $journal, $user);
        $this->assertFalse($disabledOverlay['enabled']);
    }
}
