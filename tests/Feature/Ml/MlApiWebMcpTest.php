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
use App\Models\ModuleWork;
use App\Models\User;
use App\Services\OwnerIntelligence\TheMirrorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MlApiWebMcpTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_exposes_web_sanctum_llm_and_mcp_ml_endpoints_end_to_end(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'ml_enabled' => true,
            'llm_access_mode' => 'read_write',
            'llm_access_key' => str_repeat('m', 64),
        ]);

        // Synthetic 40-day dataset + 18 events
        for ($d = 1; $d <= 40; $d++) {
            $dt = now()->subDays(45 - $d);
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $dt->year,
                'month' => $dt->month,
                'day' => $dt->day,
            ]);
            ModuleMood::query()->create(['journal_entry_id' => $entry->id, 'mood' => $d % 2 === 0 ? 'good' : 'okay']);
            ModuleEnergy::query()->create(['journal_entry_id' => $entry->id, 'energy' => $d % 2 === 0 ? 'high' : 'low']);
            ModuleSleep::query()->create(['journal_entry_id' => $entry->id, 'sleep_duration_in_minutes' => $d % 2 === 0 ? 460 : 350]);
            ModulePhysicalActivity::query()->create(['journal_entry_id' => $entry->id, 'has_done_physical_activity' => $d % 2 === 0 ? 'yes' : 'no']);
            ModuleWork::query()->create(['journal_entry_id' => $entry->id, 'worked' => 'yes', 'work_load' => $d % 2 === 0 ? 'light' : 'heavy']);
        }
        for ($i = 1; $i <= 18; $i++) {
            LifeEvent::query()->create([
                'journal_id' => $journal->id,
                'event_type' => $i <= 9 ? 'workout' : 'work',
                'name' => $i <= 9 ? "Palestra pesi {$i}" : "Deploy server {$i}",
                'event_date' => now()->subDays(25 - $i)->toDateString(),
                'status' => 'actual',
            ]);
        }

        // Web Dashboard
        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.ml', ['slug' => $journal->slug], false))
            ->assertOk()
            ->assertSeeText('Unified ML Engine')
            ->assertSeeText('Registered Models & Versions');

        $this->actingAs($user)
            ->post(route('journal.owner-intelligence.ml.train', ['slug' => $journal->slug, 'modelKey' => 'event_category_classifier'], false))
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('journal.owner-intelligence.ml.maintenance', ['slug' => $journal->slug], false))
            ->assertRedirect();

        // Sanctum API
        $this->actingAs($user, 'sanctum')
            ->getJson("/api/journals/{$journal->id}/ml/status")
            ->assertOk()
            ->assertJsonPath('status.enabled', true);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/journals/{$journal->id}/ml/models")
            ->assertOk()
            ->assertJsonCount(7, 'models');

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/journals/{$journal->id}/ml/inference", [
                'model_key' => 'event_category_classifier',
                'input' => ['text' => 'Palestra gambe'],
            ])
            ->assertOk()
            ->assertJsonPath('result.predicted_label', 'workout');

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/journals/{$journal->id}/ml/monitoring")
            ->assertOk()
            ->assertJsonPath('analytics_overlay.enabled', true);

        // LLM REST
        $key = $journal->llm_access_key;
        $this->getJson("/llm/{$key}/ml/status")->assertOk()->assertJsonPath('status.enabled', true);
        $this->getJson("/llm/{$key}/ml/models")->assertOk()->assertJsonCount(7, 'models');
        $this->getJson("/llm/{$key}/ml/predictions")->assertOk()->assertJsonPath('journal_id', $journal->id);
        $this->getJson("/llm/{$key}/ml/overlay")->assertOk()->assertJsonPath('overlay.enabled', true);
        $this->postJson("/llm/{$key}/ml/train", ['model_key' => 'mood_forecaster'])->assertCreated();
        $this->postJson("/llm/{$key}/ml/infer", ['model_key' => 'event_category_classifier', 'input' => ['text' => 'Deploy app']])->assertOk();

        $model = MlModel::query()->where('journal_id', $journal->id)->where('model_key', 'event_category_classifier')->firstOrFail();
        $this->postJson("/llm/{$key}/ml/feedback", ['feedback_type' => 'confirm', 'model_id' => $model->id])->assertCreated();

        // MCP tools (4 Read + 4 Write)
        foreach ([
            ['get_ml_status', []],
            ['list_ml_models', []],
            ['get_ml_predictions', []],
            ['get_ml_analytics_overlay', []],
            ['train_ml_model', ['model_key' => 'behavioral_day_clusters']],
            ['run_ml_inference', ['model_key' => 'event_category_classifier', 'input' => ['text' => 'Palestra']]],
            ['submit_ml_feedback', ['feedback_type' => 'confirm', 'model_id' => $model->id]],
        ] as $idx => [$toolName, $args]) {
            $this->postJson("/llm/{$key}/mcp", [
                'jsonrpc' => '2.0',
                'id' => $idx + 1,
                'method' => 'tools/call',
                'params' => ['name' => $toolName, 'arguments' => $args],
            ])->assertOk()->assertJsonPath('result.isError', false);
        }

        // Graceful degradation when ML is disabled for this journal
        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/journals/{$journal->id}/ml/settings", ['ml_enabled' => false])
            ->assertOk()
            ->assertJsonPath('ml_enabled', false);

        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.index', ['slug' => $journal->slug], false))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.ml', ['slug' => $journal->slug], false))
            ->assertOk()
            ->assertSeeText('Disabled');

        $report = app(TheMirrorService::class)->generate($journal->fresh() ?? $journal, $user);
        $this->assertCount(20, $report->sections);
        $this->assertSame(0, $report->metadata['ml_active_models_count']);
    }
}
