<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Enums\InferenceLevel;
use App\Enums\VerificationStatus;
use App\Models\AssertionRevision;
use App\Models\DataAssertion;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\KnowledgeValidationIssue;
use App\Models\LifeEvent;
use App\Models\ModuleSleep;
use App\Models\OwnerIntelligenceItem;
use App\Models\User;
use App\Services\Intelligence\KnowledgeValidationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class KnowledgeValidationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_detects_conflicts_duplicates_impossible_values_stale_and_low_confidence_issues(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 12,
            'day' => 20,
        ]);

        ModuleSleep::query()->create([
            'journal_entry_id' => $entry->id,
            'bedtime' => '23:00',
            'wake_up_time' => '18:00',
            'sleep_duration_in_minutes' => 1140,
        ]);

        $a1 = DataAssertion::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry->id,
            'domain' => 'work',
            'attribute_key' => 'work_mode',
            'value_text' => 'on-site',
            'inference_level' => InferenceLevel::Observed,
            'verification_status' => VerificationStatus::Unverified,
            'confidence' => 0.90,
        ]);

        $a2 = DataAssertion::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry->id,
            'domain' => 'work',
            'attribute_key' => 'work_mode',
            'value_text' => 'remote',
            'inference_level' => InferenceLevel::Inferred,
            'verification_status' => VerificationStatus::Unverified,
            'confidence' => 0.45,
            'observed_at' => now()->subDays(220),
        ]);

        LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'event_type' => 'dinner',
            'name' => 'Cena al Tablo con Marco',
            'event_date' => '2026-12-20',
        ]);
        LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'event_type' => 'dinner',
            'name' => 'Cena al Tablo con Marco!',
            'event_date' => '2026-12-20',
        ]);

        OwnerIntelligenceItem::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'domain_key' => 'psychological',
            'category' => 'hypothesis',
            'attribute_key' => 'test_hyp',
            'title' => 'Low confidence hypothesis',
            'classification' => 'inferred',
            'missing_state' => 'true',
            'confidence' => 0.40,
            'verification_status' => 'unverified',
            'is_current' => true,
        ]);

        $service = app(KnowledgeValidationService::class);
        $result = $service->scan($journal, $user);

        $this->assertGreaterThanOrEqual(5, $result['open_issues_count']);
        $this->assertArrayHasKey('conflicting_assertions', $result['by_type']);
        $this->assertArrayHasKey('duplicate_event', $result['by_type']);
        $this->assertArrayHasKey('impossible_value', $result['by_type']);
        $this->assertArrayHasKey('low_confidence_inference', $result['by_type']);
        $this->assertArrayHasKey('stale_assertion', $result['by_type']);

        $overall = $result['overall_snapshot'];
        $this->assertSame('knowledge_base', $overall->scope_type);
        $this->assertIsFloat($overall->completeness_score);
        $this->assertIsFloat($overall->validation_score);
        $this->assertIsFloat($overall->consistency_score);

        // Resolving conflict preserves both assertions & records AssertionRevision history
        $conflict = KnowledgeValidationIssue::query()
            ->where('journal_id', $journal->id)
            ->where('issue_type', 'conflicting_assertions')
            ->firstOrFail();

        $resolved = $service->resolveIssue($conflict, $user, 'resolve', 'Confirmed on-site via commute log', $a1->id);
        $this->assertSame('resolved', $resolved->status);
        $this->assertSame(VerificationStatus::Verified, $a1->refresh()->verification_status);
        $this->assertSame($a1->id, $a2->refresh()->superseded_by_assertion_id);
        $this->assertSame(2, AssertionRevision::query()->count());

        // Re-scanning does not reopen resolved issues
        $rescan = $service->scan($journal, $user);
        $this->assertSame('resolved', $conflict->refresh()->status);
        $this->assertGreaterThanOrEqual(0, $rescan['created']);
    }

    #[Test]
    public function it_exposes_validation_across_web_sanctum_llm_mcp_and_enforces_journal_isolation(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => 'read_write',
            'llm_access_key' => str_repeat('a', 64),
        ]);
        $otherJournal = Journal::factory()->create(['user_id' => $otherUser->id]);
        $otherIssue = KnowledgeValidationIssue::query()->create([
            'journal_id' => $otherJournal->id,
            'user_id' => $otherUser->id,
            'issue_key' => 'other_issue_1',
            'issue_type' => 'stale_assertion',
            'severity' => 'low',
            'status' => 'open',
            'subject_type' => 'data_assertion',
            'title' => 'Other issue',
            'description' => 'Belongs to another journal',
            'detected_at' => now(),
        ]);

        // Web UI + scan
        $this->actingAs($user)
            ->post(route('journal.owner-intelligence.validation.scan', ['slug' => $journal->slug], false))
            ->assertRedirect();

        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.validation', ['slug' => $journal->slug], false))
            ->assertOk()
            ->assertSeeText('Knowledge Validation & Data Quality')
            ->assertSeeText('Completeness Score')
            ->assertSeeText('Validation Score');

        // Cross-journal isolation on Web
        $this->actingAs($user)
            ->post(route('journal.owner-intelligence.validation.resolve', [
                'slug' => $journal->slug,
                'issue' => $otherIssue->id,
            ], false), ['action' => 'reject'])
            ->assertNotFound();

        // Sanctum API
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/owner-intelligence/quality?journal_id=' . $journal->id)
            ->assertOk()
            ->assertJsonPath('journal_id', $journal->id);

        // LLM REST API
        $key = $journal->llm_access_key;
        $this->postJson("/llm/{$key}/quality/scan")->assertOk();
        $this->getJson("/llm/{$key}/quality")->assertOk()->assertJsonPath('journal_id', $journal->id);

        // MCP tool
        $this->postJson("/llm/{$key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'get_data_quality', 'arguments' => ['status' => 'all']],
        ])->assertOk()->assertJsonPath('result.isError', false);
    }
}
