<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\LogPeopleTags;
use App\Actions\ResetPeopleTagsData;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\JournalTag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LogPeopleTagsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_indexes_people_and_tags_deduplicates_case_insensitively_and_prunes_orphans(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);
        $entry1 = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 3,
            'day' => 1,
        ]);
        $entry2 = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 3,
            'day' => 2,
        ]);

        $entry1 = new LogPeopleTags(
            user: $user,
            entry: $entry1,
            people: ['Marco Rossi', 'Sara', 'marco rossi'],
            tags: ['#concerto', 'pista', 'emergenza-server'],
        )->execute();

        $this->assertSame(['Marco Rossi', 'Sara'], $entry1->people->pluck('name')->sort()->values()->all());
        $this->assertSame(['concerto', 'emergenza-server', 'pista'], $entry1->tags->pluck('name')->sort()->values()->all());

        // Second entry reuses existing indexed person/tag rows (case-insensitive)
        $entry2 = new LogPeopleTags(
            user: $user,
            entry: $entry2,
            addPeople: ['marco rossi'],
            addTags: ['CONCERTO', 'vacanza'],
        )->execute();

        $this->assertSame(2, JournalPerson::query()->where('journal_id', $journal->id)->count());
        $this->assertSame(4, JournalTag::query()->where('journal_id', $journal->id)->count());
        $this->assertSame(['Marco Rossi'], $entry2->people->pluck('name')->all());

        // Reset entry1: Sara, pista, emergenza-server become orphans and are pruned, while Marco Rossi & concerto stay (used by entry2)
        $entry1 = new ResetPeopleTagsData(user: $user, entry: $entry1)->execute();
        $this->assertCount(0, $entry1->people);
        $this->assertCount(0, $entry1->tags);
        $this->assertSame(['Marco Rossi'], JournalPerson::query()->where('journal_id', $journal->id)->pluck('name')->all());
        $this->assertSame(['concerto', 'vacanza'], JournalTag::query()->where('journal_id', $journal->id)->orderBy('name')->pluck('name')->all());
    }
}
