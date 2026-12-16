<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Journals\Modules\SubstancesHabits;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\Layout;
use App\Models\LayoutModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SubstancesHabitsControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_updates_and_resets_substances_habits_via_web_and_renders_in_layout(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);
        $layout = Layout::factory()->create([
            'journal_id' => $journal->id,
            'is_active' => true,
            'columns_count' => 1,
        ]);
        LayoutModule::factory()->create([
            'layout_id' => $layout->id,
            'module_key' => 'substances_habits',
            'column_number' => 1,
            'position' => 1,
        ]);
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'layout_id' => $layout->id,
            'year' => 2025,
            'month' => 7,
            'day' => 11,
        ]);

        $response = $this->actingAs($user)->put(
            "/journals/{$journal->slug}/entries/2025/7/11/substances-habits",
            [
                'alcohol' => 'moderate',
                'caffeine_cups' => 2,
                'nicotine' => 'no',
                'drugs' => 'no',
                'medications_supplements_submitted' => 1,
                'medications_supplements' => 'Vitamin D, Magnesium',
            ],
        );

        $response->assertRedirectContains("/journals/{$journal->slug}/entries/2025/7/11");
        $entry->refresh();
        $this->assertSame('moderate', $entry->moduleSubstancesHabits?->alcohol);
        $this->assertSame(2, $entry->moduleSubstancesHabits?->caffeineCupsInt());
        $this->assertSame(['Vitamin D', 'Magnesium'], $entry->moduleSubstancesHabits?->medicationsSupplementsList());

        $editPage = $this->actingAs($user)->get("/journals/{$journal->slug}/entries/2025/7/11/edit");
        $editPage->assertOk();
        $editPage->assertSee('Substances &amp; Habits', false);

        $this->actingAs($user)->put("/journals/{$journal->slug}/entries/2025/7/11/substances-habits/reset")
            ->assertRedirectContains("/journals/{$journal->slug}/entries/2025/7/11");

        $entry->refresh();
        $this->assertNull($entry->moduleSubstancesHabits);
    }
}
