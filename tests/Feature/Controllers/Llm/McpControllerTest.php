<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Llm;

use App\Enums\LlmAccessAction;
use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\Layout;
use App\Models\LayoutModule;
use App\Models\ModuleMood;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class McpControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_handles_initialize_notification_ping_and_http_methods(): void
    {
        $journal = Journal::factory()->create([
            'name' => 'Personal',
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'mcp-key-123',
        ]);

        $initResponse = $this->postJson('/llm/mcp-key-123/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => [],
                'clientInfo' => ['name' => 'TestClient', 'version' => '1.0.0'],
            ],
        ]);

        $initResponse->assertOk();
        $initResponse->assertHeader('MCP-Protocol-Version', '2025-06-18');
        $initResponse->assertJsonPath('jsonrpc', '2.0');
        $initResponse->assertJsonPath('id', 1);
        $initResponse->assertJsonPath('result.protocolVersion', '2025-06-18');
        $initResponse->assertJsonPath('result.serverInfo.name', 'JournalOS');

        $notifResponse = $this->postJson('/llm/mcp-key-123/mcp', [
            'jsonrpc' => '2.0',
            'method' => 'notifications/initialized',
        ]);
        $notifResponse->assertStatus(202);

        $pingResponse = $this->postJson('/llm/mcp-key-123/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'ping',
        ]);
        $pingResponse->assertOk();
        $pingResponse->assertJsonPath('id', 2);

        $getResponse = $this->get('/llm/' . $journal->llm_access_key . '/mcp');
        $getResponse->assertStatus(405);

        $deleteResponse = $this->delete('/llm/' . $journal->llm_access_key . '/mcp');
        $deleteResponse->assertNoContent();
    }

    #[Test]
    public function it_lists_only_read_tools_and_blocks_write_calls_in_read_only_mode(): void
    {
        $journal = Journal::factory()->create([
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'mcp-read-key',
        ]);

        $listResponse = $this->postJson('/llm/' . $journal->llm_access_key . '/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
            'params' => [],
        ]);

        $listResponse->assertOk();
        $toolNames = collect($listResponse->json('result.tools'))->pluck('name')->all();
        $this->assertSame([
            'get_journal_schema',
            'get_entry',
            'get_entries',
            'search_entries',
            'get_stats',
            'get_assertions',
            'get_events',
            'get_entities',
            'get_timeline',
            'get_goals',
            'ask_life_intelligence',
            'list_reports',
            'get_knowledge_graph',
            'get_life_impacts',
            'get_decisions',
            'get_media',
            'get_raw_evidence',
            'list_attachments',
            'get_finance_summary',
            'search_ai_memory',
            'get_life_insights',
            'run_life_simulation',
            'get_pending_raw_evidence',
            'get_people_intelligence',
            'get_owner_intelligence',
            'get_data_quality',
            'get_life_patterns',
            'get_personal_evolution',
            'get_predictions',
            'get_behavioral_intelligence',
            'get_decision_analysis',
            'list_scenarios',
            'compare_scenarios',
            'get_self_analysis',
            'get_ml_status',
            'list_ml_models',
            'get_ml_predictions',
            'get_ml_analytics_overlay',
            'get_recommendations',
        ], $toolNames);

        $writeResponse = $this->postJson('/llm/' . $journal->llm_access_key . '/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'update_notes',
                'arguments' => [
                    'year' => 2026,
                    'month' => 1,
                    'day' => 27,
                    'notes' => 'Should be blocked.',
                ],
            ],
        ]);

        $writeResponse->assertOk();
        $writeResponse->assertJsonPath('result.isError', true);
        $this->assertStringContainsString(
            'LLM write access is not enabled',
            (string) $writeResponse->json('result.content.0.text'),
        );
    }

    #[Test]
    public function it_lists_and_executes_read_and_write_tools_in_read_write_mode(): void
    {
        $journal = Journal::factory()->create([
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'mcp-write-key',
        ]);

        $layout = Layout::factory()->create([
            'journal_id' => $journal->id,
            'is_active' => true,
            'columns_count' => 1,
        ]);

        LayoutModule::factory()->create([
            'layout_id' => $layout->id,
            'module_key' => 'mood',
            'column_number' => 1,
            'position' => 1,
        ]);

        LayoutModule::factory()->create([
            'layout_id' => $layout->id,
            'module_key' => 'sleep',
            'column_number' => 1,
            'position' => 2,
        ]);

        $listResponse = $this->postJson('/llm/mcp-write-key/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
            'params' => [],
        ]);

        $listResponse->assertOk();
        $toolNames = collect($listResponse->json('result.tools'))->pluck('name')->all();
        $this->assertContains('update_entry', $toolNames);
        $this->assertContains('update_notes', $toolNames);
        $this->assertContains('update_module', $toolNames);
        $this->assertContains('manage_reading_books', $toolNames);

        $updateResponse = $this->postJson('/llm/mcp-write-key/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'update_entry',
                'arguments' => [
                    'year' => 2026,
                    'month' => 1,
                    'day' => 27,
                    'notes' => 'Written by MCP.',
                    'modules' => [
                        'mood' => ['mood' => 'great'],
                        'sleep' => ['bedtime' => '23:00', 'wake_up_time' => '07:00'],
                    ],
                ],
            ],
        ]);

        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('result.isError', false);
        $text = (string) $updateResponse->json('result.content.0.text');
        $this->assertStringContainsString('Written by MCP.', $text);
        $this->assertStringContainsString('Mood: great', $text);
        $this->assertStringContainsString('Bedtime: 23:00', $text);

        $this->assertDatabaseHas('journal_llm_access_logs', [
            'journal_id' => $journal->id,
            'action' => LlmAccessAction::WRITE->value,
            'requested_year' => 2026,
            'requested_month' => 1,
            'requested_day' => 27,
        ]);

        $readResponse = $this->postJson('/llm/mcp-write-key/mcp', [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'get_entry',
                'arguments' => [
                    'year' => 2026,
                    'month' => 1,
                    'day' => 27,
                ],
            ],
        ]);

        $readResponse->assertOk();
        $readResponse->assertJsonPath('result.isError', false);
        $this->assertStringContainsString('Written by MCP.', (string) $readResponse->json('result.content.0.text'));

        $this->assertDatabaseHas('journal_llm_access_logs', [
            'journal_id' => $journal->id,
            'action' => LlmAccessAction::READ->value,
            'requested_year' => 2026,
            'requested_month' => 1,
            'requested_day' => 27,
        ]);
    }

    #[Test]
    public function it_returns_tool_error_on_validation_failure_or_unknown_method(): void
    {
        $journal = Journal::factory()->create([
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'mcp-write-key',
        ]);

        $invalidModule = $this->postJson('/llm/' . $journal->llm_access_key . '/mcp', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => [
                'name' => 'update_module',
                'arguments' => [
                    'year' => 2026,
                    'month' => 1,
                    'day' => 27,
                    'module' => 'mood',
                    'data' => ['mood' => 'not-valid'],
                ],
            ],
        ]);

        $invalidModule->assertOk();
        $invalidModule->assertJsonPath('result.isError', true);
        $this->assertStringContainsString('Validation failed:', (string) $invalidModule->json('result.content.0.text'));

        $unknownMethod = $this->postJson('/llm/' . $journal->llm_access_key . '/mcp', [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'nonexistent/method',
        ]);

        $unknownMethod->assertOk();
        $unknownMethod->assertJsonPath('error.code', -32601);
    }

    #[Test]
    public function it_returns_not_found_for_disabled_journal(): void
    {
        $journal = Journal::factory()->create([
            'has_llm_access' => false,
            'llm_access_mode' => LlmAccessMode::NONE,
            'llm_access_key' => 'disabled-key',
        ]);

        $response = $this->postJson('/llm/' . $journal->llm_access_key . '/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'ping',
        ]);

        $response->assertNotFound();
    }

    #[Test]
    public function it_can_reset_module_via_mcp(): void
    {
        $journal = Journal::factory()->create([
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'mcp-reset-key',
        ]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 1,
            'day' => 27,
        ]);

        ModuleMood::factory()->create([
            'journal_entry_id' => $entry->id,
            'mood' => 'good',
        ]);

        $response = $this->postJson('/llm/mcp-reset-key/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'reset_module',
                'arguments' => [
                    'year' => 2026,
                    'month' => 1,
                    'day' => 27,
                    'module' => 'mood',
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('result.isError', false);
        $this->assertDatabaseMissing('module_mood', [
            'journal_entry_id' => $entry->id,
        ]);
    }
}
