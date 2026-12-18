<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Journals;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\Layout;
use App\Models\LayoutModule;
use App\Models\ModuleMood;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class JournalAnalyticsControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_renders_analytics_dashboard_across_all_time_horizons(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2025,
            'month' => 5,
            'day' => 15,
        ]);
        ModuleMood::factory()->create([
            'journal_entry_id' => $entry->id,
            'mood' => 'great',
        ]);

        foreach (['day', 'week', 'month', 'year', 'all', 'custom'] as $range) {
            $response = $this->actingAs($user)->get(
                "/journals/{$journal->slug}/analytics?range={$range}&year=2025&month=5&date=2025-05-15&from=2025-05-01&to=2025-05-31",
            );

            $response->assertOk();
            $response->assertSee('Analytics &amp; Insights', false);
            $response->assertSee('Annual Heatmap', false);
        }
    }

    #[Test]
    public function it_forbids_viewing_analytics_for_another_users_journal(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $owner->id,
        ]);

        $this->actingAs($other)
            ->get("/journals/{$journal->slug}/analytics")
            ->assertNotFound();
    }

    #[Test]
    public function it_only_displays_charts_for_modules_enabled_in_the_active_layout(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $layout = Layout::factory()->create([
            'journal_id' => $journal->id,
            'is_active' => true,
        ]);
        LayoutModule::factory()->create([
            'layout_id' => $layout->id,
            'module_key' => 'mood',
            'column_number' => 1,
            'position' => 1,
        ]);
        LayoutModule::factory()->create([
            'layout_id' => $layout->id,
            'module_key' => 'work',
            'column_number' => 1,
            'position' => 2,
        ]);

        $response = $this->actingAs($user)->get("/journals/{$journal->slug}/analytics?range=year&year=2025");

        $response->assertOk();
        $response->assertSee('Mood trend (1–5)');
        $response->assertSee('Work load trend (0–3)');
        $response->assertDontSee('Reading intensity trend (0–4)');
        $response->assertDontSee('Kids today (0–1)');
    }
}
