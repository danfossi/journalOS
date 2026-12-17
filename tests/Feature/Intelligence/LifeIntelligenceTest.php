<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Actions\Tracking\ManageGoal;
use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleEnergy;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSleep;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LifeIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_answers_natural_language_questions_via_ui_http_and_mcp_with_traceable_evidence(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $journal = Journal::factory()->create([
            'user_id' => $owner->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'life-intel-key',
        ]);

        // Seed 10 days with workouts + sleep -> good/great mood
        $start = Date::create(2026, 2, 1);
        for ($i = 0; $i < 10; $i++) {
            $d = $start->copy()->addDays($i);
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $d->year,
                'month' => $d->month,
                'day' => $d->day,
            ]);
            ModuleMood::factory()->create(['journal_entry_id' => $entry->id, 'mood' => $i < 6 ? 'great' : 'okay']);
            ModuleEnergy::factory()->create(['journal_entry_id' => $entry->id, 'energy' => $i < 6 ? 'high' : 'normal']);
            ModuleSleep::factory()->create(['journal_entry_id' => $entry->id, 'sleep_duration_in_minutes' => $i < 6 ? '480' : '360']);
            ModulePhysicalActivity::factory()->create([
                'journal_entry_id' => $entry->id,
                'has_done_physical_activity' => $i < 6 ? 'yes' : 'no',
                'activity_type' => $i < 6 ? 'running' : null,
                'activity_types' => $i < 6 ? ['running'] : null,
            ]);
        }

        // Seed an active neglected goal
        ManageGoal::create($journal, [
            'title' => 'Learn Rust',
            'category' => 'learning',
            'target_value' => 40,
            'unit' => 'hours',
        ]);

        // 1. Web UI
        $this->actingAs($owner)
            ->get(route('journal.intelligence.index', [
                'slug' => $journal->slug,
                'q' => 'Which goals are receiving insufficient attention?',
            ]))
            ->assertOk()
            ->assertSee('Learn Rust')
            ->assertSee('Limitations');

        // Cross-user isolation
        $this->actingAs($other)
            ->get(route('journal.intelligence.index', ['slug' => $journal->slug]))
            ->assertNotFound();

        // 2. LLM HTTP endpoint (JSON + Markdown) — works even in READ-ONLY mode!
        $this->postJson('/llm/life-intel-key/intelligence', [
            'question' => 'What patterns precede my best days?',
        ])
            ->assertOk()
            ->assertJsonPath('intent', 'best_days_patterns')
            ->assertJsonPath('sample_size', 10)
            ->assertJsonStructure([
                'question',
                'intent',
                'date_range',
                'sample_size',
                'evidence_quality',
                'answer_summary',
                'observed_patterns',
                'hypotheses',
                'supporting_observations',
                'source_references',
                'deterministic_metrics',
                'limitations',
            ]);

        $this->post('/llm/life-intel-key/intelligence', [
            'question' => 'Which goals are receiving insufficient attention?',
            'format' => 'markdown',
        ])
            ->assertOk()
            ->assertSee('Learn Rust');

        // 3. MCP ask_life_intelligence read tool
        $mcp = $this->postJson('/llm/life-intel-key/mcp', [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'tools/call',
            'params' => [
                'name' => 'ask_life_intelligence',
                'arguments' => [
                    'question' => 'Which activities are associated with higher energy?',
                ],
            ],
        ]);
        $mcp->assertOk()->assertJsonPath('result.isError', false);
        $this->assertStringContainsString('high_energy_activities', (string) $mcp->json('result.content.0.text'));
    }
}
