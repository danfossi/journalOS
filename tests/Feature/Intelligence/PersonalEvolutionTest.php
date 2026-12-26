<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Actions\Intelligence\GetUnifiedLifeTimeline;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleMood;
use App\Models\User;
use App\Services\OwnerIntelligence\PersonalEvolutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PersonalEvolutionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_compares_periods_flags_tracking_gaps_and_integrates_snapshots_on_timeline(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => 'read_write',
            'llm_access_key' => str_repeat('c', 64),
        ]);

        // Sparse Period A (2 days) vs denser Period B (3 days) -> must trigger tracking_methodology_warning
        foreach ([['2025-05-01', 'bad'], ['2025-05-02', 'bad'], ['2026-05-01', 'great'], ['2026-05-02', 'good'], ['2026-05-03', 'great']] as [$d, $m]) {
            [$yy, $mm, $dd] = array_map('intval', explode('-', $d));
            $entry = JournalEntry::factory()->create(['journal_id' => $journal->id, 'year' => $yy, 'month' => $mm, 'day' => $dd]);
            ModuleMood::query()->create(['journal_entry_id' => $entry->id, 'mood' => $m]);
        }

        $service = app(PersonalEvolutionService::class);
        $cmp = $service->comparePeriods($journal, '2025-05-01', '2025-05-31', '2026-05-01', '2026-05-31');
        $this->assertTrue($cmp['tracking_methodology_warning']);
        $this->assertNotEmpty($cmp['changes']);

        $snap = $service->captureSnapshot($journal, $user, '2026-05-01', '2026-05-31', 'May 2026 Shift');
        $this->assertSame('evolution_snapshot', $snap->snapshot_type);

        // Integrated on unified timeline
        $timeline = (new GetUnifiedLifeTimeline(journal: $journal, horizon: 'month', anchorDate: '2026-05-15'))->execute();
        $evoItems = array_filter($timeline['items'], static fn(array $it): bool => $it['kind'] === 'evolution_snapshot');
        $this->assertNotEmpty($evoItems);

        // Web, LLM, MCP
        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.evolution', ['slug' => $journal->slug], false))
            ->assertOk()
            ->assertSeeText('Personal Evolution & Belief Tracking');

        $key = $journal->llm_access_key;
        $this->getJson("/llm/{$key}/evolution")->assertOk()->assertJsonPath('journal_id', $journal->id);
        $this->postJson("/llm/{$key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'get_personal_evolution', 'arguments' => []],
        ])->assertOk()->assertJsonPath('result.isError', false);
    }

    #[Test]
    public function it_versions_beliefs_supports_as_of_and_enforces_declared_only_for_sensitive_categories(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);
        $service = app(PersonalEvolutionService::class);

        $v1 = $service->recordKnowledgeBelief(
            $journal,
            $user,
            'personal_value',
            'Autonomy',
            'Full schedule flexibility above salary.',
            'declared',
            '2022-01-10',
            'autonomy_value',
        );
        $this->assertSame(1, $v1->version);

        $v2 = $service->recordKnowledgeBelief(
            $journal,
            $user,
            'personal_value',
            'Autonomy',
            'Balanced autonomy with strong collaborative team.',
            'declared',
            '2026-01-10',
            'autonomy_value',
        );
        $this->assertSame(2, $v2->version);

        $hist2023 = $service->getBeliefEvolution($journal, '2023-06-01');
        $this->assertNotEmpty($hist2023['active_or_as_of']);

        $this->expectException(InvalidArgumentException::class);
        $service->recordKnowledgeBelief($journal, $user, 'belief', 'Politics', 'Should reject inferred', 'inferred');
    }
}
