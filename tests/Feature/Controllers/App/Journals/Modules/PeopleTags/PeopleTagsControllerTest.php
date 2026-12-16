<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Journals\Modules\PeopleTags;

use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\Layout;
use App\Models\LayoutModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PeopleTagsControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_adds_removes_and_resets_people_and_tags_with_autocomplete(): void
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
            'module_key' => 'people_tags',
            'column_number' => 1,
            'position' => 1,
        ]);
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'layout_id' => $layout->id,
            'year' => 2025,
            'month' => 7,
            'day' => 12,
        ]);

        $this->actingAs($user)->put(
            "/journals/{$journal->slug}/entries/2025/7/12/people-tags",
            [
                'add_person' => 'Luca, Elena',
                'add_tag' => '#concerto, pista',
            ],
        )->assertRedirectContains("/journals/{$journal->slug}/entries/2025/7/12");

        $entry->refresh();
        $this->assertSame(['Elena', 'Luca'], $entry->people->pluck('name')->sort()->values()->all());
        $this->assertSame(['concerto', 'pista'], $entry->tags->pluck('name')->sort()->values()->all());

        $editPage = $this->actingAs($user)->get("/journals/{$journal->slug}/entries/2025/7/12/edit");
        $editPage->assertOk();
        $editPage->assertSee('People &amp; Tags', false);
        $editPage->assertSee('journal-people-suggestions', false);
        $editPage->assertSee('#concerto', false);

        $this->actingAs($user)->put(
            "/journals/{$journal->slug}/entries/2025/7/12/people-tags",
            ['remove_person' => 'Elena', 'remove_tag' => 'pista'],
        )->assertRedirectContains("/journals/{$journal->slug}/entries/2025/7/12");

        $entry->refresh();
        $this->assertSame(['Luca'], $entry->people->pluck('name')->all());
        $this->assertSame(['concerto'], $entry->tags->pluck('name')->all());

        $this->actingAs($user)->put("/journals/{$journal->slug}/entries/2025/7/12/people-tags/reset")
            ->assertRedirectContains("/journals/{$journal->slug}/entries/2025/7/12");

        $entry->refresh();
        $this->assertCount(0, $entry->people);
        $this->assertCount(0, $entry->tags);
    }
}
