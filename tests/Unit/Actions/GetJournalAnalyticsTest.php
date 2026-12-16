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
use App\Models\ModuleEnergy;
use App\Models\ModuleMood;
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
}
