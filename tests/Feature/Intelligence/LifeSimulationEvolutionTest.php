<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Models\Goal;
use App\Models\IntelligenceScenario;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleEnergy;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSleep;
use App\Models\ModuleSocialDensity;
use App\Models\ModuleWork;
use App\Models\User;
use App\Services\Intelligence\LifeSimulationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LifeSimulationEvolutionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_persists_scenarios_supports_new_types_and_compares_side_by_side(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => 'read_write',
            'llm_access_key' => str_repeat('f', 64),
        ]);

        Goal::query()->create([
            'journal_id' => $journal->id,
            'category' => 'fitness',
            'horizon' => 'medium_term',
            'objective_type' => 'quantitative',
            'title' => 'Run 10K',
            'status' => 'active',
        ]);

        for ($d = 1; $d <= 20; $d++) {
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => 2026,
                'month' => 10,
                'day' => $d,
            ]);
            ModuleMood::query()->create(['journal_entry_id' => $entry->id, 'mood' => $d % 2 === 0 ? 'good' : 'okay']);
            ModuleEnergy::query()->create(['journal_entry_id' => $entry->id, 'energy' => $d % 2 === 0 ? 'high' : 'normal']);
            ModulePhysicalActivity::query()->create(['journal_entry_id' => $entry->id, 'has_done_physical_activity' => $d % 2 === 0 ? 'yes' : 'no']);
            ModuleSleep::query()->create(['journal_entry_id' => $entry->id, 'sleep_duration_in_minutes' => $d % 2 === 0 ? 450 : 390]);
            ModuleWork::query()->create(['journal_entry_id' => $entry->id, 'worked' => 'yes', 'work_load' => $d <= 5 ? 'heavy' : 'medium', 'work_procrastinated' => $d <= 4 ? 'yes' : 'no']);
            ModuleSocialDensity::query()->create(['journal_entry_id' => $entry->id, 'social_density' => $d % 3 === 0 ? 'few people' : 'alone']);
        }

        $service = app(LifeSimulationService::class);
        $s1 = $service->runAndPersist($journal, $user, 'social_activity_shift', ['target_days_per_week' => 4, 'horizon_weeks' => 12], 'Social boost plan', 'monte_carlo');
        $s2 = $service->runAndPersist($journal, $user, 'goal_time_reallocation', ['hours_per_week' => 6, 'horizon_weeks' => 16, 'goal_title' => 'Run 10K']);
        $s3 = $service->runAndPersist($journal, $user, 'lifestyle_composite', ['target_days_per_week' => 4, 'target_sleep_hours' => 7.5, 'max_heavy_days_per_week' => 1]);

        $this->assertSame('social_activity_shift', $s1->scenario_type);
        $this->assertSame('monte_carlo', $s1->simulation_method);
        $this->assertSame(200, $s1->uncertainty_bounds['monte_carlo_iterations']);
        $this->assertArrayHasKey('p50', $s1->uncertainty_bounds);
        $this->assertNotEmpty($s1->assumptions);
        $this->assertNotEmpty($s1->risks_and_tradeoffs);
        $this->assertSame('2026-10-01', $s1->baseline_from?->format('Y-m-d'));
        $this->assertSame('2026-10-20', $s1->baseline_to?->format('Y-m-d'));

        $this->assertSame('goal_time_reallocation', $s2->scenario_type);
        $this->assertSame('lifestyle_composite', $s3->scenario_type);

        $comparison = $service->compareScenarios($journal, [$s1->id, $s2->id, $s3->id]);
        $this->assertSame(3, $comparison['comparison_summary']['count']);
        $this->assertNotNull($comparison['comparison_summary']['highest_evidence_scenario']);

        // Web UI run, view, compare, delete
        $this->actingAs($user)
            ->post(route('journal.owner-intelligence.simulations.run', ['slug' => $journal->slug], false), [
                'scenario_type' => 'sleep_schedule',
                'simulation_method' => 'statistical_model',
                'target_sleep_hours' => 8.0,
                'horizon_weeks' => 8,
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('intelligence_scenarios', 4);

        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.simulations', ['slug' => $journal->slug, 'compare' => [$s1->id, $s3->id]], false))
            ->assertOk()
            ->assertSeeText('Side-by-Side Scenario Comparison')
            ->assertSeeText('Social boost plan');

        // Delete scoping: other user cannot delete
        $otherUser = User::factory()->create();
        $otherJournal = Journal::factory()->create(['user_id' => $otherUser->id]);
        $this->actingAs($otherUser)
            ->delete(route('journal.owner-intelligence.simulations.destroy', ['slug' => $otherJournal->slug, 'scenario' => $s1->id], false))
            ->assertNotFound();

        $this->actingAs($user)
            ->delete(route('journal.owner-intelligence.simulations.destroy', ['slug' => $journal->slug, 'scenario' => $s2->id], false))
            ->assertRedirect();

        $this->assertNull(IntelligenceScenario::query()->find($s2->id));

        // Sanctum API
        $this->actingAs($user, 'sanctum')
            ->getJson("/api/journals/{$journal->id}/owner-intelligence/scenarios")
            ->assertOk()
            ->assertJsonCount(3, 'scenarios');

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/journals/{$journal->id}/owner-intelligence/scenarios", [
                'scenario_type' => 'habit_or_workout_frequency',
                'title' => 'API scenario',
                'parameters' => ['target_days_per_week' => 5],
            ])
            ->assertCreated()
            ->assertJsonPath('scenario.title', 'API scenario');

        // LLM REST
        $key = $journal->llm_access_key;
        $this->getJson("/llm/{$key}/scenarios")->assertOk()->assertJsonPath('journal_id', $journal->id);
        $this->getJson("/llm/{$key}/scenarios/compare?ids={$s1->id},{$s3->id}")->assertOk()->assertJsonPath('comparison.comparison_summary.count', 2);
        $this->postJson("/llm/{$key}/scenarios", [
            'scenario_type' => 'work_schedule_load',
            'title' => 'LLM scenario',
            'parameters' => ['max_heavy_days_per_week' => 1],
        ])->assertCreated()->assertJsonPath('scenario.title', 'LLM scenario');

        // MCP tools
        $this->postJson("/llm/{$key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'list_scenarios', 'arguments' => []],
        ])->assertOk()->assertJsonPath('result.isError', false);

        $this->postJson("/llm/{$key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'create_life_scenario',
                'arguments' => [
                    'scenario_type' => 'lifestyle_composite',
                    'simulation_method' => 'scenario_analysis',
                    'title' => 'MCP Composite',
                ],
            ],
        ])->assertOk()->assertJsonPath('result.isError', false);

        $this->postJson("/llm/{$key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'compare_scenarios',
                'arguments' => ['ids' => [$s1->id, $s3->id]],
            ],
        ])->assertOk()->assertJsonPath('result.isError', false);
    }
}
