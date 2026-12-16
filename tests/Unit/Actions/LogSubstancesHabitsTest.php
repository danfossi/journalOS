<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\LogSubstancesHabits;
use App\Actions\ResetSubstancesHabitsData;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LogSubstancesHabitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_logs_substances_habits_with_string_and_array_medications(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
        ]);

        $entry = new LogSubstancesHabits(
            user: $user,
            entry: $entry,
            alcohol: 'light',
            caffeineCups: 3,
            nicotine: 'no',
            medicationsSupplements: 'Vitamin D, Magnesium, vitamin d',
            drugs: 'no',
        )->execute();

        $this->assertSame('light', $entry->moduleSubstancesHabits?->alcohol);
        $this->assertSame(3, $entry->moduleSubstancesHabits?->caffeineCupsInt());
        $this->assertSame('no', $entry->moduleSubstancesHabits?->nicotine);
        $this->assertSame(['Vitamin D', 'Magnesium'], $entry->moduleSubstancesHabits?->medicationsSupplementsList());
        $this->assertSame('no', $entry->moduleSubstancesHabits?->drugs);

        $entry = new LogSubstancesHabits(
            user: $user,
            entry: $entry,
            medicationsSupplements: ['Creatine', 'Omega-3'],
        )->execute();

        $this->assertSame(['Creatine', 'Omega-3'], $entry->moduleSubstancesHabits?->medicationsSupplementsList());

        $entry = new ResetSubstancesHabitsData(user: $user, entry: $entry)->execute();
        $this->assertNull($entry->moduleSubstancesHabits);
    }

    #[Test]
    public function it_rejects_negative_caffeine_cups(): void
    {
        $this->expectException(ValidationException::class);

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
        ]);

        new LogSubstancesHabits(
            user: $user,
            entry: $entry,
            caffeineCups: -1,
        )->execute();
    }
}
