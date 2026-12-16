<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\BulkUpdateJournalEntriesForLLM;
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

final class BulkUpdateJournalEntriesForLLMTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_bulk_updates_multiple_entries_and_reports_per_entry_errors(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'bulk-key-123',
        ]);

        $result = new BulkUpdateJournalEntriesForLLM(
            journal: $journal,
            entries: [
                [
                    'date' => '2026-01-10',
                    'notes' => 'Day one note.',
                    'modules' => ['mood' => ['mood' => 'great']],
                ],
                [
                    'year' => 2026,
                    'month' => 1,
                    'day' => 11,
                    'modules' => ['mood' => ['mood' => 'invalid-value']],
                ],
                [
                    'date' => '2026-01-12',
                    'modules' => [
                        'hobbies' => ['did_hobbies' => 'yes', 'hobby_types' => ['gaming']],
                        'people_tags' => ['people' => ['Marco'], 'tags' => ['pista']],
                    ],
                ],
            ],
            atomic: false,
        )->execute();

        $this->assertSame(3, $result['total']);
        $this->assertSame(2, $result['succeeded']);
        $this->assertSame(1, $result['failed']);
        $this->assertSame('ok', $result['results'][0]['status']);
        $this->assertSame('error', $result['results'][1]['status']);
        $this->assertSame(422, $result['results'][1]['code']);
        $this->assertSame('ok', $result['results'][2]['status']);
        $this->assertSame(2, JournalEntry::query()->where('journal_id', $journal->id)->count());
    }

    #[Test]
    public function it_rolls_back_all_entries_when_atomic_mode_encounters_an_error(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'bulk-key-atomic',
        ]);

        try {
            new BulkUpdateJournalEntriesForLLM(
                journal: $journal,
                entries: [
                    ['date' => '2026-02-01', 'modules' => ['mood' => ['mood' => 'good']]],
                    ['date' => '2026-02-02', 'modules' => ['mood' => ['mood' => 'nope']]],
                ],
                atomic: true,
            )->execute();

            $this->fail('Expected ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('entries.1.modules.mood.mood', $e->errors());
            $this->assertSame(0, JournalEntry::query()->where('journal_id', $journal->id)->count());
        }
    }

    #[Test]
    public function it_rejects_more_than_100_entries_or_read_only_journals(): void
    {
        $user = User::factory()->create();
        $rwJournal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'bulk-key-limit',
        ]);

        $tooMany = array_fill(0, 101, ['date' => '2026-01-01', 'notes' => 'x']);
        try {
            new BulkUpdateJournalEntriesForLLM($rwJournal, $tooMany)->execute();
            $this->fail('Expected ValidationException for >100 entries.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('entries', $e->errors());
        }

        $roJournal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'bulk-key-ro',
        ]);

        $this->expectException(AuthorizationException::class);
        new BulkUpdateJournalEntriesForLLM($roJournal, [['date' => '2026-01-01', 'notes' => 'x']])->execute();
    }
}
