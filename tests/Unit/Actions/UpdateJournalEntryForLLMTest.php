<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\UpdateJournalEntryForLLM;
use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class UpdateJournalEntryForLLMTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_creates_and_updates_notes_modules_and_books(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'write-key-123',
        ]);

        $entry = new UpdateJournalEntryForLLM(
            journal: $journal,
            year: 2026,
            month: 1,
            day: 27,
            notes: 'Finished the milestone today.',
            modules: [
                'sleep' => [
                    'bedtime' => '23:15',
                    'wake_up_time' => '07:00',
                ],
                'mood' => [
                    'mood' => 'great',
                ],
                'energy' => [
                    'energy' => 'high',
                ],
                'work' => [
                    'worked' => true,
                    'work_mode' => 'remote',
                    'work_load' => 'medium',
                ],
                'travel' => [
                    'has_traveled_today' => 'yes',
                    'travel_mode' => ['train', 'walk'],
                ],
                'shopping' => [
                    'has_shopped_today' => 'yes',
                    'shopping_type' => ['groceries'],
                    'shopping_intent' => 'planned',
                ],
                'reading' => [
                    'did_read_today' => 'yes',
                    'reading_amount' => 'one solid session',
                    'add_books' => [
                        ['name' => 'Dune', 'status' => 'started'],
                    ],
                ],
                'day-type' => [
                    'day_type' => 'workday',
                ],
            ],
        )->execute();

        $this->assertSame(2026, $entry->year);
        $this->assertSame(1, $entry->month);
        $this->assertSame(27, $entry->day);
        $this->assertStringContainsString('Finished the milestone today.', (string) $entry->richTextNotes?->body?->toPlainText());
        $this->assertSame('23:15', $entry->moduleSleep?->bedtime);
        $this->assertSame('07:00', $entry->moduleSleep?->wake_up_time);
        $this->assertSame('great', $entry->moduleMood?->mood);
        $this->assertSame('high', $entry->moduleEnergy?->energy);
        $this->assertSame('yes', $entry->moduleWork?->worked);
        $this->assertSame('remote', $entry->moduleWork?->work_mode);
        $this->assertSame('yes', $entry->moduleTravel?->has_traveled_today);
        $this->assertSame(['train', 'walk'], $entry->moduleTravel?->travel_mode);
        $this->assertSame('yes', $entry->moduleShopping?->has_shopped_today);
        $this->assertSame(['groceries'], $entry->moduleShopping?->shopping_type);
        $this->assertSame('yes', $entry->moduleReading?->did_read_today);
        $this->assertSame('workday', $entry->moduleDayType?->day_type);
        $this->assertCount(1, $entry->books);
        $this->assertSame('Dune', $entry->books->first()?->name);
        $this->assertSame('started', $entry->books->first()?->pivot?->status);
    }

    #[Test]
    public function it_appends_and_resets_notes_and_resets_modules(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'write-key-123',
        ]);

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: 2026,
            month: 1,
            day: 27,
            notes: 'Morning note.',
            modules: [
                'mood' => ['mood' => 'good'],
            ],
            addBooks: ['Dune'],
        )->execute();

        $appended = new UpdateJournalEntryForLLM(
            journal: $journal,
            year: 2026,
            month: 1,
            day: 27,
            notes: 'Evening note.',
            appendNotes: true,
            resetModules: ['mood'],
            removeBooks: ['Dune'],
        )->execute();

        $plainNotes = (string) $appended->richTextNotes?->body?->toPlainText();
        $this->assertStringContainsString('Morning note.', $plainNotes);
        $this->assertStringContainsString('Evening note.', $plainNotes);
        $this->assertNull($appended->moduleMood);
        $this->assertCount(0, $appended->books);

        $cleared = new UpdateJournalEntryForLLM(
            journal: $journal,
            year: 2026,
            month: 1,
            day: 27,
            resetNotes: true,
        )->execute();

        $this->assertSame('', mb_trim((string) $cleared->richTextNotes?->body?->toPlainText()));
    }

    #[Test]
    public function it_rejects_writes_when_journal_is_read_only(): void
    {
        $this->expectException(AuthorizationException::class);

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'read-key-123',
        ]);

        new UpdateJournalEntryForLLM(
            journal: $journal,
            year: 2026,
            month: 1,
            day: 27,
            notes: 'Should fail.',
        )->execute();
    }

    #[Test]
    public function it_rejects_past_entry_writes_when_past_editing_is_disabled_without_creating_entry(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'can_edit_past' => false,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'write-key-123',
        ]);

        $pastDate = now()->subDays(15);

        try {
            new UpdateJournalEntryForLLM(
                journal: $journal,
                year: $pastDate->year,
                month: $pastDate->month,
                day: $pastDate->day,
                notes: 'Too old to edit.',
            )->execute();

            $this->fail('Expected AuthorizationException to be thrown.');
        } catch (AuthorizationException) {
            $this->assertSame(0, JournalEntry::query()->where('journal_id', $journal->id)->count());
        }
    }

    #[Test]
    public function it_rolls_back_atomically_when_any_module_field_is_invalid(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'write-key-123',
        ]);

        try {
            new UpdateJournalEntryForLLM(
                journal: $journal,
                year: 2026,
                month: 1,
                day: 27,
                notes: 'Should not be persisted.',
                modules: [
                    'mood' => ['mood' => 'invalid-mood'],
                ],
            )->execute();

            $this->fail('Expected ValidationException to be thrown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('modules.mood.mood', $e->errors());
            $this->assertSame(0, JournalEntry::query()->where('journal_id', $journal->id)->count());
        }
    }

    #[Test]
    public function it_updates_extended_hygiene_sleep_and_physical_activity_fields(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'write-key-123',
        ]);

        $entry = new UpdateJournalEntryForLLM(
            journal: $journal,
            year: 2026,
            month: 2,
            day: 10,
            modules: [
                'hygiene' => [
                    'brushed_teeth' => 'both',
                ],
                'sleep' => [
                    'bedtime' => '23:00',
                    'wake_up_time' => '07:00',
                    'sleep_quality' => 'good',
                    'awakenings' => '0',
                    'nap_minutes' => 20,
                ],
                'physical_activity' => [
                    'has_done_physical_activity' => 'yes',
                    'activity_types' => ['weights', 'calisthenics', 'motorsport'],
                    'activity_intensity' => 'intense',
                    'duration_minutes' => 90,
                ],
            ],
        )->execute();

        $this->assertSame('both', $entry->moduleHygiene?->brushed_teeth);
        $this->assertSame('good', $entry->moduleSleep?->sleep_quality);
        $this->assertSame('0', $entry->moduleSleep?->awakenings);
        $this->assertSame(20, $entry->moduleSleep?->napMinutesInt());
        $this->assertSame(['weights', 'calisthenics', 'motorsport'], $entry->modulePhysicalActivity?->resolvedActivityTypes());
        $this->assertSame(90, $entry->modulePhysicalActivity?->durationMinutesInt());
    }

    #[Test]
    public function it_rejects_out_of_bounds_integer_fields(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'write-key-123',
        ]);

        try {
            new UpdateJournalEntryForLLM(
                journal: $journal,
                year: 2026,
                month: 2,
                day: 10,
                modules: [
                    'sleep' => [
                        'nap_minutes' => 2000,
                    ],
                ],
            )->execute();

            $this->fail('Expected ValidationException to be thrown.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('modules.sleep.nap_minutes', $e->errors());
        }
    }
}
