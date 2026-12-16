<?php

declare(strict_types=1);

namespace App\Actions;

use App\Jobs\CheckPresenceOfContentInJournalEntry;
use App\Jobs\LogUserAction;
use App\Jobs\UpdateUserLastActivityDate;
use App\Models\JournalEntry;
use App\Models\ModuleHobbies;
use App\Models\User;
use App\Traits\PreventPastEntryEdits;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final readonly class LogHobbies
{
    use PreventPastEntryEdits;

    /**
     * @param  array<int, string>|null  $hobbyTypes
     */
    public function __construct(
        private User $user,
        private JournalEntry $entry,
        private ?string $didHobbies = null,
        private ?array $hobbyTypes = null,
        private ?int $durationMinutes = null,
        private ?string $enjoyment = null,
    ) {}

    public function execute(): JournalEntry
    {
        $this->validate();
        $this->log();
        $this->logUserAction();
        $this->updateUserLastActivityDate();
        $this->refreshContentPresenceStatus();

        $this->entry->load('moduleHobbies');

        return $this->entry;
    }

    private function validate(): void
    {
        if ($this->entry->journal->user_id !== $this->user->id) {
            throw new ModelNotFoundException('Journal entry not found');
        }

        $this->preventPastEditsAllowed($this->entry);

        if (
            $this->didHobbies === null
            && $this->hobbyTypes === null
            && $this->durationMinutes === null
            && $this->enjoyment === null
        ) {
            throw ValidationException::withMessages([
                'hobbies' => 'At least one hobbies field must be provided.',
            ]);
        }

        if ($this->didHobbies !== null && !in_array($this->didHobbies, ['yes', 'no'], true)) {
            throw ValidationException::withMessages([
                'did_hobbies' => 'Invalid hobbies status value.',
            ]);
        }

        if ($this->hobbyTypes !== null) {
            foreach ($this->hobbyTypes as $type) {
                if (!in_array($type, ModuleHobbies::HOBBY_TYPES, true)) {
                    throw ValidationException::withMessages([
                        'hobby_types' => 'Invalid hobby type value.',
                    ]);
                }
            }
        }

        if ($this->durationMinutes !== null && ($this->durationMinutes < 0 || $this->durationMinutes > 1440)) {
            throw ValidationException::withMessages([
                'duration_minutes' => 'Duration minutes must be between 0 and 1440.',
            ]);
        }

        if ($this->enjoyment !== null && !in_array($this->enjoyment, ModuleHobbies::ENJOYMENT_VALUES, true)) {
            throw ValidationException::withMessages([
                'enjoyment' => 'Invalid enjoyment value.',
            ]);
        }
    }

    private function log(): void
    {
        $module = $this->entry
            ->moduleHobbies()
            ->firstOrCreate(
                ['journal_entry_id' => $this->entry->id],
            );

        if ($this->didHobbies === 'no') {
            $module->did_hobbies = 'no';
            $module->hobby_types = null;
            $module->duration_minutes = null;
            $module->enjoyment = null;
            $module->save();

            return;
        }

        if ($this->didHobbies !== null) {
            $module->did_hobbies = $this->didHobbies;
        }

        if ($this->hobbyTypes !== null) {
            $uniqueTypes = array_values(array_unique($this->hobbyTypes));
            $module->hobby_types = $uniqueTypes !== [] ? $uniqueTypes : null;

            if ($uniqueTypes !== [] && $module->did_hobbies === null) {
                $module->did_hobbies = 'yes';
            }
        }

        if ($this->durationMinutes !== null) {
            $module->duration_minutes = (string) $this->durationMinutes;

            if ($this->durationMinutes > 0 && $module->did_hobbies === null) {
                $module->did_hobbies = 'yes';
            }
        }

        if ($this->enjoyment !== null) {
            $module->enjoyment = $this->enjoyment;

            if ($module->did_hobbies === null) {
                $module->did_hobbies = 'yes';
            }
        }

        $module->save();
    }

    private function logUserAction(): void
    {
        LogUserAction::dispatch(
            user: $this->user,
            journal: $this->entry->journal,
            action: 'hobbies_logged',
            description: 'Logged hobbies for ' . $this->entry->getDate(),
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
