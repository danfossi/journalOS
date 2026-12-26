<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Models\Decision;
use App\Models\IntelligenceBehavioralLoop;
use App\Models\IntelligencePredictionRecord;
use App\Models\IntelligenceScenario;
use App\Models\Journal;
use App\Models\KnowledgeQualitySnapshot;
use App\Models\KnowledgeValidationIssue;
use App\Models\OwnerIntelligencePattern;
use App\Models\User;
use App\Services\OwnerIntelligence\TheMirrorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SelfAnalysisIntegrationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_generates_20_section_self_analysis_reports_and_compares_versions(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => 'read_write',
            'llm_access_key' => str_repeat('g', 64),
        ]);

        KnowledgeQualitySnapshot::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'scope_type' => 'knowledge_base',
            'scope_key' => 'global',
            'completeness_score' => 72.5,
            'validation_score' => 65.0,
            'consistency_score' => 91.0,
            'overall_quality_score' => 76.2,
            'open_issues_count' => 1,
            'computed_at' => now(),
        ]);
        KnowledgeValidationIssue::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'issue_key' => 'conflict_1',
            'issue_type' => 'conflicting_assertions',
            'severity' => 'medium',
            'status' => 'open',
            'subject_type' => 'assertion',
            'title' => 'Conflicting sleep duration',
            'description' => 'Two sources disagree on sleep duration.',
            'detected_at' => now(),
        ]);
        OwnerIntelligencePattern::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'pattern_key' => 'pat_1',
            'pattern_type' => 'behavioral_chain',
            'pattern_category' => 'cross_domain',
            'lifecycle_status' => 'discovered',
            'title' => 'Workload → late sleep',
            'description' => 'Heavy workdays often precede late sleep.',
            'occurrences_count' => 6,
            'confidence' => 0.72,
            'evidence_dates' => ['2026-10-01', '2026-10-02'],
        ]);
        IntelligencePredictionRecord::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'prediction_uuid' => 'pred-sa-1',
            'category' => 'emotional_psychological',
            'subject_metric' => 'mood',
            'statement' => 'Mood expected near 3.6/5 over next 30d.',
            'predicted_at' => now(),
            'horizon_type' => 'medium',
            'horizon_days' => 30,
            'target_date' => now()->addDays(30)->toDateString(),
            'model_identifier' => 'ewma-v1',
            'generation_method' => 'statistical_forecast',
            'is_sufficient_evidence' => true,
            'validation_status' => 'pending',
        ]);
        IntelligenceBehavioralLoop::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'loop_key' => 'loop_1',
            'title' => 'Heavy load procrastination',
            'trigger_description' => 'Heavy workload',
            'behavior_description' => 'Procrastination',
            'frequency_count' => 5,
            'habit_status' => 'watch',
        ]);
        IntelligenceScenario::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'scenario_uuid' => 'sc-sa-1',
            'scenario_type' => 'sleep_schedule',
            'title' => '7.5h sleep plan',
            'horizon_weeks' => 12,
            'variables_modified' => ['target_sleep_hours' => 7.5],
            'assumptions' => ['Sustained sleep'],
            'simulation_method' => 'statistical_model',
            'baseline_metrics' => ['avg' => 6.8],
            'expected_outcomes' => ['delta' => 0.2],
            'uncertainty_bounds' => ['level' => 'moderate', 'sample_size' => 25],
            'disclaimer' => 'Hypothetical.',
        ]);
        Decision::query()->create([
            'journal_id' => $journal->id,
            'title' => 'Switch project',
            'domain' => 'career',
            'decided_at' => now()->subDays(40)->toDateString(),
            'status' => 'active',
        ]);

        $service = app(TheMirrorService::class);
        $v1 = $service->generate($journal, $user, false, 'monthly');
        $this->assertSame(1, $v1->version);
        $this->assertCount(20, $v1->sections);
        $this->assertSame('monthly', $v1->metadata['period_type']);
        $this->assertSame(20, $v1->metadata['sections_count']);
        $this->assertSame('the_mirror', $v1->report_type);

        // Add another discovered pattern and generate v2 -> verify diff
        OwnerIntelligencePattern::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'pattern_key' => 'pat_2',
            'pattern_type' => 'blind_spot',
            'pattern_category' => 'health_recovery',
            'lifecycle_status' => 'discovered',
            'title' => 'Weekend sleep drift',
            'description' => 'Bedtime shifts late on weekends.',
            'occurrences_count' => 8,
            'confidence' => 0.65,
        ]);

        $v2 = $service->generate($journal, $user, false, 'annual');
        $this->assertSame(2, $v2->version);
        $diff = $service->compareReportVersions($v1, $v2);
        $this->assertSame(1, $diff['from_version']);
        $this->assertSame(2, $diff['to_version']);
        $this->assertGreaterThanOrEqual(1, $diff['changed_sections_count']);

        // Web alias & comparison UI
        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.self-analysis', ['slug' => $journal->slug, 'version' => 2, 'compare_version' => 1], false))
            ->assertOk()
            ->assertSeeText('20 structured sections')
            ->assertSeeText('Version Comparison')
            ->assertSeeText('Predictive insights');

        // Sanctum API
        $this->actingAs($user, 'sanctum')
            ->getJson("/api/journals/{$journal->id}/owner-intelligence/self-analysis/compare?from_version=1&to_version=2")
            ->assertOk()
            ->assertJsonPath('comparison.from_version', 1)
            ->assertJsonPath('comparison.to_version', 2);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/journals/{$journal->id}/owner-intelligence/self-analysis/generate", ['period_type' => 'quarterly'])
            ->assertCreated()
            ->assertJsonPath('report.version', 3);

        // LLM REST + MCP
        $key = $journal->llm_access_key;
        $this->getJson("/llm/{$key}/self-analysis?version=2&compare_version=1")
            ->assertOk()
            ->assertJsonPath('comparison.from_version', 1);

        $this->postJson("/llm/{$key}/self-analysis", ['period_type' => 'weekly'])
            ->assertCreated()
            ->assertJsonPath('report.version', 4);

        $this->postJson("/llm/{$key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'get_self_analysis', 'arguments' => ['version' => 2, 'compare_version' => 1]],
        ])->assertOk()->assertJsonPath('result.isError', false);

        $this->postJson("/llm/{$key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => ['name' => 'generate_self_analysis', 'arguments' => ['period_type' => 'annual']],
        ])->assertOk()->assertJsonPath('result.isError', false);
    }
}
