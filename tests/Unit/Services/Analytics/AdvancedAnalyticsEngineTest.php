<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Analytics;

use App\Actions\GetJournalAnalytics;
use App\Actions\Tracking\ManageGoal;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleEnergy;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSleep;
use App\Models\ModuleWork;
use App\Models\User;
use App\Services\Analytics\AdvancedAnalyticsEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AdvancedAnalyticsEngineTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_computes_deterministic_descriptive_stats_correlations_and_enforces_sample_thresholds(): void
    {
        $summary = AdvancedAnalyticsEngine::summarizeNumericSeries([2.0, 4.0, 6.0, 8.0, 10.0]);
        $this->assertSame(5, $summary['count']);
        $this->assertSame(30.0, $summary['sum']);
        $this->assertSame(6.0, $summary['mean']);
        $this->assertSame(6.0, $summary['median']);
        $this->assertSame(2.0, $summary['min']);
        $this->assertSame(10.0, $summary['max']);

        // Below minimum sample size returns sufficient_sample = false and null coefficients
        $tooSmall = AdvancedAnalyticsEngine::correlatePairs([1.0, 2.0, 3.0], [2.0, 4.0, 6.0]);
        $this->assertFalse($tooSmall['sufficient_sample']);
        $this->assertNull($tooSmall['pearson_r']);

        // Perfect positive monotonic correlation
        $perfect = AdvancedAnalyticsEngine::correlatePairs([1.0, 2.0, 3.0, 4.0, 5.0, 6.0], [2.0, 4.0, 6.0, 8.0, 10.0, 12.0]);
        $this->assertTrue($perfect['sufficient_sample']);
        $this->assertSame(1.0, $perfect['pearson_r']);
        $this->assertSame(1.0, $perfect['spearman_rho']);
    }

    #[Test]
    public function it_integrates_into_get_journal_analytics_with_baselines_anomalies_lagged_partial_and_goal_outcomes(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $goal = ManageGoal::create($journal, [
            'title' => 'Workout consistency',
            'category' => 'fitness',
            'target_value' => 20,
            'unit' => 'sessions',
        ]);

        // Create 20 days with strong sleep->mood correlation + one clear sleep anomaly
        $start = Date::create(2026, 3, 1);
        for ($i = 0; $i < 20; $i++) {
            $d = $start->copy()->addDays($i);
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $d->year,
                'month' => $d->month,
                'day' => $d->day,
            ]);

            $isGood = $i % 2 === 0;
            $sleepMins = $i === 19 ? 180 : ($isGood ? 480 : 340);

            ModuleSleep::factory()->create([
                'journal_entry_id' => $entry->id,
                'sleep_duration_in_minutes' => (string) $sleepMins,
                'sleep_quality' => $isGood ? 'great' : 'poor',
            ]);
            ModuleMood::factory()->create([
                'journal_entry_id' => $entry->id,
                'mood' => $isGood ? 'great' : 'bad',
            ]);
            ModuleEnergy::factory()->create([
                'journal_entry_id' => $entry->id,
                'energy' => $isGood ? 'high' : 'low',
            ]);
            ModulePhysicalActivity::factory()->create([
                'journal_entry_id' => $entry->id,
                'has_done_physical_activity' => $isGood ? 'yes' : 'no',
                'duration_minutes' => $isGood ? '60' : '0',
                'activity_intensity' => $isGood ? 'intense' : null,
            ]);
            ModuleWork::factory()->create([
                'journal_entry_id' => $entry->id,
                'worked' => 'yes',
                'work_load' => $isGood ? 'light' : 'heavy',
            ]);

            if ($isGood) {
                ManageGoal::recordProgress($goal, 1.0, $d->format('Y-m-d'), 'Completed session', $entry);
            }
        }

        $stats = new GetJournalAnalytics(
            journal: $journal,
            range: 'custom',
            from: '2026-03-01',
            to: '2026-03-31',
        )->execute();

        $this->assertArrayHasKey('advanced', $stats);
        $adv = $stats['advanced'];

        // Missing days must be explicitly disclosed (31 days in March, 20 observed -> 11 missing!)
        $this->assertSame(31, $adv['data_coverage']['days_in_period']);
        $this->assertSame(20, $adv['data_coverage']['observed_days']);
        $this->assertSame(11, $adv['data_coverage']['missing_days']);

        // Sleep vs Mood correlation must be strongly positive
        $sleepMood = collect($adv['correlation_matrix'])
            ->first(static fn(array $r): bool => $r['metric_x'] === 'sleep_hours' && $r['metric_y'] === 'mood');
        $this->assertNotNull($sleepMood);
        $this->assertTrue($sleepMood['sufficient_sample']);
        $this->assertGreaterThan(0.5, $sleepMood['pearson_r']);

        // Anomaly detector catches the 3h sleep outlier on 2026-03-20
        $sleepAnomaly = collect($adv['anomalies'])
            ->first(static fn(array $a): bool => $a['date'] === '2026-03-20' && $a['metric'] === 'sleep_hours');
        $this->assertNotNull($sleepAnomaly);
        $this->assertSame('below_baseline', $sleepAnomaly['direction']);

        // Lagged correlations, partial correlations, baselines, seasonality, recovery, goal outcome present
        $this->assertNotEmpty($adv['lagged_correlations']);
        $this->assertNotEmpty($adv['partial_correlations']);
        $this->assertArrayHasKey('7d', $adv['personal_baselines']['mood']);
        $this->assertCount(7, $adv['seasonality']['weekdays']);
        $this->assertSame(10, $adv['recovery_analysis']['after_heavy_work']['trigger_days_count']);
        $this->assertSame(1, $adv['goal_outcome_analysis']['total_goals']);
        $this->assertGreaterThan(
            $adv['goal_outcome_analysis']['avg_mood_on_other_days'],
            $adv['goal_outcome_analysis']['avg_mood_on_progress_days'],
        );

        // Quarterly range support works cleanly
        $qStats = new GetJournalAnalytics(journal: $journal, range: 'quarter', year: 2026, month: 3)->execute();
        $this->assertSame('Q1 2026', $qStats['period']['label']);
    }
}
