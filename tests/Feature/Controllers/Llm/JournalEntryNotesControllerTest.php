<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Llm;

use App\Enums\LlmAccessAction;
use App\Enums\LlmAccessMode;
use App\Models\Journal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class JournalEntryNotesControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_writes_appends_and_resets_notes(): void
    {
        $journal = Journal::factory()->create([
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'notes-key-123',
        ]);

        $createResponse = $this->putJson('/llm/notes-key-123/2026/1/27/notes', [
            'notes' => 'Morning reflection.',
        ]);

        $createResponse->assertOk();
        $this->assertStringContainsString('Morning reflection.', (string) $createResponse->json('markdown'));

        $appendResponse = $this->postJson('/llm/notes-key-123/2026/1/27/notes', [
            'notes' => 'Evening recap.',
            'append' => true,
        ]);

        $appendResponse->assertOk();
        $markdown = (string) $appendResponse->json('markdown');
        $this->assertStringContainsString('Morning reflection.', $markdown);
        $this->assertStringContainsString('Evening recap.', $markdown);

        $deleteResponse = $this->deleteJson('/llm/notes-key-123/2026/1/27/notes');

        $deleteResponse->assertOk();
        $this->assertNull($deleteResponse->json('data.attributes.notes'));

        $this->assertDatabaseHas('journal_llm_access_logs', [
            'journal_id' => $journal->id,
            'action' => LlmAccessAction::WRITE->value,
            'requested_year' => 2026,
            'requested_month' => 1,
            'requested_day' => 27,
        ]);
    }

    #[Test]
    public function it_forbids_notes_update_when_read_only(): void
    {
        $journal = Journal::factory()->create([
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'read-only-key',
        ]);

        $response = $this->putJson('/llm/' . $journal->llm_access_key . '/2026/1/27/notes', [
            'notes' => 'Blocked.',
        ]);

        $response->assertForbidden();
    }
}
