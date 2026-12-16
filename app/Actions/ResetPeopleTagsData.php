<?php

declare(strict_types=1);

namespace App\Actions;

use App\Jobs\CheckPresenceOfContentInJournalEntry;
use App\Jobs\LogUserAction;
use App\Jobs\UpdateUserLastActivityDate;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\JournalTag;
use App\Models\User;
use App\Traits\PreventPastEntryEdits;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final readonly class ResetPeopleTagsData
{
    use PreventPastEntryEdits;

    public function __construct(
        private User $user,
        private JournalEntry $entry,
    ) {}

    public function execute(): JournalEntry
    {
        $this->validate();

        DB::transaction(function (): void {
            $personIds = $this->entry->people()->pluck('journal_people.id')->all();
            $tagIds = $this->entry->tags()->pluck('journal_tags.id')->all();

            $this->entry->people()->detach();
            $this->entry->tags()->detach();

            if ($personIds !== []) {
                JournalPerson::query()
                    ->where('journal_id', $this->entry->journal_id)
                    ->whereIn('id', $personIds)
                    ->doesntHave('entries')
                    ->delete();
            }

            if ($tagIds !== []) {
                JournalTag::query()
                    ->where('journal_id', $this->entry->journal_id)
                    ->whereIn('id', $tagIds)
                    ->doesntHave('entries')
                    ->delete();
            }
        });

        $this->logUserAction();
        $this->updateUserLastActivityDate();
        $this->refreshContentPresenceStatus();

        $this->entry->load(['people', 'tags']);

        return $this->entry;
    }

    private function validate(): void
    {
        if ($this->entry->journal->user_id !== $this->user->id) {
            throw new ModelNotFoundException('Journal entry not found');
        }

        $this->preventPastEditsAllowed($this->entry);
    }

    private function logUserAction(): void
    {
        LogUserAction::dispatch(
            user: $this->user,
            journal: $this->entry->journal,
            action: 'people_tags_reset',
            description: 'Reset people & tags for ' . $this->entry->getDate(),
        )->onQueue('low');
    }

    private function updateUserLastActivityDate(): void
    {
        UpdateUserLastActivityDate::dispatch($this->user)->onQueue('low');
    }

    private function refreshContentPresenceStatus(): void
    {
        CheckPresenceOfContentInJournalEntry::dispatch($this->entry)->onQueue('low');
    }
}
