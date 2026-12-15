<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Llm;

use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\Layout;
use App\Models\LayoutModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class JournalSchemaControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_returns_markdown_schema_for_read_only_journal(): void
    {
        $journal = Journal::factory()->create([
            'name' => 'Daily Log',
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'read-key-123',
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

        $response = $this->get('/llm/read-key-123');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');
        $response->assertSee('JournalOS LLM Interface — Daily Log');
        $response->assertSee('Access mode: `read`');
        $response->assertSee('Can write: No');
        $response->assertSee('## Reading Data (HTTP)');
        $response->assertSee('## MCP (Streamable HTTP JSON-RPC 2.0)');
        $response->assertSee('Write tools are disabled in `read` mode.');
        $response->assertDontSee('## Writable Modules');
    }

    #[Test]
    public function it_returns_markdown_schema_with_write_examples_for_read_write_journal(): void
    {
        $journal = Journal::factory()->create([
            'name' => 'Daily Log',
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'write-key-123',
        ]);

        $response = $this->get('/llm/write-key-123');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');
        $response->assertSee('## Writing Data (HTTP)');
        $response->assertSee('## Writable Modules & Allowed Values', escape: false);
        $response->assertSee('update_entry');
        $response->assertSee('manage_reading_books');
    }

    #[Test]
    public function it_returns_json_schema_with_write_endpoints_for_read_write_journal(): void
    {
        $journal = Journal::factory()->create([
            'name' => 'Daily Log',
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'write-key-123',
        ]);

        $response = $this->getJson('/llm/write-key-123');

        $response->assertOk();
        $response->assertJsonPath('data.journal.access_mode', 'read_write');
        $response->assertJsonPath('data.journal.can_write', true);
        $response->assertJsonStructure([
            'data' => [
                'journal',
                'endpoints' => [
                    'schema',
                    'read_day',
                    'mcp',
                    'write_day',
                    'write_notes',
                    'write_module',
                ],
                'modules' => [
                    'sleep',
                    'mood',
                    'reading',
                ],
            ],
        ]);
    }

    #[Test]
    public function it_returns_not_found_for_invalid_key(): void
    {
        $response = $this->get('/llm/invalid-key');

        $response->assertNotFound();
    }
}
