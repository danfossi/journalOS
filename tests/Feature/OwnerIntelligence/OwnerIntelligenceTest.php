<?php

declare(strict_types=1);

namespace Tests\Feature\OwnerIntelligence;

use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleEnergy;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSleep;
use App\Models\ModuleWork;
use App\Models\OwnerIntelligenceEvidence;
use App\Models\OwnerIntelligenceItem;
use App\Models\OwnerIntelligencePrediction;
use App\Models\OwnerIntelligenceReport;
use App\Models\OwnerIntelligenceSnapshot;
use App\Models\User;
use App\Services\OwnerIntelligence\OwnerDomainRegistry;
use App\Services\OwnerIntelligence\OwnerIntelligenceEngine;
use App\Services\OwnerIntelligence\OwnerKnowledgeStore;
use App\Services\OwnerIntelligence\TheMirrorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OwnerIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    private function seedJournalWithDays(User $user, int $days = 25): Journal
    {
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'test-oi-key-' . $user->id,
        ]);

        for ($i = 0; $i < $days; $i++) {
            $dt = now()->subDays($i);
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $dt->year,
                'month' => $dt->month,
                'day' => $dt->day,
            ]);
            $entry->notes = $i % 2 === 0
                ? "Focused deep work session and gym workout on day {$i}. Feeling calm and satisfied."
                : "Heavy workload, felt tired and procrastinated briefly on day {$i}.";
            $entry->save();

            ModuleMood::query()->create([
                'journal_entry_id' => $entry->id,
                'mood' => $i % 2 === 0 ? 'great' : 'okay',
            ]);
            ModuleEnergy::query()->create([
                'journal_entry_id' => $entry->id,
                'energy' => $i % 2 === 0 ? 'high' : 'low',
            ]);
            ModuleSleep::query()->create([
                'journal_entry_id' => $entry->id,
                'bedtime' => '23:30',
                'wake_up_time' => $i % 2 === 0 ? '07:30' : '06:00',
                'sleep_duration_in_minutes' => $i % 2 === 0 ? 480 : 390,
                'sleep_quality' => $i % 2 === 0 ? 'good' : 'fair',
            ]);
            ModulePhysicalActivity::query()->create([
                'journal_entry_id' => $entry->id,
                'has_done_physical_activity' => $i % 2 === 0 ? 'yes' : 'no',
                'activity_types' => $i % 2 === 0 ? ['weights'] : null,
                'duration_minutes' => $i % 2 === 0 ? 60 : null,
            ]);
            ModuleWork::query()->create([
                'journal_entry_id' => $entry->id,
                'worked' => 'yes',
                'work_mode' => $i % 3 === 0 ? 'remote' : 'on-site',
                'work_load' => $i % 2 === 0 ? 'medium' : 'heavy',
                'work_procrastinated' => $i % 2 === 0 ? 'no' : 'yes',
            ]);
        }

        return $journal;
    }

    #[Test]
    public function migration_creates_all_eleven_owner_intelligence_tables(): void
    {
        $tables = [
            'owner_intelligence_domains',
            'owner_intelligence_model_runs',
            'owner_intelligence_items',
            'owner_intelligence_evidence',
            'owner_intelligence_snapshots',
            'owner_intelligence_patterns',
            'owner_intelligence_correlations',
            'owner_intelligence_anomalies',
            'owner_intelligence_predictions',
            'owner_intelligence_reports',
            'owner_intelligence_feedback',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }
    }

    #[Test]
    public function knowledge_store_versions_changes_preserves_provenance_on_confirm_and_propagates_delete(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);
        $store = new OwnerKnowledgeStore();

        $v1 = $store->upsertItem($journal, $user, [
            'domain_key' => 'psychological',
            'category' => 'hypothesis',
            'attribute_key' => 'test_trait',
            'title' => 'Initial Trait Hypothesis',
            'summary' => 'Observed consistency across mornings.',
            'classification' => 'inferred',
            'confidence' => 0.55,
            'evidence' => [
                [
                    'reference_type' => 'journal_entry',
                    'reference_date' => '2026-12-01',
                    'source_label' => 'Entry 2026-12-01',
                    'excerpt' => 'Morning routine completed.',
                ],
            ],
        ]);

        $this->assertSame(1, $v1->version);
        $this->assertTrue($v1->is_current);
        $this->assertSame('inferred', $v1->classification);

        // Confirm MUST preserve original classification (`inferred`), only updating verification_status
        $store->recordFeedback($journal, $user, $v1, 'confirm', 'Matches my experience');
        $v1->refresh();
        $this->assertSame('inferred', $v1->classification);
        $this->assertSame('confirmed', $v1->verification_status);

        // Owner correction creates v2 and supersedes v1
        $fbCorrect = $store->recordFeedback($journal, $user, $v1, 'correct', 'Clarified nuance', [
            'summary' => 'Consistency holds mainly on weekdays.',
        ]);
        $v1->refresh();
        $v2 = OwnerIntelligenceItem::query()->findOrFail($fbCorrect->item_id);

        $this->assertFalse($v1->is_current);
        $this->assertSame($v2->id, $v1->superseded_by_item_id);
        $this->assertTrue($v2->is_current);
        $this->assertSame(2, $v2->version);
        $this->assertSame('validated', $v2->classification);

        // Delete propagates to evidence and soft-deletes item
        $store->replaceEvidence($journal, $v2, [
            [
                'reference_type' => 'journal_entry',
                'reference_date' => '2026-12-02',
                'source_label' => 'Entry 2026-12-02',
            ],
        ]);
        $this->assertSame(1, OwnerIntelligenceEvidence::query()->where('item_id', $v2->id)->count());

        $store->recordFeedback($journal, $user, $v2, 'delete', 'Remove item');
        $this->assertSoftDeleted('owner_intelligence_items', ['id' => $v2->id]);
        $this->assertSame(0, OwnerIntelligenceEvidence::query()->where('item_id', $v2->id)->count());
    }

    #[Test]
    public function engine_populates_all_twelve_domains_dna_and_enforces_prediction_guardrails(): void
    {
        $user = User::factory()->create(['first_name' => 'Dennis']);
        $journal = $this->seedJournalWithDays($user, 25);
        $engine = app(OwnerIntelligenceEngine::class);

        $run = $engine->runAnalysis($journal, $user, 'full', null, null, true);
        $this->assertSame('completed', $run->status);

        $overview = $engine->getOverview($journal);
        $this->assertCount(12, $overview['domains']);
        $this->assertInstanceOf(OwnerIntelligenceSnapshot::class, $overview['personal_dna']);
        $this->assertGreaterThan(0, $overview['kpis']['items_count']);

        foreach (OwnerDomainRegistry::keys() as $key) {
            $detail = $engine->getDomainDetail($journal, $key);
            $this->assertSame($key, $detail['domain_key']);
        }

        // Empty-journal guardrail: predictive probabilities must be withheld when n < 14
        $emptyUser = User::factory()->create();
        $emptyJournal = Journal::factory()->create(['user_id' => $emptyUser->id]);
        $emptyRun = $engine->runAnalysis($emptyJournal, $emptyUser, 'full', null, null, true);
        $this->assertSame('completed', $emptyRun->status);

        $emptyPredictions = OwnerIntelligencePrediction::query()
            ->where('journal_id', $emptyJournal->id)
            ->get();

        foreach ($emptyPredictions as $pred) {
            $this->assertFalse($pred->is_sufficient_evidence);
            $this->assertNull($pred->estimated_probability);
        }
    }

    #[Test]
    public function engine_compares_then_vs_now_without_imputing_missing_periods(): void
    {
        $user = User::factory()->create();
        $journal = $this->seedJournalWithDays($user, 10);
        $engine = app(OwnerIntelligenceEngine::class);

        $comparison = $engine->comparePeriods(
            $journal,
            '2020-01-01',
            '2020-01-31',
            now()->subDays(10)->toDateString(),
            now()->toDateString(),
        );

        $this->assertNotNull($comparison['missing_data_note']);
        $this->assertSame(0, $comparison['then']['entries_count']);
        $this->assertNull($comparison['deltas']['mood']);
    }

    #[Test]
    public function mirror_service_generates_immutable_ten_question_reports(): void
    {
        $user = User::factory()->create();
        $journal = $this->seedJournalWithDays($user, 12);

        app(OwnerIntelligenceEngine::class)->runAnalysis($journal, $user, 'full', null, null, true);
        $mirror = app(TheMirrorService::class);

        $r1 = $mirror->generate($journal, $user, false);
        $r2 = $mirror->generate($journal, $user, false);

        $this->assertInstanceOf(OwnerIntelligenceReport::class, $r1);
        $this->assertSame(1, $r1->version);
        $this->assertSame(2, $r2->version);
        $this->assertCount(20, $r1->sections);
        $this->assertSame(1, $r1->sections[0]['number']);
        $this->assertSame(20, $r1->sections[19]['number']);
        $this->assertArrayHasKey('observations', $r1->sections[0]);
        $this->assertArrayHasKey('hypotheses', $r1->sections[0]);
        $this->assertArrayHasKey('recommendations', $r1->sections[0]);
    }

    #[Test]
    public function sanctum_rest_api_endpoints_and_cross_user_isolation_work(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $journal = $this->seedJournalWithDays($owner, 15);
        Journal::factory()->create(['user_id' => $other->id]);

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/owner-intelligence/analyze', ['force' => true])
            ->assertOk()
            ->assertJsonPath('run.status', 'completed');

        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/overview')->assertOk();
        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/profile')->assertOk();
        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/domains')->assertOk()->assertJsonCount(12, 'domains');
        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/domains/identity')->assertOk();
        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/items')->assertOk();
        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/patterns')->assertOk();
        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/correlations')->assertOk();
        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/anomalies')->assertOk();
        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/predictions')->assertOk();
        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/evolution')->assertOk();
        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/comparisons?from_a=2025-01-01&to_a=2025-01-31&from_b=2026-01-01&to_b=2026-01-31')->assertOk();
        $this->actingAs($owner, 'sanctum')->getJson('/api/owner-intelligence/mirror?generate=1')->assertOk()->assertJsonPath('latest.version', 1);

        $item = OwnerIntelligenceItem::query()->where('journal_id', $journal->id)->firstOrFail();

        $this->actingAs($owner, 'sanctum')->getJson("/api/owner-intelligence/items/{$item->id}")->assertOk();
        $this->actingAs($owner, 'sanctum')->postJson('/api/owner-intelligence/feedback', [
            'item_id' => $item->id,
            'action' => 'confirm',
        ])->assertOk();
        $this->actingAs($owner, 'sanctum')->patchJson("/api/owner-intelligence/items/{$item->id}", [
            'summary' => 'Updated by owner via API',
        ])->assertOk();

        // Cross-user isolation: another user CANNOT access owner's journal or items
        $this->actingAs($other, 'sanctum')
            ->getJson("/api/journals/{$journal->id}/owner-intelligence/overview")
            ->assertNotFound();

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/owner-intelligence/items/{$item->id}")
            ->assertNotFound();

        // Delete item
        $latestItem = OwnerIntelligenceItem::query()->where('journal_id', $journal->id)->where('is_current', true)->firstOrFail();
        $this->actingAs($owner, 'sanctum')
            ->deleteJson("/api/owner-intelligence/items/{$latestItem->id}")
            ->assertOk()
            ->assertJsonPath('deleted', true);
    }

    #[Test]
    public function llm_rest_mcp_and_web_routes_work_end_to_end(): void
    {
        $user = User::factory()->create();
        $journal = $this->seedJournalWithDays($user, 10);
        app(OwnerIntelligenceEngine::class)->runAnalysis($journal, $user, 'full', null, null, true);

        // LLM REST endpoint
        $this->getJson("/llm/{$journal->llm_access_key}/owner-intelligence")
            ->assertOk()
            ->assertJsonStructure(['owner_intelligence' => ['kpis', 'domains', 'personal_dna']]);

        $this->getJson("/llm/{$journal->llm_access_key}/owner-intelligence?domain=identity")
            ->assertOk()
            ->assertJsonPath('domain.domain_key', 'identity');

        // MCP read tool
        $this->postJson("/llm/{$journal->llm_access_key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'get_owner_intelligence',
                'arguments' => ['domain' => 'physical_health'],
            ],
        ])->assertOk()->assertJsonPath('result.isError', false);

        // Web routes
        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.index', ['slug' => $journal->slug]))
            ->assertOk()
            ->assertSee('Owner Intelligence')
            ->assertSee('Data Coverage ≠ Personality Score');

        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.domain', ['slug' => $journal->slug, 'domain' => 'identity']))
            ->assertOk()
            ->assertSee('Identity & Self Profile');

        $this->actingAs($user)
            ->post(route('journal.owner-intelligence.identity.store', ['slug' => $journal->slug]), [
                'category' => 'value',
                'title' => 'Autonomy',
                'value_text' => 'I prioritize freedom to design my own schedule.',
            ])->assertRedirect();

        $this->actingAs($user)
            ->post(route('journal.owner-intelligence.mirror.generate', ['slug' => $journal->slug]))
            ->assertRedirect();

        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.mirror', ['slug' => $journal->slug]))
            ->assertOk()
            ->assertSee('Self-Analysis Report');
    }
}
