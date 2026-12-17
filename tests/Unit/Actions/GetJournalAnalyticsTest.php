<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\GetJournalAnalytics;
use App\Actions\LogHobbies;
use App\Actions\LogPeopleTags;
use App\Actions\LogPhysicalActivity;
use App\Actions\LogSleep;
use App\Actions\LogSubstancesHabits;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\LifeEvent;
use App\Models\ModuleCognitiveLoad;
use App\Models\ModuleEnergy;
use App\Models\ModuleHygiene;
use App\Models\ModuleMood;
use App\Models\ModuleReading;
use App\Models\ModuleSexualActivity;
use App\Models\ModuleSocialDensity;
use App\Models\ModuleWeather;
use App\Models\ModuleWork;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class GetJournalAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_computes_multi_horizon_analytics_streaks_heatmap_and_correlations(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        // 4 consecutive days in 2025: 2 workout + 8h sleep + great mood, 2 rest + 5h sleep + bad mood
        $days = [
            ['y' => 2025, 'm' => 5, 'd' => 1, 'mood' => 'great', 'energy' => 'high', 'bed' => '23:00', 'wake' => '07:00', 'mins' => '480', 'workout' => 'yes', 'mode' => 'remote', 'load' => 'light', 'weather' => 'sunny', 'social' => 'few people', 'alcohol' => 'none'],
            ['y' => 2025, 'm' => 5, 'd' => 2, 'mood' => 'good', 'energy' => 'high', 'bed' => '23:00', 'wake' => '07:00', 'mins' => '480', 'workout' => 'yes', 'mode' => 'remote', 'load' => 'light', 'weather' => 'sunny', 'social' => 'few people', 'alcohol' => 'none'],
            ['y' => 2025, 'm' => 5, 'd' => 3, 'mood' => 'bad', 'energy' => 'low', 'bed' => '01:00', 'wake' => '06:00', 'mins' => '300', 'workout' => 'no', 'mode' => 'on-site', 'load' => 'heavy', 'weather' => 'rain', 'social' => 'alone', 'alcohol' => 'heavy'],
            ['y' => 2025, 'm' => 5, 'd' => 4, 'mood' => 'bad', 'energy' => 'low', 'bed' => '01:00', 'wake' => '06:00', 'mins' => '300', 'workout' => 'no', 'mode' => 'on-site', 'load' => 'heavy', 'weather' => 'rain', 'social' => 'alone', 'alcohol' => 'heavy'],
            // Previous year entry for multi-year comparison
            ['y' => 2024, 'm' => 6, 'd' => 10, 'mood' => 'okay', 'energy' => 'normal', 'bed' => '23:30', 'wake' => '07:00', 'mins' => '450', 'workout' => 'yes', 'mode' => 'hybrid', 'load' => 'medium', 'weather' => 'cloudy', 'social' => 'crowd', 'alcohol' => 'light'],
        ];

        foreach ($days as $cfg) {
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $cfg['y'],
                'month' => $cfg['m'],
                'day' => $cfg['d'],
            ]);
            ModuleMood::factory()->create(['journal_entry_id' => $entry->id, 'mood' => $cfg['mood']]);
            ModuleEnergy::factory()->create(['journal_entry_id' => $entry->id, 'energy' => $cfg['energy']]);
            new LogSleep($user, $entry, $cfg['bed'], $cfg['wake'], 'good', '0', null)->execute();
            $entry->moduleSleep?->update(['sleep_duration_in_minutes' => $cfg['mins']]);
            new LogPhysicalActivity($user, $entry, $cfg['workout'], null, 'intense', $cfg['workout'] === 'yes' ? ['weights'] : null, $cfg['workout'] === 'yes' ? 60 : null)->execute();
            ModuleWork::factory()->create([
                'journal_entry_id' => $entry->id,
                'worked' => 'yes',
                'work_mode' => $cfg['mode'],
                'work_load' => $cfg['load'],
                'work_procrastinated' => $cfg['load'] === 'heavy' ? 'yes' : 'no',
            ]);
            ModuleWeather::factory()->create(['journal_entry_id' => $entry->id, 'condition' => $cfg['weather']]);
            ModuleSocialDensity::factory()->create(['journal_entry_id' => $entry->id, 'social_density' => $cfg['social']]);
            new LogSubstancesHabits($user, $entry, alcohol: $cfg['alcohol'], caffeineCups: 2)->execute();
            new LogHobbies($user, $entry, didHobbies: 'yes', hobbyTypes: ['tech_homelab'], durationMinutes: 45, enjoyment: 'high')->execute();
            new LogPeopleTags($user, $entry, people: ['Marco'], tags: ['pista'])->execute();
        }

        // Year 2025 analytics
        $yearStats = new GetJournalAnalytics(journal: $journal, range: 'year', year: 2025)->execute();

        $this->assertSame(4, $yearStats['summary']['entries_count']);
        $this->assertSame(2, $yearStats['summary']['workout_days']);
        $this->assertSame(3.25, $yearStats['summary']['avg_mood']);
        $this->assertSame(2, $yearStats['streaks']['workout']['best']);
        $this->assertSame(2, $yearStats['streaks']['sleep_7h']['best']);
        $this->assertSame(2, $yearStats['streaks']['good_mood']['best']);
        $this->assertSame(4, $yearStats['streaks']['logging']['best']);
        $this->assertSame(2.5, $yearStats['correlations']['workout_vs_rest']['mood_delta']);
        $this->assertNotEmpty($yearStats['correlations']['insights']);
        $this->assertSame('Marco', $yearStats['distributions']['top_people'][0]['name']);
        $this->assertSame('pista', $yearStats['distributions']['top_tags'][0]['name']);
        $this->assertNotEmpty($yearStats['heatmap']['weeks']);
        $this->assertCount(2, $yearStats['multi_year']);

        // Week range includes previous week comparison
        $weekStats = new GetJournalAnalytics(journal: $journal, range: 'week', date: '2025-05-04')->execute();
        $this->assertNotNull($weekStats['previous_period']);
        $this->assertSame('2025-04-21', $weekStats['previous_period']['from']);

        // Day range includes day_detail
        $dayStats = new GetJournalAnalytics(journal: $journal, range: 'day', date: '2025-05-01')->execute();
        $this->assertTrue($dayStats['day_detail']['exists']);
        $this->assertSame('great', $dayStats['day_detail']['mood']);

        // All-Time & Markdown formatting
        $allStats = new GetJournalAnalytics(journal: $journal, range: 'all')->execute();
        $this->assertSame(5, $allStats['summary']['entries_count']);
        $markdown = GetJournalAnalytics::toMarkdown($journal, $allStats);
        $this->assertStringContainsString('## Automatic Insights & Correlations', $markdown);
        $this->assertStringContainsString('## Multi-Year Comparison', $markdown);
    }

    #[Test]
    public function it_builds_multi_year_custom_heatmaps_all_module_trends_and_event_hover_points(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $entry2024 = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2024,
            'month' => 11,
            'day' => 15,
        ]);
        ModuleMood::factory()->create(['journal_entry_id' => $entry2024->id, 'mood' => 'good']);
        ModuleSexualActivity::factory()->create(['journal_entry_id' => $entry2024->id, 'had_sexual_activity' => 'yes', 'sexual_activity_type' => 'with-partner']);
        ModuleHygiene::factory()->create(['journal_entry_id' => $entry2024->id, 'showered' => 'yes', 'brushed_teeth' => 'both', 'skincare' => 'yes']);
        ModuleSocialDensity::factory()->create(['journal_entry_id' => $entry2024->id, 'social_density' => 'few people']);
        ModuleCognitiveLoad::factory()->create(['journal_entry_id' => $entry2024->id, 'cognitive_load' => 'high']);
        ModuleReading::factory()->create(['journal_entry_id' => $entry2024->id, 'did_read_today' => 'yes', 'reading_amount' => 'deep immersion']);
        new LogHobbies($user, $entry2024, didHobbies: 'yes', hobbyTypes: ['music_instrument'], durationMinutes: 30, enjoyment: 'high')->execute();
        new LogSubstancesHabits($user, $entry2024, alcohol: 'light', caffeineCups: 3)->execute();

        LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry2024->id,
            'event_type' => 'concert',
            'name' => 'Live Rock Concert',
            'event_date' => '2024-11-15',
            'started_at' => '2024-11-15 21:00:00',
            'temporal_precision' => 'minute',
            'status' => 'actual',
            'inference_level' => 'observed',
            'verification_status' => 'verified',
        ]);

        $entry2025 = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2025,
            'month' => 2,
            'day' => 10,
        ]);
        ModuleMood::factory()->create(['journal_entry_id' => $entry2025->id, 'mood' => 'great']);

        $custom = new GetJournalAnalytics(
            journal: $journal,
            range: 'custom',
            from: '2024-11-01',
            to: '2025-03-01',
        )->execute();

        // Multi-year custom heatmap spans BOTH 2025 and 2024 (newest first) with range clipping
        $this->assertCount(2, $custom['heatmaps']);
        $this->assertSame(2025, $custom['heatmaps'][0]['year']);
        $this->assertSame(2024, $custom['heatmaps'][1]['year']);
        $this->assertTrue($custom['heatmaps'][0]['clipped']);
        $this->assertSame('2025-01-01', $custom['heatmaps'][0]['from']);
        $this->assertSame('2025-03-01', $custom['heatmaps'][0]['to']);
        $this->assertSame('2024-11-01', $custom['heatmaps'][1]['from']);
        $this->assertSame('2024-12-31', $custom['heatmaps'][1]['to']);

        // All module trend charts populated & interactive points include LifeEvent context
        foreach ([
            'mood_chart',
            'hobbies_chart',
            'sexual_activity_chart',
            'hygiene_chart',
            'social_density_chart',
            'cognitive_load_chart',
            'reading_chart',
            'caffeine_chart',
            'alcohol_chart',
        ] as $chartKey) {
            $this->assertTrue($custom['trends'][$chartKey]['has_data'], "Expected {$chartKey} to have data");
            $this->assertNotEmpty($custom['trends'][$chartKey]['points'], "Expected {$chartKey} to include hover points");
        }

        $nov15Point = collect($custom['trends']['mood_chart']['points'])->firstWhere('date', '2024-11-15');
        $this->assertNotNull($nov15Point);
        $this->assertContains('Live Rock Concert', $nov15Point['events']);
        $this->assertStringContainsString('/entries/2024/11/15', $nov15Point['url']);

        // Distributions include expanded modules
        $this->assertNotEmpty($custom['distributions']['sexual_activity']);
        $this->assertNotEmpty($custom['distributions']['social_density']);
        $this->assertNotEmpty($custom['distributions']['cognitive_load']);
        $this->assertNotEmpty($custom['distributions']['reading']);
    }
}
