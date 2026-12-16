<?php

declare(strict_types=1);

namespace Tests\Feature\Controllers\App\Journals;

use App\Actions\LogNotes;
use App\Actions\LogPeopleTags;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleMood;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class JournalSearchControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_renders_search_results_with_highlighted_snippets_and_entry_links(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2025,
            'month' => 9,
            'day' => 14,
        ]);

        new LogNotes($user, $entry, 'Giornata in pista a Monza fantastica!')->execute();
        ModuleMood::factory()->create(['journal_entry_id' => $entry->id, 'mood' => 'great']);
        new LogPeopleTags($user, $entry, people: ['Luca'], tags: ['pista'])->execute();

        $response = $this->actingAs($user)->get(
            "/journals/{$journal->slug}/search?q=Monza&mood=great&tags=pista&people=Luca",
        );

        $response->assertOk();
        $response->assertSee('2025-09-14');
        $response->assertSee('<mark', false);
        $response->assertSee('Monza', false);
        $response->assertSee("#pista", false);
        $response->assertSee("/journals/{$journal->slug}/entries/2025/9/14", false);
    }

    #[Test]
    public function it_forbids_searching_another_users_journal(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $owner->id,
        ]);

        $this->actingAs($other)
            ->get("/journals/{$journal->slug}/search?q=test")
            ->assertNotFound();
    }
}
