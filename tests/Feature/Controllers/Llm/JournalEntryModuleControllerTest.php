<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Llm;

use App\Enums\LlmAccessAction;
use App\Enums\LlmAccessMode;
use App\Models\Journal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class JournalEntryModuleControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_updates_and_resets_a_single_module_including_kebab_case_key(): void
    {
        $journal = Journal::factory()->create([
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'module-key-123',
        ]);

        $updateResponse = $this->putJson('/llm/module-key-123/2026/1/27/modules/day-type', [
            'day_type' => 'workday',
        ]);

        $updateResponse->assertOk();
        $updateResponse->assertJsonPath('data.attributes.modules.day_type.day_type', 'workday');

        $readingResponse = $this->postJson('/llm/module-key-123/2026/1/27/modules/reading', [
            'did_read_today' => 'yes',
            'reading_amount' => 'one solid session',
            'add_books' => [
                ['name' => 'The Pragmatic Programmer', 'status' => 'started'],
            ],
        ]);

        $readingResponse->assertOk();
        $readingResponse->assertJsonPath('data.attributes.modules.reading.did_read_today', 'yes');
        $readingResponse->assertJsonPath('data.attributes.modules.reading.books.0.name', 'The Pragmatic Programmer');

        $deleteResponse = $this->deleteJson('/llm/module-key-123/2026/1/27/modules/day-type');

        $deleteResponse->assertOk();
        $deleteResponse->assertJsonPath('data.attributes.modules.day_type.day_type', null);

        $this->assertDatabaseHas('journal_llm_access_logs', [
            'journal_id' => $journal->id,
            'action' => LlmAccessAction::WRITE->value,
            'requested_year' => 2026,
            'requested_month' => 1,
            'requested_day' => 27,
        ]);
    }

    #[Test]
    public function it_returns_not_found_for_unknown_module(): void
    {
        $journal = Journal::factory()->create([
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'module-key-123',
        ]);

        $response = $this->putJson('/llm/' . $journal->llm_access_key . '/2026/1/27/modules/nonexistent', [
            'value' => 'test',
        ]);

        $response->assertNotFound();
    }

    #[Test]
    public function it_forbids_module_update_when_read_only(): void
    {
        $journal = Journal::factory()->create([
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'read-only-key',
        ]);

        $response = $this->putJson('/llm/' . $journal->llm_access_key . '/2026/1/27/modules/mood', [
            'mood' => 'good',
        ]);

        $response->assertForbidden();
    }
}
