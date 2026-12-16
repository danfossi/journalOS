<?php

declare(strict_types=1);

namespace App\Actions;

use App\Jobs\CheckPresenceOfContentInJournalEntry;
use App\Jobs\LogUserAction;
use App\Jobs\UpdateUserLastActivityDate;
use App\Models\JournalEntry;
use App\Models\ModulePhysicalActivity;
use App\Models\User;
use App\Traits\PreventPastEntryEdits;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final readonly class LogPhysicalActivity
{
    use PreventPastEntryEdits;

    /**
     * @param  array<int, string>|null  $activityTypes
     */
    public function __construct(
        private User $user,
        private JournalEntry $entry,
        private ?string $hasDonePhysicalActivity,
        private ?string $activityType,
        private ?string $activityIntensity,
        private ?array $activityTypes = null,
        private ?int $durationMinutes = null,
    ) {}

    public function execute(): JournalEntry
    {
        $this->validate();
        $this->log();
        $this->logUserAction();
        $this->updateUserLastActivityDate();
        $this->refreshContentPresenceStatus();

        $this->entry->load('modulePhysicalActivity');

        return $this->entry;
    }

    private function validate(): void
    {
        if ($this->entry->journal->user_id !== $this->user->id) {
            throw new ModelNotFoundException('Journal entry not found');
        }

        $this->preventPastEditsAllowed($this->entry);

        if ($this->hasDonePhysicalActivity !== null && !in_array($this->hasDonePhysicalActivity, ['yes', 'no'], true)) {
            throw ValidationException::withMessages([
                'has_done_physical_activity' => 'Invalid physical activity status value.',
            ]);
        }

        if (
            $this->activityType !== null
            && !in_array($this->activityType, ModulePhysicalActivity::ACTIVITY_TYPES, true)
        ) {
            throw ValidationException::withMessages([
                'activity_type' => 'Invalid activity type value.',
            ]);
        }

        if ($this->activityTypes !== null) {
            foreach ($this->activityTypes as $type) {
                if (!is_string($type) || !in_array($type, ModulePhysicalActivity::ACTIVITY_TYPES, true)) {
                    throw ValidationException::withMessages([
                        'activity_types' => 'Invalid activity type value.',
                    ]);
                }
            }
        }

        if (
            $this->activityIntensity !== null
            && !in_array($this->activityIntensity, ModulePhysicalActivity::ACTIVITY_INTENSITIES, true)
        ) {
            throw ValidationException::withMessages([
                'activity_intensity' => 'Invalid activity intensity value.',
            ]);
        }

        if ($this->durationMinutes !== null && ($this->durationMinutes < 0 || $this->durationMinutes > 1440)) {
            throw ValidationException::withMessages([
                'duration_minutes' => 'Duration minutes must be between 0 and 1440.',
            ]);
        }
    }

    private function log(): void
    {
        $modulePhysicalActivity = $this->entry
            ->modulePhysicalActivity()
            ->firstOrCreate(
                ['journal_entry_id' => $this->entry->id],
            );

        if ($this->hasDonePhysicalActivity !== null) {
            $modulePhysicalActivity->has_done_physical_activity = $this->hasDonePhysicalActivity;
        }

        if ($this->activityTypes !== null) {
            $uniqueTypes = array_values(array_unique($this->activityTypes));
            $modulePhysicalActivity->activity_types = $uniqueTypes !== [] ? $uniqueTypes : null;
            $modulePhysicalActivity->activity_type = $uniqueTypes[0] ?? null;
        } elseif ($this->activityType !== null) {
            $modulePhysicalActivity->activity_type = $this->activityType;
            $modulePhysicalActivity->activity_types = [$this->activityType];
        }

        if ($this->activityIntensity !== null) {
            $modulePhysicalActivity->activity_intensity = $this->activityIntensity;
        }

        if ($this->durationMinutes !== null) {
            $modulePhysicalActivity->duration_minutes = (string) $this->durationMinutes;
        }

        $modulePhysicalActivity->save();
    }

    private function logUserAction(): void
    {
        LogUserAction::dispatch(
            user: $this->user,
            journal: $this->entry->journal,
            action: 'physical_activity_logged',
            description: 'Logged physical activity for ' . $this->entry->getDate(),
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
