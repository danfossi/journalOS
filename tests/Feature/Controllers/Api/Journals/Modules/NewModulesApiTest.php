<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Api\Journals\Modules;

use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class NewModulesApiTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_updates_hobbies_substances_and_people_tags_via_sanctum_api_and_llm_endpoints(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'phase2-llm-key-0000000000000000000000000000000000000000000000001',
        ]);
        JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 4,
            'day' => 5,
        ]);

        Sanctum::actingAs($user);

        $this->putJson("/api/journals/{$journal->id}/2026/4/5/hobbies", [
            'did_hobbies' => 'yes',
            'hobby_types' => ['music_instrument', 'motorsport'],
            'duration_minutes' => 75,
            'enjoyment' => 'high',
        ])->assertOk()
            ->assertJsonPath('data.attributes.modules.hobbies.hobby_types', ['music_instrument', 'motorsport'])
            ->assertJsonPath('data.attributes.modules.hobbies.duration_minutes', 75);

        $this->putJson("/api/journals/{$journal->id}/2026/4/5/substances-habits", [
            'alcohol' => 'none',
            'caffeine_cups' => 2,
            'nicotine' => 'no',
            'medications_supplements' => ['Vitamin D', 'Magnesium'],
            'drugs' => 'no',
        ])->assertOk()
            ->assertJsonPath('data.attributes.modules.substances_habits.caffeine_cups', 2)
            ->assertJsonPath('data.attributes.modules.substances_habits.medications_supplements', ['Vitamin D', 'Magnesium']);

        $this->putJson("/api/journals/{$journal->id}/2026/4/5/people-tags", [
            'people' => ['Marco', 'Giulia'],
            'tags' => ['pista', 'emergenza-server'],
        ])->assertOk()
            ->assertJsonPath('data.attributes.modules.people_tags.people', ['Giulia', 'Marco'])
            ->assertJsonPath('data.attributes.modules.people_tags.tags', ['emergenza-server', 'pista']);

        // Also test via LLM HTTP + MCP
        $llmResponse = $this->putJson("/llm/{$journal->llm_access_key}/2026/4/6", [
            'modules' => [
                'hobbies' => [
                    'did_hobbies' => 'yes',
                    'hobby_types' => ['tech_homelab'],
                    'duration_minutes' => 60,
                    'enjoyment' => 'high',
                ],
                'substances_habits' => [
                    'alcohol' => 'light',
                    'caffeine_cups' => 3,
                    'medications_supplements' => 'Magnesium, Omega-3',
                ],
                'people_tags' => [
                    'people' => ['Marco'],
                    'tags' => ['homelab', 'concerto'],
                ],
            ],
        ]);

        $llmResponse->assertOk()
            ->assertJsonPath('data.attributes.modules.hobbies.duration_minutes', 60)
            ->assertJsonPath('data.attributes.modules.substances_habits.caffeine_cups', 3)
            ->assertJsonPath('data.attributes.modules.people_tags.people', ['Marco'])
            ->assertJsonPath('data.attributes.modules.people_tags.tags', ['concerto', 'homelab']);

        $mcpResponse = $this->postJson("/llm/{$journal->llm_access_key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'update_module',
                'arguments' => [
                    'year' => 2026,
                    'month' => 4,
                    'day' => 6,
                    'module' => 'people-tags',
                    'data' => [
                        'add_people' => ['Andrea'],
                        'add_tags' => ['vacanza'],
                    ],
                ],
            ],
        ]);

        $mcpResponse->assertOk()
            ->assertJsonPath('result.isError', false);
    }
}
