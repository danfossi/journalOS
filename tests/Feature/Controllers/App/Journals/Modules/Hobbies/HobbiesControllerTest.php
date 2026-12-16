<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Journals\Modules\Hobbies;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\Layout;
use App\Models\LayoutModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class HobbiesControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_updates_and_resets_hobbies_via_web_and_renders_in_layout(): void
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
            'module_key' => 'hobbies',
            'column_number' => 1,
            'position' => 1,
        ]);
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'layout_id' => $layout->id,
            'year' => 2025,
            'month' => 7,
            'day' => 10,
        ]);

        $response = $this->actingAs($user)->put(
            "/journals/{$journal->slug}/entries/2025/7/10/hobbies",
            [
                'did_hobbies' => 'yes',
                'hobby_types_submitted' => 1,
                'hobby_types' => ['concerts_live', 'tech_homelab'],
                'duration_minutes' => 120,
                'enjoyment' => 'high',
            ],
        );

        $response->assertRedirectContains("/journals/{$journal->slug}/entries/2025/7/10");
        $entry->refresh();
        $this->assertSame(['concerts_live', 'tech_homelab'], $entry->moduleHobbies?->hobby_types);
        $this->assertSame(120, $entry->moduleHobbies?->durationMinutesInt());
        $this->assertSame('high', $entry->moduleHobbies?->enjoyment);

        $editPage = $this->actingAs($user)->get("/journals/{$journal->slug}/entries/2025/7/10/edit");
        $editPage->assertOk();
        $editPage->assertSee('Hobbies &amp; Leisure', false);

        $this->actingAs($user)->put("/journals/{$journal->slug}/entries/2025/7/10/hobbies/reset")
            ->assertRedirectContains("/journals/{$journal->slug}/entries/2025/7/10");

        $entry->refresh();
        $this->assertNull($entry->moduleHobbies);
    }
}
