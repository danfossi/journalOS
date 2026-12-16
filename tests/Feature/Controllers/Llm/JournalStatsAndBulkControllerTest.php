<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\Llm;

use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleMood;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class JournalStatsAndBulkControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_exposes_stats_via_llm_http_and_mcp_and_bulk_write_endpoint(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'stats-bulk-key-0000000000000000000000000000000000000000000000001',
        ]);

        // Bulk import 3 days
        $bulkResponse = $this->postJson("/llm/{$journal->llm_access_key}/bulk", [
            'entries' => [
                [
                    'date' => '2026-03-01',
                    'notes' => 'Day 1 bulk import.',
                    'modules' => [
                        'mood' => ['mood' => 'great'],
                        'energy' => ['energy' => 'high'],
                        'physical_activity' => ['has_done_physical_activity' => 'yes', 'activity_types' => ['weights'], 'duration_minutes' => 60],
                    ],
                ],
                [
                    'date' => '2026-03-02',
                    'notes' => 'Day 2 bulk import.',
                    'modules' => [
                        'mood' => ['mood' => 'good'],
                        'energy' => ['energy' => 'high'],
                        'physical_activity' => ['has_done_physical_activity' => 'yes', 'activity_types' => ['running'], 'duration_minutes' => 45],
                    ],
                ],
                [
                    'date' => '2026-03-03',
                    'modules' => [
                        'mood' => ['mood' => 'okay'],
                        'physical_activity' => ['has_done_physical_activity' => 'no'],
                    ],
                ],
            ],
        ]);

        $bulkResponse->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonPath('succeeded', 3)
            ->assertJsonPath('failed', 0);

        $this->assertSame(3, JournalEntry::query()->where('journal_id', $journal->id)->count());

        // GET /llm/{key}/stats (JSON)
        $statsJson = $this->getJson("/llm/{$journal->llm_access_key}/stats?from=2026-03-01&to=2026-03-31");
        $statsJson->assertOk()
            ->assertJsonPath('summary.entries_count', 3)
            ->assertJsonPath('summary.workout_days', 2)
            ->assertJsonPath('streaks.workout.best', 2);

        // GET /llm/{key}/stats (Markdown)
        $statsMd = $this->get("/llm/{$journal->llm_access_key}/stats?from=2026-03-01&to=2026-03-31&format=markdown");
        $statsMd->assertOk();
        $statsMd->assertSee('## Key Metrics', false);
        $statsMd->assertSee('## Streaks & Records', false);

        // MCP get_stats tool
        $mcpStats = $this->postJson("/llm/{$journal->llm_access_key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 20,
            'method' => 'tools/call',
            'params' => [
                'name' => 'get_stats',
                'arguments' => [
                    'from' => '2026-03-01',
                    'to' => '2026-03-31',
                ],
            ],
        ]);

        $mcpStats->assertOk()
            ->assertJsonPath('result.isError', false);
        $this->assertStringContainsString('Workouts: 2 days', (string) $mcpStats->json('result.content.0.text'));

        // Read-only journal cannot call /bulk
        $roJournal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'ro-bulk-key-0000000000000000000000000000000000000000000000000001',
        ]);
        ModuleMood::factory()->create([
            'journal_entry_id' => JournalEntry::factory()->create([
                'journal_id' => $roJournal->id,
                'year' => 2026,
                'month' => 3,
                'day' => 1,
            ])->id,
            'mood' => 'good',
        ]);

        $this->postJson("/llm/{$roJournal->llm_access_key}/bulk", [
            'entries' => [['date' => '2026-03-01', 'notes' => 'blocked']],
        ])->assertForbidden();

        $this->getJson("/llm/{$roJournal->llm_access_key}/stats")->assertOk();
    }
}
