<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleEnergy;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleWork;
use App\Models\OwnerIntelligencePattern;
use App\Models\User;
use App\Services\OwnerIntelligence\LifePatternDiscoveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LifePatternDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_withholds_patterns_when_sample_size_is_insufficient(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        for ($d = 1; $d <= 6; $d++) {
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => 2026,
                'month' => 11,
                'day' => $d,
            ]);
            ModuleWork::query()->create(['journal_entry_id' => $entry->id, 'worked' => 'yes', 'work_load' => 'heavy']);
            ModuleEnergy::query()->create(['journal_entry_id' => $entry->id, 'energy' => 'low']);
        }

        $res = app(LifePatternDiscoveryService::class)->discover($journal, $user);
        $this->assertSame(6, $res['sample_days']);
        $this->assertSame(0, $res['discovered_count']);
        $this->assertCount(0, $res['patterns']);
    }

    #[Test]
    public function it_discovers_lagged_sequences_tracks_contradictions_and_preserves_lifecycle_status(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => 'read_write',
            'llm_access_key' => str_repeat('b', 64),
        ]);

        // Build 24 days: heavy work on odd days -> low energy on even days (with 1 contradiction)
        for ($d = 1; $d <= 24; $d++) {
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => 2026,
                'month' => 10,
                'day' => $d,
            ]);

            $isOdd = ($d % 2) === 1;
            ModuleWork::query()->create([
                'journal_entry_id' => $entry->id,
                'worked' => 'yes',
                'work_load' => $isOdd ? 'heavy' : 'light',
            ]);
            ModulePhysicalActivity::query()->create([
                'journal_entry_id' => $entry->id,
                'has_done_physical_activity' => $isOdd ? 'no' : 'yes',
            ]);
            ModuleEnergy::query()->create([
                'journal_entry_id' => $entry->id,
                'energy' => $isOdd ? 'high' : ($d === 24 ? 'normal' : 'low'),
            ]);
            ModuleMood::query()->create([
                'journal_entry_id' => $entry->id,
                'mood' => $isOdd ? 'good' : 'bad',
            ]);
        }

        $service = app(LifePatternDiscoveryService::class);
        $first = $service->discover($journal, $user);

        $this->assertGreaterThanOrEqual(2, $first['discovered_count']);
        $chain = OwnerIntelligencePattern::query()
            ->where('journal_id', $journal->id)
            ->where('pattern_key', 'seq_heavy_work_short_sleep_low_energy')
            ->firstOrFail();

        $this->assertSame('discovered', $chain->lifecycle_status);
        $this->assertSame('cross_domain', $chain->pattern_category);
        $this->assertNotEmpty($chain->alternative_explanations);
        $this->assertSame(1, (int) ($chain->contradictory_observations['count'] ?? 0));

        // Transition to validated & re-run discovery: must preserve validated status and bump version
        $service->transitionLifecycle($chain, 'validated', 'Confirmed in weekly review');
        $service->discover($journal, $user);
        $chain->refresh();
        $this->assertSame('validated', $chain->lifecycle_status);
        $this->assertSame('confirmed', $chain->verification_status);
        $this->assertGreaterThanOrEqual(3, $chain->version);
        $this->assertNotEmpty($chain->history);

        // Web, Sanctum, LLM REST, and MCP endpoints
        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.patterns', ['slug' => $journal->slug], false))
            ->assertOk()
            ->assertSeeText('Life Patterns Discovery');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/owner-intelligence/patterns?journal_id=' . $journal->id . '&lifecycle_status=validated')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $key = $journal->llm_access_key;
        $this->getJson("/llm/{$key}/patterns?category=cross_domain")->assertOk()->assertJsonCount(1, 'data');

        $this->postJson("/llm/{$key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'get_life_patterns', 'arguments' => ['lifecycle_status' => 'validated']],
        ])->assertOk()->assertJsonPath('result.isError', false);
    }

    #[Test]
    public function it_marks_stale_active_patterns_as_dormant(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $pattern = OwnerIntelligencePattern::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'pattern_key' => 'old_active_pattern',
            'pattern_type' => 'behavioral_chain',
            'pattern_category' => 'behavioral',
            'title' => 'Old pattern',
            'lifecycle_status' => 'active',
            'last_seen_at' => now()->subDays(120)->toDateString(),
            'occurrences_count' => 10,
            'sample_size' => 30,
        ]);

        $res = app(LifePatternDiscoveryService::class)->discover($journal, $user);
        $this->assertSame(1, $res['dormant_count']);
        $this->assertSame('dormant', $pattern->refresh()->lifecycle_status);
    }
}
