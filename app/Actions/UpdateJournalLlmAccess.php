<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\LlmAccessMode;
use App\Jobs\LogUserAction;
use App\Jobs\UpdateUserLastActivityDate;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

final readonly class UpdateJournalLlmAccess
{
    public function __construct(
        private User $user,
        private Journal $journal,
        private LlmAccessMode $mode,
    ) {}

    public function execute(): Journal
    {
        $this->validate();

        $this->journal->llm_access_mode = $this->mode;
        $this->journal->has_llm_access = $this->mode->canRead();
        $this->syncAccessKey();
        $this->journal->save();

        $this->logUserAction();
        $this->updateUserLastActivityDate();

        return $this->journal;
    }

    private function validate(): void
    {
        if ($this->journal->user_id !== $this->user->id) {
            throw new ModelNotFoundException('Journal not found');
        }
    }

    private function syncAccessKey(): void
    {
        if (!$this->mode->canRead()) {
            $this->journal->llm_access_key = null;

            return;
        }

        if ($this->journal->llm_access_key === null || $this->journal->llm_access_key === '') {
            $this->journal->llm_access_key = Str::random(64);
        }
    }

    private function logUserAction(): void
    {
        LogUserAction::dispatch(
            user: $this->user,
            journal: $this->journal,
            action: 'journal_llm_access_updated',
            description: sprintf('LLM access set to %s for journal %s', $this->mode->value, $this->journal->name),
        )->onQueue('low');
    }

    private function updateUserLastActivityDate(): void
    {
        UpdateUserLastActivityDate::dispatch($this->user)->onQueue('low');
    }
}
