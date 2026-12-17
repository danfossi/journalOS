<?php

declare(strict_types=1);

namespace App\Actions;

use App\Jobs\CheckPresenceOfContentInJournalEntry;
use App\Jobs\LogUserAction;
use App\Jobs\UpdateUserLastActivityDate;
use App\Models\JournalEntry;
use App\Models\ModuleHealth;
use App\Models\User;
use App\Traits\PreventPastEntryEdits;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final readonly class LogHealth
{
    use PreventPastEntryEdits;

    /**
     * @param  array<int, string>|null  $reportedSymptoms
     */
    public function __construct(
        private User $user,
        private JournalEntry $entry,
        private ?string $health = null,
        private ?string $subjectiveFatigue = null,
        private ?string $painDiscomfort = null,
        private ?array $reportedSymptoms = null,
        private ?string $illnessEvent = null,
    ) {}

    public function execute(): JournalEntry
    {
        $this->validate();
        $this->log();
        $this->logUserAction();
        $this->updateUserLastActivityDate();
        $this->refreshContentPresenceStatus();

        $this->entry->load('moduleHealth');

        return $this->entry;
    }

    private function validate(): void
    {
        if ($this->entry->journal->user_id !== $this->user->id) {
            throw new ModelNotFoundException('Journal entry not found');
        }

        $this->preventPastEditsAllowed($this->entry);

        if (
            $this->health === null
            && $this->subjectiveFatigue === null
            && $this->painDiscomfort === null
            && $this->reportedSymptoms === null
            && $this->illnessEvent === null
        ) {
            throw ValidationException::withMessages([
                'health' => 'At least one health value is required.',
            ]);
        }

        if ($this->health !== null && !in_array($this->health, ModuleHealth::HEALTH_VALUES, true)) {
            throw ValidationException::withMessages([
                'health' => 'Invalid health value.',
            ]);
        }

        if ($this->subjectiveFatigue !== null && !in_array($this->subjectiveFatigue, ModuleHealth::FATIGUE_LEVELS, true)) {
            throw ValidationException::withMessages([
                'subjective_fatigue' => 'Invalid subjective fatigue value.',
            ]);
        }
    }

    private function log(): void
    {
        $moduleHealth = $this->entry
            ->moduleHealth()
            ->firstOrCreate(
                ['journal_entry_id' => $this->entry->id],
            );

        if ($this->health !== null) {
            $moduleHealth->health = $this->health;
        }
        if ($this->subjectiveFatigue !== null) {
            $moduleHealth->subjective_fatigue = $this->subjectiveFatigue;
        }
        if ($this->painDiscomfort !== null) {
            $moduleHealth->pain_discomfort = $this->painDiscomfort;
        }
        if ($this->reportedSymptoms !== null) {
            $moduleHealth->reported_symptoms = $this->reportedSymptoms;
        }
        if ($this->illnessEvent !== null) {
            $moduleHealth->illness_event = $this->illnessEvent;
        }
        $moduleHealth->save();
    }

    private function logUserAction(): void
    {
        LogUserAction::dispatch(
            user: $this->user,
            journal: $this->entry->journal,
            action: 'health_logged',
            description: 'Logged health for ' . $this->entry->getDate(),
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
