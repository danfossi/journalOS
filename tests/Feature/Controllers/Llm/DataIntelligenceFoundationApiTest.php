<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Llm;

use App\Actions\Intelligence\StoreJournalAttachment;
use App\Enums\LlmAccessMode;
use App\Models\DataAssertion;
use App\Models\Journal;
use App\Models\LifeEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DataIntelligenceFoundationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_persists_provenance_assertions_and_events_through_existing_llm_pipeline_and_mcp(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'phase5-llm-key-0000000000000000000000000000000000000000000000001',
        ]);

        // Existing PUT /llm/{key}/{y}/{m}/{d} seamlessly accepts provenance + assertions + events
        $resp = $this->putJson("/llm/{$journal->llm_access_key}/2026/5/20", [
            'notes' => 'Track day at Monza with Marco.',
            'modules' => [
                'mood' => ['mood' => 'great'],
                'physical_activity' => ['has_done_physical_activity' => 'yes', 'activity_types' => ['motorsport'], 'duration_minutes' => 120],
            ],
            'provenance' => [
                'source_type' => 'whatsapp',
                'source_identifier' => 'wa-monza-2026-05-20',
                'source_timestamp' => '2026-05-20T18:30:00Z',
                'inference_level' => 'extracted',
                'confidence' => 0.92,
                'excerpt' => 'Giornata pazzesca a Monza!',
            ],
            'assertions' => [
                [
                    'domain' => 'personal',
                    'attribute_key' => 'current_project',
                    'value' => 'JournalOS Personal Intelligence',
                    'inference_level' => 'extracted',
                    'confidence' => 0.95,
                ],
            ],
            'events' => [
                [
                    'event_type' => 'motorsport',
                    'name' => 'Monza Track Day',
                    'duration_minutes' => 120,
                    'status' => 'actual',
                    'people' => ['Marco'],
                    'locations' => ['Autodromo Nazionale Monza'],
                ],
            ],
        ]);

        $resp->assertOk();
        $this->assertGreaterThanOrEqual(3, DataAssertion::query()->where('journal_id', $journal->id)->count());
        $this->assertSame(1, LifeEvent::query()->where('journal_id', $journal->id)->count());

        // Read back via LLM HTTP endpoints
        $this->getJson("/llm/{$journal->llm_access_key}/assertions")->assertOk();
        $this->getJson("/llm/{$journal->llm_access_key}/events")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/llm/{$journal->llm_access_key}/entities")->assertOk();

        // MCP record_event & get_events
        $mcp = $this->postJson("/llm/{$journal->llm_access_key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 51,
            'method' => 'tools/call',
            'params' => [
                'name' => 'get_events',
                'arguments' => ['from' => '2026-05-01', 'to' => '2026-05-31'],
            ],
        ]);
        $mcp->assertOk()->assertJsonPath('result.isError', false);
        $this->assertStringContainsString('Monza Track Day', (string) $mcp->json('result.content.0.text'));
    }

    #[Test]
    public function it_enforces_journal_authorization_on_private_attachments(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $owner->id]);

        $att = new StoreJournalAttachment($journal, 'secret-photo-bytes', 'private.jpg', 'image/jpeg')->execute();

        $this->actingAs($owner)
            ->get("/journals/{$journal->slug}/attachments/{$att->id}")
            ->assertOk();

        $this->actingAs($other)
            ->get("/journals/{$journal->slug}/attachments/{$att->id}")
            ->assertNotFound();
    }
}
