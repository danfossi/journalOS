<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Journals;

use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\LifeEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class JournalTimelineControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function owner_can_view_timeline_record_events_and_query_via_llm_and_mcp(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $journal = Journal::factory()->create([
            'user_id' => $owner->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'timeline-llm-key',
        ]);

        // Record event via timeline UI
        $this->actingAs($owner)
            ->post(route('journal.timeline.events.store', ['slug' => $journal->slug]), [
                'name' => 'Concert at Forum Assago',
                'event_type' => 'concert',
                'event_date' => '2026-06-15',
                'temporal_precision' => 'day',
                'status' => 'actual',
                'people_csv' => 'Elena, Luca',
                'location' => 'Forum Assago',
                'source_type' => 'email',
                'source_identifier' => 'order-882',
                'evidence_excerpt' => '2 seats confirmed',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('life_events', [
            'journal_id' => $journal->id,
            'name' => 'Concert at Forum Assago',
        ]);

        // View timeline UI
        $this->actingAs($owner)
            ->get(route('journal.timeline.index', [
                'slug' => $journal->slug,
                'horizon' => 'month',
                'anchor' => '2026-06-15',
            ]))
            ->assertOk()
            ->assertSee('Concert at Forum Assago')
            ->assertSee('Elena')
            ->assertSee('Forum Assago');

        // Cross-user authorization check
        $this->actingAs($other)
            ->get(route('journal.timeline.index', ['slug' => $journal->slug]))
            ->assertNotFound();

        // LLM HTTP Timeline endpoint (JSON + Markdown)
        $this->getJson('/llm/timeline-llm-key/timeline?horizon=month&anchor=2026-06-15')
            ->assertOk()
            ->assertJsonPath('structured_event_count', 1)
            ->assertJsonPath('items.0.title', 'Concert at Forum Assago');

        $this->get('/llm/timeline-llm-key/timeline?horizon=month&anchor=2026-06-15&format=markdown')
            ->assertOk()
            ->assertSee('Concert at Forum Assago');

        // MCP get_timeline read tool
        $mcpResp = $this->postJson('/llm/timeline-llm-key/mcp', [
            'jsonrpc' => '2.0',
            'id' => 7,
            'method' => 'tools/call',
            'params' => [
                'name' => 'get_timeline',
                'arguments' => [
                    'horizon' => 'month',
                    'anchor' => '2026-06-15',
                ],
            ],
        ]);
        $mcpResp->assertOk()->assertJsonPath('result.isError', false);
        $this->assertStringContainsString('Concert at Forum Assago', (string) $mcpResp->json('result.content.0.text'));

        // Verify merging two events via timeline controller
        $ev1 = LifeEvent::query()->where('journal_id', $journal->id)->firstOrFail();
        $ev2 = LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'event_type' => 'concert',
            'name' => 'Assago Concert Duplicate',
            'event_date' => '2026-06-15',
            'temporal_precision' => 'day',
            'status' => 'reported',
            'inference_level' => 'extracted',
            'verification_status' => 'unverified',
        ]);

        $this->actingAs($owner)
            ->post(route('journal.timeline.events.merge', ['slug' => $journal->slug]), [
                'target_event_id' => $ev1->id,
                'duplicate_event_id' => $ev2->id,
            ])
            ->assertRedirect();

        $this->assertSame($ev1->id, $ev2->fresh()?->merged_into_event_id);
    }
}
