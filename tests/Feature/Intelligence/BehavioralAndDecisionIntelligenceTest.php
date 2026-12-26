<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Models\IntelligenceBehavioralExperiment;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSubstancesHabits;
use App\Models\ModuleWork;
use App\Models\User;
use App\Services\Intelligence\DecisionIntelligenceService;
use App\Services\OwnerIntelligence\BehavioralIntelligenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class BehavioralAndDecisionIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_builds_behavioral_loops_classifies_habits_and_manages_user_controlled_experiments(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => 'read_write',
            'llm_access_key' => str_repeat('e', 64),
        ]);

        for ($d = 1; $d <= 15; $d++) {
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => 2026,
                'month' => 11,
                'day' => $d,
            ]);
            ModuleWork::query()->create([
                'journal_entry_id' => $entry->id,
                'worked' => 'yes',
                'work_load' => $d <= 6 ? 'heavy' : 'medium',
                'work_procrastinated' => $d <= 5 ? 'yes' : 'no',
            ]);
            ModuleSubstancesHabits::query()->create([
                'journal_entry_id' => $entry->id,
                'alcohol' => $d <= 4 ? 'moderate' : 'none',
            ]);
            // Workout active early (days 1-10), skipped late (days 11-15) -> interrupted
            ModulePhysicalActivity::query()->create([
                'journal_entry_id' => $entry->id,
                'has_done_physical_activity' => $d <= 9 ? 'yes' : 'no',
            ]);
        }

        $service = app(BehavioralIntelligenceService::class);
        $res = $service->analyze($journal, $user);

        $this->assertGreaterThanOrEqual(3, $res['loops']->count());
        $workoutHabit = collect($res['habits'])->firstWhere('key', 'workout');
        $this->assertSame('interrupted', $workoutHabit['status']);

        $exp = IntelligenceBehavioralExperiment::query()->where('journal_id', $journal->id)->firstOrFail();
        $this->assertSame('suggested', $exp->status);
        $adopted = $service->updateExperiment($exp, 'adopted');
        $this->assertSame('adopted', $adopted->status);
        $this->assertNotNull($adopted->started_at);

        // Web, Sanctum, LLM, MCP
        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.behavioral', ['slug' => $journal->slug], false))
            ->assertOk()
            ->assertSeeText('Behavioral Loops & Decision Intelligence');

        $key = $journal->llm_access_key;
        $this->getJson("/llm/{$key}/behavioral")->assertOk()->assertJsonPath('journal_id', $journal->id);
        $this->postJson("/llm/{$key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'get_behavioral_intelligence', 'arguments' => []],
        ])->assertOk()->assertJsonPath('result.isError', false);
    }

    #[Test]
    public function it_computes_decision_quality_and_flags_cognitive_bias_hypotheses(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => 'read',
            'llm_access_key' => str_repeat('f', 64),
        ]);

        $ds = app(DecisionIntelligenceService::class);
        $d1 = $ds->createDecision($journal, [
            'title' => 'Rush migration without backup test',
            'domain' => 'career',
            'decided_at' => now()->subDays(90)->toDateString(),
            'confidence' => 0.90,
            'alternatives' => ['Only do it now'],
            'expected_outcomes' => 'Zero downtime',
        ]);
        $ds->submitReview($d1, [
            'actual_outcome' => 'Took 6 hours of downtime',
            'outcome_score' => 3,
            'would_decide_again' => false,
        ]);

        $d2 = $ds->createDecision($journal, [
            'title' => 'Second rushed career bet',
            'domain' => 'career',
            'decided_at' => now()->subDays(60)->toDateString(),
            'confidence' => 0.85,
            'expected_outcomes' => 'Smooth rollout',
        ]);
        $ds->submitReview($d2, [
            'actual_outcome' => 'Missed deadline by 3 weeks',
            'outcome_score' => 4,
            'would_decide_again' => false,
        ]);

        $analysis = $ds->analyzeQualityAndBiases($journal);
        $this->assertSame(2, $analysis['reviewed_count']);
        $this->assertSame(0.0, $analysis['expectation_accuracy_pct']);
        $biasKeys = array_column($analysis['bias_hypotheses'], 'bias_key');
        $this->assertContains('overconfidence', $biasKeys);
        $this->assertContains('confirmation_bias', $biasKeys);
        $this->assertContains('sunk_cost_career', $biasKeys);

        $key = $journal->llm_access_key;
        $this->getJson("/llm/{$key}/decisions/analysis")->assertOk()->assertJsonPath('analysis.reviewed_count', 2);
    }
}
