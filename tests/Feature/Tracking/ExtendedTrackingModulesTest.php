<?php

declare(strict_types=1);

namespace Tests\Feature\Tracking;

use App\Enums\LlmAccessMode;
use App\Models\Goal;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ExtendedTrackingModulesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_tracks_all_phase7_domains_and_enforces_epistemic_guardrails(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $journal = Journal::factory()->create([
            'user_id' => $owner->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'phase7-key-001',
            'can_edit_past' => true,
        ]);

        // 1. Extended existing modules (work, meals, health) through existing LLM entry pipeline
        $this->putJson('/llm/phase7-key-001/2026/4/10', [
            'modules' => [
                'work' => [
                    'worked' => 'yes',
                    'work_mode' => 'remote',
                    'work_load' => 'medium',
                    'focus_minutes' => 240,
                    'meetings_count' => 3,
                    'tasks_completed' => 7,
                    'overtime_minutes' => 30,
                    'project_progress' => 'Completed API milestone',
                ],
                'meals' => [
                    'meal_presence' => ['breakfast', 'lunch', 'dinner'],
                    'water_intake_ml' => 2200,
                    'total_calories' => 2150,
                    'protein_g' => 145,
                    'measurement_kind' => 'estimated',
                ],
                'health' => [
                    'health' => 'good',
                    'subjective_fatigue' => 'mild',
                    'reported_symptoms' => ['mild headache'],
                ],
            ],
        ])->assertOk();

        // 2. Quantitative Health Metric (HRV)
        $this->postJson('/llm/phase7-key-001/tracking/health-metrics', [
            'metric_type' => 'hrv',
            'value' => 64.5,
            'unit' => 'ms',
            'date' => '2026-04-10',
            'device' => 'Garmin Fenix 7',
            'methodology' => 'overnight_rmssd',
            'measurement_kind' => 'measured',
            'source' => [
                'source_type' => 'wearable',
                'source_identifier' => 'garmin-hrv-20260410',
            ],
        ])->assertCreated()
            ->assertJsonPath('health_metric.metric_type', 'hrv')
            ->assertJsonPath('health_metric.measurement_kind', 'measured');

        // 3. Nutrition item from photo is ALWAYS labeled estimated even if caller passes measured
        $this->postJson('/llm/phase7-key-001/tracking/nutrition', [
            'food_name' => 'Grilled Salmon & Rice Bowl',
            'meal_type' => 'lunch',
            'date' => '2026-04-10',
            'calories' => 680,
            'protein_g' => 46,
            'measurement_kind' => 'measured',
            'estimation_source' => 'photo',
        ])->assertCreated()
            ->assertJsonPath('nutrition_item.measurement_kind', 'estimated');

        // 4. Social interaction distinguishes in-person vs digital & links canonical entity
        $this->postJson('/llm/phase7-key-001/tracking/social-interactions', [
            'person_name' => 'Giulia',
            'interaction_type' => 'meal',
            'channel' => 'in_person',
            'date' => '2026-04-10',
            'duration_minutes' => 90,
            'shared_activity' => 'Lunch in Brera',
        ])->assertCreated()
            ->assertJsonPath('social_interaction.is_in_person', true);

        $this->postJson('/llm/phase7-key-001/tracking/social-interactions', [
            'person_name' => 'Giulia',
            'interaction_type' => 'message',
            'channel' => 'whatsapp',
            'date' => '2026-04-10',
        ])->assertCreated()
            ->assertJsonPath('social_interaction.is_in_person', false);

        // 5. Financial transaction guardrail: speculative WhatsApp/inferred CANNOT be confirmed
        $this->postJson('/llm/phase7-key-001/tracking/finance/transactions', [
            'transaction_type' => 'expense',
            'amount' => 120.00,
            'category' => 'dining',
            'transaction_status' => 'confirmed',
            'inference_level' => 'inferred',
            'source' => [
                'source_type' => 'whatsapp',
                'source_identifier' => 'wa-chat-99',
            ],
        ])->assertStatus(422);

        // Bank-backed transaction CAN be confirmed
        $this->postJson('/llm/phase7-key-001/tracking/finance/transactions', [
            'transaction_type' => 'expense',
            'amount' => 42.50,
            'currency' => 'EUR',
            'category' => 'groceries',
            'merchant' => 'Esselunga',
            'transaction_status' => 'confirmed',
            'inference_level' => 'extracted',
            'date' => '2026-04-10',
            'source' => [
                'source_type' => 'bank',
                'source_identifier' => 'tx-20260410-esselunga',
            ],
        ])->assertCreated()
            ->assertJsonPath('transaction.transaction_status', 'confirmed');

        // 6. Digital activity guardrail: inferred screen time rejected; observed accepted
        $this->postJson('/llm/phase7-key-001/tracking/digital-activity', [
            'date' => '2026-04-10',
            'screen_time_minutes' => 180,
            'inference_level' => 'inferred',
        ])->assertStatus(422);

        $this->postJson('/llm/phase7-key-001/tracking/digital-activity', [
            'date' => '2026-04-10',
            'screen_time_minutes' => 145,
            'desktop_minutes' => 360,
            'gaming_minutes' => 40,
            'inference_level' => 'observed',
        ])->assertCreated()
            ->assertJsonPath('digital_activity.screen_time_minutes', 145);

        // 7. Goals UI + progress auto-completion + cross-user isolation + MCP get_goals
        $this->actingAs($owner)
            ->post(route('journal.goals.store', ['slug' => $journal->slug]), [
                'title' => 'Run 100km in April',
                'category' => 'fitness',
                'target_value' => 100,
                'current_value' => 0,
                'unit' => 'km',
                'linked_module' => 'physical_activity',
                'milestones_text' => "Reach 50km\nComplete 100km",
            ])
            ->assertRedirect();

        $goal = Goal::query()->where('journal_id', $journal->id)->firstOrFail();

        $this->actingAs($owner)
            ->post(route('journal.goals.progress.store', ['slug' => $journal->slug, 'goal' => $goal->id]), [
                'value' => 100,
                'recorded_date' => '2026-04-28',
                'note' => 'Final long run!',
            ])
            ->assertRedirect();

        $goal->refresh();
        $this->assertSame('completed', $goal->status);
        $this->assertSame(100.0, $goal->progressPercent());

        $this->actingAs($owner)
            ->get(route('journal.goals.index', ['slug' => $journal->slug]))
            ->assertOk()
            ->assertSee('Run 100km in April');

        $this->actingAs($other)
            ->get(route('journal.goals.index', ['slug' => $journal->slug]))
            ->assertNotFound();

        // MCP get_goals
        $mcp = $this->postJson('/llm/phase7-key-001/mcp', [
            'jsonrpc' => '2.0',
            'id' => 9,
            'method' => 'tools/call',
            'params' => [
                'name' => 'get_goals',
                'arguments' => [],
            ],
        ]);
        $mcp->assertOk()->assertJsonPath('result.isError', false);
        $this->assertStringContainsString('Run 100km in April', (string) $mcp->json('result.content.0.text'));
    }
}
