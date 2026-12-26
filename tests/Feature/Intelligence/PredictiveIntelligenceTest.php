<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Models\IntelligencePredictionRecord;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleEnergy;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSleep;
use App\Models\User;
use App\Services\OwnerIntelligence\PredictiveIntelligenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PredictiveIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_reports_insufficient_evidence_on_sparse_data(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $records = app(PredictiveIntelligenceService::class)->generateForecasts($journal, $user, 'short');
        $this->assertGreaterThanOrEqual(7, $records->count());
        $this->assertTrue($records->every(static fn(IntelligencePredictionRecord $r): bool => $r->is_sufficient_evidence === false));
        $this->assertTrue($records->every(static fn(IntelligencePredictionRecord $r): bool => $r->statement === PredictiveIntelligenceService::INSUFFICIENT_MSG));
    }

    #[Test]
    public function it_creates_immutable_forecasts_evaluates_matured_outcomes_and_exposes_endpoints(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => 'read_write',
            'llm_access_key' => str_repeat('d', 64),
        ]);

        for ($d = 1; $d <= 20; $d++) {
            $date = now()->subDays(25 - $d);
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $date->year,
                'month' => $date->month,
                'day' => $date->day,
            ]);
            ModuleMood::query()->create(['journal_entry_id' => $entry->id, 'mood' => $d % 2 === 0 ? 'good' : 'okay']);
            ModuleEnergy::query()->create(['journal_entry_id' => $entry->id, 'energy' => 'normal']);
            ModuleSleep::query()->create(['journal_entry_id' => $entry->id, 'bedtime' => '23:00', 'wake_up_time' => '06:30', 'sleep_duration_in_minutes' => 450]);
            ModulePhysicalActivity::query()->create(['journal_entry_id' => $entry->id, 'has_done_physical_activity' => $d % 3 === 0 ? 'yes' : 'no']);
        }

        $service = app(PredictiveIntelligenceService::class);
        $first = $service->generateForecasts($journal, $user, 'short');
        $second = $service->generateForecasts($journal, $user, 'short');

        // Immutable: second run creates brand-new records rather than overwriting first
        $this->assertSame($first->count() * 2, IntelligencePredictionRecord::query()->where('journal_id', $journal->id)->count());
        $this->assertNotSame($first->first()->prediction_uuid, $second->first()->prediction_uuid);

        // Simulate matured prediction & evaluate against actual observations
        $moodPred = $first->firstWhere('subject_metric', 'mood');
        $this->assertNotNull($moodPred);
        $this->assertTrue($moodPred->is_sufficient_evidence);
        $moodPred->update([
            'predicted_at' => now()->subDays(20),
            'target_date' => now()->subDays(1),
        ]);

        $eval = $service->evaluateMaturedPredictions($journal, $user);
        $this->assertGreaterThanOrEqual(1, $eval['evaluated']);
        $moodPred->refresh();
        $this->assertSame('evaluated', $moodPred->validation_status);
        $this->assertNotNull($moodPred->actual_value);
        $this->assertNotNull($moodPred->absolute_error);

        // Web, Sanctum, LLM REST, MCP
        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.predictions', ['slug' => $journal->slug], false))
            ->assertOk()
            ->assertSeeText('Predictive Personal Intelligence');

        $key = $journal->llm_access_key;
        $this->getJson("/llm/{$key}/predictions")->assertOk()->assertJsonPath('journal_id', $journal->id);
        $this->postJson("/llm/{$key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'get_predictions', 'arguments' => []],
        ])->assertOk()->assertJsonPath('result.isError', false);
    }
}
