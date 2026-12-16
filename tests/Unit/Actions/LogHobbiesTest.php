<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\LogHobbies;
use App\Actions\ResetHobbiesData;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LogHobbiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_logs_hobbies_types_duration_and_enjoyment(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
        ]);

        $entry = new LogHobbies(
            user: $user,
            entry: $entry,
            didHobbies: 'yes',
            hobbyTypes: ['music_instrument', 'tech_homelab', 'motorsport'],
            durationMinutes: 90,
            enjoyment: 'high',
        )->execute();

        $this->assertSame('yes', $entry->moduleHobbies?->did_hobbies);
        $this->assertSame(['music_instrument', 'tech_homelab', 'motorsport'], $entry->moduleHobbies?->hobby_types);
        $this->assertSame(90, $entry->moduleHobbies?->durationMinutesInt());
        $this->assertSame('high', $entry->moduleHobbies?->enjoyment);
    }

    #[Test]
    public function it_clears_details_when_did_hobbies_is_no_and_resets_cleanly(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
        ]);

        new LogHobbies(
            user: $user,
            entry: $entry,
            didHobbies: 'yes',
            hobbyTypes: ['gaming'],
            durationMinutes: 45,
            enjoyment: 'medium',
        )->execute();

        $entry = new LogHobbies(
            user: $user,
            entry: $entry,
            didHobbies: 'no',
        )->execute();

        $this->assertSame('no', $entry->moduleHobbies?->did_hobbies);
        $this->assertNull($entry->moduleHobbies?->hobby_types);
        $this->assertNull($entry->moduleHobbies?->durationMinutesInt());
        $this->assertNull($entry->moduleHobbies?->enjoyment);

        $entry = new ResetHobbiesData(user: $user, entry: $entry)->execute();
        $this->assertNull($entry->moduleHobbies);
    }

    #[Test]
    public function it_rejects_invalid_hobby_type(): void
    {
        $this->expectException(ValidationException::class);

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
        ]);

        new LogHobbies(
            user: $user,
            entry: $entry,
            hobbyTypes: ['unknown_hobby'],
        )->execute();
    }
}
