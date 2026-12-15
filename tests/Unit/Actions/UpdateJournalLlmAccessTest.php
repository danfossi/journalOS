<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\UpdateJournalLlmAccess;
use App\Enums\LlmAccessMode;
use App\Jobs\LogUserAction;
use App\Jobs\UpdateUserLastActivityDate;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class UpdateJournalLlmAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_enables_read_only_llm_access_and_generates_key(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => false,
            'llm_access_mode' => LlmAccessMode::NONE,
            'llm_access_key' => null,
        ]);

        $updatedJournal = new UpdateJournalLlmAccess(
            user: $user,
            journal: $journal,
            mode: LlmAccessMode::READ,
        )->execute();

        $this->assertTrue($updatedJournal->has_llm_access);
        $this->assertSame(LlmAccessMode::READ, $updatedJournal->llm_access_mode);
        $this->assertTrue($updatedJournal->canLlmRead());
        $this->assertFalse($updatedJournal->canLlmWrite());
        $this->assertNotNull($updatedJournal->llm_access_key);
        $this->assertSame(64, mb_strlen($updatedJournal->llm_access_key));

        $this->assertDatabaseHas('journals', [
            'id' => $journal->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ->value,
        ]);

        Queue::assertPushedOn(
            queue: 'low',
            job: LogUserAction::class,
            callback: fn(LogUserAction $job): bool => (
                $job->action === 'journal_llm_access_updated'
                && $job->user->is($user)
                && $job->journal?->is($journal)
            ),
        );

        Queue::assertPushedOn(
            queue: 'low',
            job: UpdateUserLastActivityDate::class,
            callback: fn(UpdateUserLastActivityDate $job): bool => $job->user->is($user),
        );
    }

    #[Test]
    public function it_preserves_access_key_when_switching_between_read_and_read_write(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => 'existing-secret-key',
        ]);

        $upgradedJournal = new UpdateJournalLlmAccess(
            user: $user,
            journal: $journal,
            mode: LlmAccessMode::READ_WRITE,
        )->execute();

        $this->assertTrue($upgradedJournal->canLlmRead());
        $this->assertTrue($upgradedJournal->canLlmWrite());
        $this->assertSame(LlmAccessMode::READ_WRITE, $upgradedJournal->llm_access_mode);
        $this->assertSame('existing-secret-key', $upgradedJournal->llm_access_key);

        $downgradedJournal = new UpdateJournalLlmAccess(
            user: $user,
            journal: $upgradedJournal,
            mode: LlmAccessMode::READ,
        )->execute();

        $this->assertTrue($downgradedJournal->canLlmRead());
        $this->assertFalse($downgradedJournal->canLlmWrite());
        $this->assertSame(LlmAccessMode::READ, $downgradedJournal->llm_access_mode);
        $this->assertSame('existing-secret-key', $downgradedJournal->llm_access_key);
    }

    #[Test]
    public function it_clears_access_key_when_disabling_llm_access(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'existing-secret-key',
        ]);

        $updatedJournal = new UpdateJournalLlmAccess(
            user: $user,
            journal: $journal,
            mode: LlmAccessMode::NONE,
        )->execute();

        $this->assertFalse($updatedJournal->has_llm_access);
        $this->assertSame(LlmAccessMode::NONE, $updatedJournal->llm_access_mode);
        $this->assertFalse($updatedJournal->canLlmRead());
        $this->assertFalse($updatedJournal->canLlmWrite());
        $this->assertNull($updatedJournal->llm_access_key);

        $this->assertDatabaseHas('journals', [
            'id' => $journal->id,
            'has_llm_access' => false,
            'llm_access_mode' => LlmAccessMode::NONE->value,
            'llm_access_key' => null,
        ]);
    }

    #[Test]
    public function it_throws_when_journal_does_not_belong_to_user(): void
    {
        $this->expectException(ModelNotFoundException::class);

        $user = User::factory()->create();
        $journal = Journal::factory()->create();

        new UpdateJournalLlmAccess(
            user: $user,
            journal: $journal,
            mode: LlmAccessMode::READ_WRITE,
        )->execute();
    }
}
