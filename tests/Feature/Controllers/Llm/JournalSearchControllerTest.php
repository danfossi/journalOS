<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Llm;

use App\Actions\LogNotes;
use App\Actions\LogPeopleTags;
use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleMood;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class JournalSearchControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_searches_entries_via_llm_http_json_markdown_and_mcp(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'search-llm-key-0000000000000000000000000000000000000000000000001',
        ]);
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2025,
            'month' => 8,
            'day' => 20,
        ]);

        new LogNotes($user, $entry, 'Vacanza indimenticabile in Sardegna con Giulia.')->execute();
        ModuleMood::factory()->create(['journal_entry_id' => $entry->id, 'mood' => 'great']);
        new LogPeopleTags($user, $entry, people: ['Giulia'], tags: ['vacanza'])->execute();

        // JSON response
        $json = $this->getJson("/llm/{$journal->llm_access_key}/search?q=Sardegna&mood=great&tags=vacanza");
        $json->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('results.0.date', '2025-08-20');

        // Markdown response
        $md = $this->get("/llm/{$journal->llm_access_key}/search?q=Sardegna&format=markdown");
        $md->assertOk();
        $md->assertSee('2025-08-20', false);
        $md->assertSee('#vacanza', false);

        // MCP search_entries tool works in read-only mode
        $mcp = $this->postJson("/llm/{$journal->llm_access_key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => [
                'name' => 'search_entries',
                'arguments' => [
                    'query' => 'Sardegna',
                    'people' => ['Giulia'],
                    'tags' => ['vacanza'],
                ],
            ],
        ]);

        $mcp->assertOk()
            ->assertJsonPath('result.isError', false);
        $this->assertStringContainsString('2025-08-20', (string) $mcp->json('result.content.0.text'));
    }
}
