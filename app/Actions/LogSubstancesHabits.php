<?php

declare(strict_types=1);

namespace App\Actions;

use App\Helpers\TextSanitizer;
use App\Jobs\CheckPresenceOfContentInJournalEntry;
use App\Jobs\LogUserAction;
use App\Jobs\UpdateUserLastActivityDate;
use App\Models\JournalEntry;
use App\Models\ModuleSubstancesHabits;
use App\Models\User;
use App\Traits\PreventPastEntryEdits;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

final readonly class LogSubstancesHabits
{
    use PreventPastEntryEdits;

    /**
     * @param  array<int, string>|string|null  $medicationsSupplements
     */
    public function __construct(
        private User $user,
        private JournalEntry $entry,
        private ?string $alcohol = null,
        private ?int $caffeineCups = null,
        private ?string $nicotine = null,
        private array|string|null $medicationsSupplements = null,
        private ?string $drugs = null,
        private bool $clearMedicationsSupplements = false,
    ) {}

    public function execute(): JournalEntry
    {
        $normalizedMedications = $this->validateAndNormalizeMedications();
        $this->log($normalizedMedications);
        $this->logUserAction();
        $this->updateUserLastActivityDate();
        $this->refreshContentPresenceStatus();

        $this->entry->load('moduleSubstancesHabits');

        return $this->entry;
    }

    /**
     * @return array<int, string>|null
     */
    private function validateAndNormalizeMedications(): ?array
    {
        if ($this->entry->journal->user_id !== $this->user->id) {
            throw new ModelNotFoundException('Journal entry not found');
        }

        $this->preventPastEditsAllowed($this->entry);

        if (
            $this->alcohol === null
            && $this->caffeineCups === null
            && $this->nicotine === null
            && $this->medicationsSupplements === null
            && $this->drugs === null
            && !$this->clearMedicationsSupplements
        ) {
            throw ValidationException::withMessages([
                'substances_habits' => 'At least one substances & habits field must be provided.',
            ]);
        }

        if ($this->alcohol !== null && !in_array($this->alcohol, ModuleSubstancesHabits::ALCOHOL_VALUES, true)) {
            throw ValidationException::withMessages([
                'alcohol' => 'Invalid alcohol value.',
            ]);
        }

        if ($this->caffeineCups !== null && ($this->caffeineCups < 0 || $this->caffeineCups > 50)) {
            throw ValidationException::withMessages([
                'caffeine_cups' => 'Caffeine cups must be between 0 and 50.',
            ]);
        }

        if ($this->nicotine !== null && !in_array($this->nicotine, ModuleSubstancesHabits::NICOTINE_VALUES, true)) {
            throw ValidationException::withMessages([
                'nicotine' => 'Invalid nicotine value.',
            ]);
        }

        if ($this->drugs !== null && !in_array($this->drugs, ModuleSubstancesHabits::DRUGS_VALUES, true)) {
            throw ValidationException::withMessages([
                'drugs' => 'Invalid drugs value.',
            ]);
        }

        if ($this->clearMedicationsSupplements) {
            return [];
        }

        if ($this->medicationsSupplements === null) {
            return null;
        }

        $rawItems = is_string($this->medicationsSupplements)
            ? (preg_split('/[,;\n]+/u', $this->medicationsSupplements) ?: [])
            : $this->medicationsSupplements;

        $normalized = [];
        $seen = [];

        foreach ($rawItems as $rawItem) {
            if (!is_string($rawItem)) {
                throw ValidationException::withMessages([
                    'medications_supplements' => 'Each medication or supplement must be a string.',
                ]);
            }

            $clean = TextSanitizer::nullablePlainText($rawItem);
            if ($clean === null) {
                continue;
            }

            if (mb_strlen($clean) > 100) {
                throw ValidationException::withMessages([
                    'medications_supplements' => 'Each medication or supplement may not exceed 100 characters.',
                ]);
            }

            $key = mb_strtolower($clean);
            if (array_key_exists($key, $seen)) {
                continue;
            }

            $seen[$key] = true;
            $normalized[] = $clean;
        }

        if (count($normalized) > 30) {
            throw ValidationException::withMessages([
                'medications_supplements' => 'You may log at most 30 medications or supplements per entry.',
            ]);
        }

        return $normalized;
    }

    /**
     * @param  array<int, string>|null  $normalizedMedications
     */
    private function log(?array $normalizedMedications): void
    {
        $module = $this->entry
            ->moduleSubstancesHabits()
            ->firstOrCreate(
                ['journal_entry_id' => $this->entry->id],
            );

        if ($this->alcohol !== null) {
            $module->alcohol = $this->alcohol;
        }

        if ($this->caffeineCups !== null) {
            $module->caffeine_cups = (string) $this->caffeineCups;
        }

        if ($this->nicotine !== null) {
            $module->nicotine = $this->nicotine;
        }

        if ($normalizedMedications !== null) {
            $module->medications_supplements = $normalizedMedications !== [] ? $normalizedMedications : null;
        }

        if ($this->drugs !== null) {
            $module->drugs = $this->drugs;
        }

        $module->save();
    }

    private function logUserAction(): void
    {
        LogUserAction::dispatch(
            user: $this->user,
            journal: $this->entry->journal,
            action: 'substances_habits_logged',
            description: 'Logged substances & habits for ' . $this->entry->getDate(),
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
