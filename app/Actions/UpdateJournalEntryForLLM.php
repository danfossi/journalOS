<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\BookStatus;
use App\Helpers\LlmModuleSchema;
use App\Helpers\TextSanitizer;
use App\Models\Book;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\User;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class UpdateJournalEntryForLLM
{
    /**
     * @param  array<array-key, mixed>  $modules
     * @param  array<int, mixed>  $resetModules
     * @param  array<int, mixed>  $addBooks
     * @param  array<int, mixed>  $removeBooks
     */
    public function __construct(
        private Journal $journal,
        private int $year,
        private int $month,
        private int $day,
        private ?string $notes = null,
        private bool $appendNotes = false,
        private bool $resetNotes = false,
        private array $modules = [],
        private array $resetModules = [],
        private array $addBooks = [],
        private array $removeBooks = [],
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(): JournalEntry
    {
        $this->authorize();
        $this->validateDate();
        $this->ensurePastEditAllowed();

        [
            'modules' => $normalizedModules,
            'reset_modules' => $normalizedResetModules,
            'add_books' => $normalizedAddBooks,
            'remove_books' => $normalizedRemoveBooks,
        ] = $this->validateAndNormalizePayload();

        $user = $this->journal->user;
        if ($user === null) {
            throw new ModelNotFoundException('Journal user not found.');
        }

        /** @var JournalEntry $entry */
        $entry = DB::transaction(function () use (
            $user,
            $normalizedModules,
            $normalizedResetModules,
            $normalizedAddBooks,
            $normalizedRemoveBooks,
        ): JournalEntry {
            $entry = new CreateOrRetrieveJournalEntry(
                user: $user,
                journal: $this->journal,
                day: $this->day,
                month: $this->month,
                year: $this->year,
            )->execute();

            if ($this->resetNotes) {
                $entry = new ResetNotes(
                    user: $user,
                    entry: $entry,
                )->execute();
            }

            foreach ($normalizedResetModules as $moduleKey) {
                $entry = $this->applyResetModule($user, $entry, $moduleKey);
            }

            if ($this->notes !== null) {
                $entry = $this->applyNotes($user, $entry, $this->notes);
            }

            foreach ($normalizedModules as $moduleKey => $moduleData) {
                $entry = $this->applyModule($user, $entry, $moduleKey, $moduleData);
            }

            if ($normalizedRemoveBooks !== []) {
                $this->applyRemoveBooks($user, $entry, $normalizedRemoveBooks);
            }

            if ($normalizedAddBooks !== []) {
                $this->applyAddBooks($user, $entry, $normalizedAddBooks);
            }

            return $entry;
        });

        $entry->refresh();
        $entry->load(array_merge(
            GetJournalEntryMarkdownForLLM::allRelationships(),
            ['richTextNotes', 'layout.layoutModules'],
        ));

        return $entry;
    }

    /**
     * @throws AuthorizationException
     */
    private function authorize(): void
    {
        if (!$this->journal->canLlmWrite()) {
            throw new AuthorizationException('LLM write access is not enabled for this journal.');
        }
    }

    private function validateDate(): void
    {
        if (!checkdate($this->month, $this->day, $this->year)) {
            throw ValidationException::withMessages([
                'date' => 'Date is invalid.',
            ]);
        }
    }

    /**
     * @throws AuthorizationException
     */
    private function ensurePastEditAllowed(): void
    {
        if ($this->journal->can_edit_past === false) {
            $sevenDaysAgo = now()->subDays(7)->startOfDay();
            $entryDate = Date::create($this->year, $this->month, $this->day)->startOfDay();

            if ($entryDate->lt($sevenDaysAgo)) {
                throw new AuthorizationException('Editing past entries is not allowed for this journal.');
            }
        }
    }

    /**
     * @return array{
     *   modules: array<string, array<string, mixed>>,
     *   reset_modules: array<int, string>,
     *   add_books: array<int, array{name: string, status: BookStatus}>,
     *   remove_books: array<int, string>
     * }
     */
    private function validateAndNormalizePayload(): array
    {
        $errors = [];

        if ($this->resetNotes && $this->notes !== null) {
            $errors['notes'][] = 'Cannot provide both notes and reset_notes in the same request.';
        }

        if ($this->notes !== null) {
            if (mb_trim($this->notes) === '') {
                $errors['notes'][] = 'Notes cannot be empty. Use reset_notes to clear notes.';
            } elseif (mb_strlen($this->notes) > 100000) {
                $errors['notes'][] = 'Notes may not be greater than 100000 characters.';
            }
        }

        $normalizedResetModules = [];
        foreach ($this->resetModules as $index => $rawModuleKey) {
            if (!is_string($rawModuleKey) || !LlmModuleSchema::isValidModuleKey($rawModuleKey)) {
                $errors["reset_modules.{$index}"][] = sprintf(
                    'Unknown module key. Allowed modules: %s.',
                    implode(', ', LlmModuleSchema::moduleKeys()),
                );
                continue;
            }

            $normalizedResetModules[] = LlmModuleSchema::normalizeModuleKey($rawModuleKey);
        }
        $normalizedResetModules = array_values(array_unique($normalizedResetModules));

        $rawAddBooks = $this->addBooks;
        $rawRemoveBooks = $this->removeBooks;
        $normalizedModules = [];
        $definitions = LlmModuleSchema::definitions();

        foreach ($this->modules as $rawModuleKey => $rawPayload) {
            if (!is_string($rawModuleKey) || !LlmModuleSchema::isValidModuleKey($rawModuleKey)) {
                $errors["modules.{$rawModuleKey}"][] = sprintf(
                    'Unknown module "%s". Allowed modules: %s.',
                    (string) $rawModuleKey,
                    implode(', ', LlmModuleSchema::moduleKeys()),
                );
                continue;
            }

            $moduleKey = LlmModuleSchema::normalizeModuleKey($rawModuleKey);

            if (!is_array($rawPayload)) {
                $errors["modules.{$moduleKey}"][] = 'Module payload must be an object.';
                continue;
            }

            $payload = LlmModuleSchema::normalizePayload($moduleKey, $rawPayload);
            $hasReadingBooksOnly = false;

            if ($moduleKey === 'reading') {
                if (array_key_exists('add_books', $payload)) {
                    if (is_array($payload['add_books'])) {
                        array_push($rawAddBooks, ...$payload['add_books']);
                        $hasReadingBooksOnly = true;
                    } else {
                        $errors['modules.reading.add_books'][] = 'add_books must be an array.';
                    }
                    unset($payload['add_books']);
                }

                if (array_key_exists('remove_books', $payload)) {
                    if (is_array($payload['remove_books'])) {
                        array_push($rawRemoveBooks, ...$payload['remove_books']);
                        $hasReadingBooksOnly = true;
                    } else {
                        $errors['modules.reading.remove_books'][] = 'remove_books must be an array.';
                    }
                    unset($payload['remove_books']);
                }
            }

            if ($payload === [] && $hasReadingBooksOnly) {
                continue;
            }

            $validatedModule = $this->validateModuleData(
                moduleKey: $moduleKey,
                payload: $payload,
                definition: $definitions[$moduleKey],
                errors: $errors,
            );

            if ($validatedModule !== []) {
                $normalizedModules[$moduleKey] = $validatedModule;
            }
        }

        $normalizedAddBooks = $this->validateAddBooks($rawAddBooks, $errors);
        $normalizedRemoveBooks = $this->validateRemoveBooks($rawRemoveBooks, $errors);

        if (
            isset($normalizedModules['reading']['did_read_today'])
            && $normalizedModules['reading']['did_read_today'] === 'no'
            && $normalizedAddBooks !== []
        ) {
            $errors['add_books'][] = 'Cannot add books when did_read_today is "no".';
        }

        if (
            $this->notes === null
            && !$this->resetNotes
            && $normalizedModules === []
            && $normalizedResetModules === []
            && $normalizedAddBooks === []
            && $normalizedRemoveBooks === []
            && $errors === []
        ) {
            $errors['entry'][] = 'At least one update is required (notes, reset_notes, modules, reset_modules, add_books, or remove_books).';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'modules' => $normalizedModules,
            'reset_modules' => $normalizedResetModules,
            'add_books' => $normalizedAddBooks,
            'remove_books' => $normalizedRemoveBooks,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{
     *   aliases: array<string, string>,
     *   required: array<int, string>,
     *   fields: array<string, array{
     *     type: 'enum'|'array_enum'|'time'|'string'|'integer'|'array_string'|'string_or_array',
     *     values?: array<int, string>,
     *     min?: int,
     *     max?: int,
     *     description: string
     *   }>
     * }  $definition
     * @param  array<string, array<int, string>>  $errors
     * @return array<string, mixed>
     */
    private function validateModuleData(
        string $moduleKey,
        array $payload,
        array $definition,
        array &$errors,
    ): array {
        $allowedFields = array_keys($definition['fields']);

        foreach (array_keys($payload) as $fieldName) {
            if (!in_array($fieldName, $allowedFields, true)) {
                $errors["modules.{$moduleKey}.{$fieldName}"][] = sprintf(
                    'Unknown field "%s" for module "%s". Allowed fields: %s.',
                    (string) $fieldName,
                    $moduleKey,
                    implode(', ', $allowedFields),
                );
            }
        }

        foreach ($definition['required'] as $requiredField) {
            if (!array_key_exists($requiredField, $payload) || $payload[$requiredField] === null) {
                $errors["modules.{$moduleKey}.{$requiredField}"][] = sprintf(
                    'The %s field is required for module "%s".',
                    $requiredField,
                    $moduleKey,
                );
            }
        }

        $sanitized = [];

        foreach ($definition['fields'] as $fieldName => $fieldConfig) {
            if (!array_key_exists($fieldName, $payload) || $payload[$fieldName] === null) {
                continue;
            }

            $value = $payload[$fieldName];
            $errorKey = "modules.{$moduleKey}.{$fieldName}";

            if ($fieldConfig['type'] === 'time') {
                if (!is_string($value)) {
                    $errors[$errorKey][] = 'Must be a time string in HH:MM format.';
                    continue;
                }

                $clean = TextSanitizer::plainText($value);
                if (!$this->isValidTimeFormat($clean)) {
                    $errors[$errorKey][] = 'Invalid time format. Expected 24-hour HH:MM.';
                    continue;
                }

                $sanitized[$fieldName] = $clean;
                continue;
            }

            if ($fieldConfig['type'] === 'enum') {
                $allowedValues = $fieldConfig['values'] ?? [];

                if (!is_string($value)) {
                    $errors[$errorKey][] = sprintf(
                        'Must be one of: %s.',
                        implode(', ', $allowedValues),
                    );
                    continue;
                }

                $clean = TextSanitizer::plainText($value);
                if (!in_array($clean, $allowedValues, true)) {
                    $errors[$errorKey][] = sprintf(
                        'Invalid value "%s". Allowed values: %s.',
                        $clean,
                        implode(', ', $allowedValues),
                    );
                    continue;
                }

                $sanitized[$fieldName] = $clean;
                continue;
            }

            if ($fieldConfig['type'] === 'array_enum') {
                $allowedValues = $fieldConfig['values'] ?? [];

                if (!is_array($value) || $value === []) {
                    $errors[$errorKey][] = sprintf(
                        'Must be a non-empty array with values from: %s.',
                        implode(', ', $allowedValues),
                    );
                    continue;
                }

                $cleanItems = [];
                foreach ($value as $item) {
                    if (!is_string($item)) {
                        $errors[$errorKey][] = sprintf(
                            'All items must be strings from: %s.',
                            implode(', ', $allowedValues),
                        );
                        continue 2;
                    }

                    $cleanItem = TextSanitizer::plainText($item);
                    if (!in_array($cleanItem, $allowedValues, true)) {
                        $errors[$errorKey][] = sprintf(
                            'Invalid item "%s". Allowed values: %s.',
                            $cleanItem,
                            implode(', ', $allowedValues),
                        );
                        continue 2;
                    }

                    $cleanItems[] = $cleanItem;
                }

                $sanitized[$fieldName] = array_values(array_unique($cleanItems));
                continue;
            }

            if ($fieldConfig['type'] === 'string') {
                $maxLength = $fieldConfig['max'] ?? 1000;

                if (!is_string($value)) {
                    $errors[$errorKey][] = 'Must be a string.';
                    continue;
                }

                $clean = TextSanitizer::nullablePlainText($value);
                if ($clean === null) {
                    $errors[$errorKey][] = 'Must be a non-empty string.';
                    continue;
                }

                if (mb_strlen($clean) > $maxLength) {
                    $errors[$errorKey][] = sprintf('May not be greater than %d characters.', $maxLength);
                    continue;
                }

                $sanitized[$fieldName] = $clean;
                continue;
            }

            if ($fieldConfig['type'] === 'integer') {
                if (is_int($value)) {
                    $intValue = $value;
                } elseif (is_string($value) && preg_match('/^\d+$/', mb_trim($value)) === 1) {
                    $intValue = (int) mb_trim($value);
                } else {
                    $errors[$errorKey][] = 'Must be an integer.';
                    continue;
                }

                $minValue = $fieldConfig['min'] ?? 0;
                $maxValue = $fieldConfig['max'] ?? null;

                if ($intValue < $minValue) {
                    $errors[$errorKey][] = sprintf('Must be at least %d.', $minValue);
                    continue;
                }

                if ($maxValue !== null && $intValue > $maxValue) {
                    $errors[$errorKey][] = sprintf('May not be greater than %d.', $maxValue);
                    continue;
                }

                $sanitized[$fieldName] = $intValue;
                continue;
            }

            if ($fieldConfig['type'] === 'array_string') {
                $maxLength = $fieldConfig['max'] ?? 120;

                if (!is_array($value)) {
                    $errors[$errorKey][] = 'Must be an array of strings.';
                    continue;
                }

                $cleanItems = [];
                foreach ($value as $item) {
                    if (!is_string($item)) {
                        $errors[$errorKey][] = 'All items must be strings.';
                        continue 2;
                    }

                    $clean = TextSanitizer::nullablePlainText($item);
                    if ($clean === null) {
                        continue;
                    }

                    if (mb_strlen($clean) > $maxLength) {
                        $errors[$errorKey][] = sprintf('Each item may not be greater than %d characters.', $maxLength);
                        continue 2;
                    }

                    $cleanItems[] = $clean;
                }

                $sanitized[$fieldName] = array_values(array_unique($cleanItems));
                continue;
            }

            if ($fieldConfig['type'] === 'string_or_array') {
                $maxLength = $fieldConfig['max'] ?? 100;

                if (is_string($value)) {
                    $clean = TextSanitizer::plainText($value);
                    if (mb_strlen($clean) > 1000) {
                        $errors[$errorKey][] = 'May not be greater than 1000 characters.';
                        continue;
                    }
                    $sanitized[$fieldName] = $clean;
                    continue;
                }

                if (is_array($value)) {
                    $cleanItems = [];
                    foreach ($value as $item) {
                        if (!is_string($item)) {
                            $errors[$errorKey][] = 'All items must be strings.';
                            continue 2;
                        }

                        $clean = TextSanitizer::nullablePlainText($item);
                        if ($clean === null) {
                            continue;
                        }

                        if (mb_strlen($clean) > $maxLength) {
                            $errors[$errorKey][] = sprintf('Each item may not be greater than %d characters.', $maxLength);
                            continue 2;
                        }

                        $cleanItems[] = $clean;
                    }

                    $sanitized[$fieldName] = array_values(array_unique($cleanItems));
                    continue;
                }

                $errors[$errorKey][] = 'Must be a string or an array of strings.';
            }
        }

        if ($moduleKey === 'meals' && ($sanitized['has_notes'] ?? null) === 'no' && array_key_exists('notes', $sanitized)) {
            $errors['modules.meals.notes'][] = 'Notes must be empty when has_notes is "no".';
        }

        if ($sanitized === [] && !array_key_exists("modules.{$moduleKey}", $errors)) {
            $hasFieldErrors = false;
            foreach (array_keys($errors) as $key) {
                if (str_starts_with($key, "modules.{$moduleKey}.")) {
                    $hasFieldErrors = true;
                    break;
                }
            }

            if (!$hasFieldErrors) {
                $errors["modules.{$moduleKey}"][] = sprintf(
                    'At least one field is required for module "%s".',
                    $moduleKey,
                );
            }
        }

        return $sanitized;
    }

    /**
     * @param  array<int, mixed>  $rawBooks
     * @param  array<string, array<int, string>>  $errors
     * @return array<int, array{name: string, status: BookStatus}>
     */
    private function validateAddBooks(array $rawBooks, array &$errors): array
    {
        $result = [];

        foreach ($rawBooks as $index => $item) {
            if (is_string($item)) {
                $name = TextSanitizer::nullablePlainText($item);
                if ($name === null || mb_strlen($name) > 255) {
                    $errors["add_books.{$index}"][] = 'Book name must be a non-empty string up to 255 characters.';
                    continue;
                }

                $result[] = [
                    'name' => $name,
                    'status' => BookStatus::CONTINUED,
                ];
                continue;
            }

            if (is_array($item)) {
                $rawName = $item['name'] ?? null;
                $rawStatus = $item['status'] ?? BookStatus::CONTINUED->value;

                if (!is_string($rawName)) {
                    $errors["add_books.{$index}.name"][] = 'Book name is required and must be a string.';
                    continue;
                }

                $name = TextSanitizer::nullablePlainText($rawName);
                if ($name === null || mb_strlen($name) > 255) {
                    $errors["add_books.{$index}.name"][] = 'Book name must be a non-empty string up to 255 characters.';
                    continue;
                }

                if (!is_string($rawStatus)) {
                    $errors["add_books.{$index}.status"][] = 'Invalid book status.';
                    continue;
                }

                $status = BookStatus::tryFrom(TextSanitizer::plainText($rawStatus));
                if ($status === null) {
                    $errors["add_books.{$index}.status"][] = sprintf(
                        'Invalid book status. Allowed values: %s.',
                        implode(', ', array_map(static fn(BookStatus $case): string => $case->value, BookStatus::cases())),
                    );
                    continue;
                }

                $result[] = [
                    'name' => $name,
                    'status' => $status,
                ];
                continue;
            }

            $errors["add_books.{$index}"][] = 'Each book must be a title string or an object with name and optional status.';
        }

        return $result;
    }

    /**
     * @param  array<int, mixed>  $rawBooks
     * @param  array<string, array<int, string>>  $errors
     * @return array<int, string>
     */
    private function validateRemoveBooks(array $rawBooks, array &$errors): array
    {
        $result = [];

        foreach ($rawBooks as $index => $item) {
            if (!is_string($item)) {
                $errors["remove_books.{$index}"][] = 'Book name must be a string.';
                continue;
            }

            $name = TextSanitizer::nullablePlainText($item);
            if ($name === null || mb_strlen($name) > 255) {
                $errors["remove_books.{$index}"][] = 'Book name must be a non-empty string up to 255 characters.';
                continue;
            }

            $result[] = $name;
        }

        return array_values(array_unique($result));
    }

    private function isValidTimeFormat(string $time): bool
    {
        try {
            $parsed = Date::createFromFormat('H:i', $time);
        } catch (Exception) {
            return false;
        }

        return $parsed !== false && $parsed->format('H:i') === $time;
    }

    private function applyNotes(User $user, JournalEntry $entry, string $notes): JournalEntry
    {
        $notesToSave = $notes;

        if ($this->appendNotes) {
            $entry->loadMissing('richTextNotes');
            $richTextNotes = $entry->richTextNotes;
            $existingPlain = $richTextNotes?->body?->toPlainText();
            $existingHtml = $richTextNotes?->body?->toHtml();

            if (
                $existingPlain !== null
                && mb_trim($existingPlain) !== ''
                && $existingHtml !== null
                && mb_trim($existingHtml) !== ''
            ) {
                $notesToSave = mb_trim($existingHtml) . "\n\n" . $notes;
            }
        }

        return new LogNotes(
            user: $user,
            entry: $entry,
            notes: $notesToSave,
        )->execute();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyModule(User $user, JournalEntry $entry, string $moduleKey, array $data): JournalEntry
    {
        return match ($moduleKey) {
            'sleep' => new LogSleep(
                user: $user,
                entry: $entry,
                bedtime: $data['bedtime'] ?? null,
                wakeUpTime: $data['wake_up_time'] ?? null,
                sleepQuality: $data['sleep_quality'] ?? null,
                awakenings: $data['awakenings'] ?? null,
                napMinutes: $data['nap_minutes'] ?? null,
            )->execute(),
            'work' => new LogWork(
                user: $user,
                entry: $entry,
                worked: $data['worked'] ?? null,
                workMode: $data['work_mode'] ?? null,
                workLoad: $data['work_load'] ?? null,
                workProcrastinated: $data['work_procrastinated'] ?? null,
            )->execute(),
            'travel' => new LogTravel(
                user: $user,
                entry: $entry,
                hasTraveled: $data['has_traveled'] ?? null,
                travelModes: $data['travel_modes'] ?? null,
            )->execute(),
            'weather' => new LogWeather(
                user: $user,
                entry: $entry,
                condition: $data['condition'] ?? null,
                temperatureRange: $data['temperature_range'] ?? null,
                precipitation: $data['precipitation'] ?? null,
                daylight: $data['daylight'] ?? null,
            )->execute(),
            'weather_influence' => new LogWeatherInfluence(
                user: $user,
                entry: $entry,
                moodEffect: $data['mood_effect'] ?? null,
                energyEffect: $data['energy_effect'] ?? null,
                plansInfluence: $data['plans_influence'] ?? null,
                outsideTime: $data['outside_time'] ?? null,
            )->execute(),
            'shopping' => new LogShopping(
                user: $user,
                entry: $entry,
                hasShopped: $data['has_shopped'] ?? null,
                shoppingTypes: $data['shopping_types'] ?? null,
                shoppingIntent: $data['shopping_intent'] ?? null,
                shoppingContext: $data['shopping_context'] ?? null,
                shoppingFor: $data['shopping_for'] ?? null,
            )->execute(),
            'meals' => new LogMeals(
                user: $user,
                entry: $entry,
                mealPresence: $data['meal_presence'] ?? null,
                mealType: $data['meal_type'] ?? null,
                socialContext: $data['social_context'] ?? null,
                hasNotes: $data['has_notes'] ?? null,
                notes: $data['notes'] ?? null,
            )->execute(),
            'kids' => new LogHadKidsToday(
                user: $user,
                entry: $entry,
                hadKidsToday: $data['had_kids_today'],
            )->execute(),
            'day_type' => new LogTypeOfDay(
                user: $user,
                entry: $entry,
                dayType: $data['day_type'],
            )->execute(),
            'primary_obligation' => new LogPrimaryObligation(
                user: $user,
                entry: $entry,
                primaryObligation: $data['primary_obligation'],
            )->execute(),
            'physical_activity' => new LogPhysicalActivity(
                user: $user,
                entry: $entry,
                hasDonePhysicalActivity: $data['has_done_physical_activity'] ?? null,
                activityType: $data['activity_type'] ?? null,
                activityIntensity: $data['activity_intensity'] ?? null,
                activityTypes: $data['activity_types'] ?? null,
                durationMinutes: $data['duration_minutes'] ?? null,
            )->execute(),
            'health' => new LogHealth(
                user: $user,
                entry: $entry,
                health: $data['health'],
            )->execute(),
            'hygiene' => new LogHygiene(
                user: $user,
                entry: $entry,
                showered: $data['showered'] ?? null,
                brushedTeeth: $data['brushed_teeth'] ?? null,
                skincare: $data['skincare'] ?? null,
            )->execute(),
            'mood' => new LogMood(
                user: $user,
                entry: $entry,
                mood: $data['mood'],
            )->execute(),
            'reading' => new LogReading(
                user: $user,
                entry: $entry,
                didReadToday: $data['did_read_today'] ?? null,
                readingAmount: $data['reading_amount'] ?? null,
                mentalState: $data['mental_state'] ?? null,
                readingFeel: $data['reading_feel'] ?? null,
                wantContinue: $data['want_continue'] ?? null,
                readingLimit: $data['reading_limit'] ?? null,
            )->execute(),
            'sexual_activity' => new LogSexualActivity(
                user: $user,
                entry: $entry,
                hadSexualActivity: $data['had_sexual_activity'] ?? null,
                sexualActivityType: $data['sexual_activity_type'] ?? null,
            )->execute(),
            'energy' => new LogEnergy(
                user: $user,
                entry: $entry,
                energy: $data['energy'],
            )->execute(),
            'cognitive_load' => new LogCognitiveLoad(
                user: $user,
                entry: $entry,
                cognitiveLoad: $data['cognitive_load'],
                primarySource: $data['primary_source'] ?? null,
                loadQuality: $data['load_quality'] ?? null,
            )->execute(),
            'social_density' => new LogSocialDensity(
                user: $user,
                entry: $entry,
                socialDensity: $data['social_density'],
            )->execute(),
            'social_events' => new LogSocialEvents(
                user: $user,
                entry: $entry,
                eventType: $data['event_type'] ?? null,
                tone: $data['tone'] ?? null,
                duration: $data['duration'] ?? null,
            )->execute(),
            'hobbies' => new LogHobbies(
                user: $user,
                entry: $entry,
                didHobbies: $data['did_hobbies'] ?? null,
                hobbyTypes: $data['hobby_types'] ?? null,
                durationMinutes: $data['duration_minutes'] ?? null,
                enjoyment: $data['enjoyment'] ?? null,
            )->execute(),
            'substances_habits' => new LogSubstancesHabits(
                user: $user,
                entry: $entry,
                alcohol: $data['alcohol'] ?? null,
                caffeineCups: $data['caffeine_cups'] ?? null,
                nicotine: $data['nicotine'] ?? null,
                medicationsSupplements: $data['medications_supplements'] ?? null,
                drugs: $data['drugs'] ?? null,
            )->execute(),
            'people_tags' => new LogPeopleTags(
                user: $user,
                entry: $entry,
                people: array_key_exists('people', $data) ? $data['people'] : null,
                tags: array_key_exists('tags', $data) ? $data['tags'] : null,
                addPeople: $data['add_people'] ?? [],
                removePeople: $data['remove_people'] ?? [],
                addTags: $data['add_tags'] ?? [],
                removeTags: $data['remove_tags'] ?? [],
            )->execute(),
            default => $entry,
        };
    }

    private function applyResetModule(User $user, JournalEntry $entry, string $moduleKey): JournalEntry
    {
        return match ($moduleKey) {
            'sleep' => new ResetSleepData(user: $user, entry: $entry)->execute(),
            'work' => new ResetWorkData(user: $user, entry: $entry)->execute(),
            'travel' => new ResetTravelData(user: $user, entry: $entry)->execute(),
            'weather' => new ResetWeatherData(user: $user, entry: $entry)->execute(),
            'weather_influence' => new ResetWeatherInfluenceData(user: $user, entry: $entry)->execute(),
            'shopping' => new ResetShoppingData(user: $user, entry: $entry)->execute(),
            'meals' => new ResetMealsData(user: $user, entry: $entry)->execute(),
            'kids' => new ResetKidsData(user: $user, entry: $entry)->execute(),
            'day_type' => new ResetDayTypeData(user: $user, entry: $entry)->execute(),
            'primary_obligation' => new ResetPrimaryObligationData(user: $user, entry: $entry)->execute(),
            'physical_activity' => new ResetPhysicalActivityData(user: $user, entry: $entry)->execute(),
            'health' => new ResetHealthData(user: $user, entry: $entry)->execute(),
            'hygiene' => new ResetHygieneData(user: $user, entry: $entry)->execute(),
            'mood' => new ResetMoodData(user: $user, entry: $entry)->execute(),
            'reading' => new ResetReadingData(user: $user, entry: $entry)->execute(),
            'sexual_activity' => new ResetSexualActivityData(user: $user, entry: $entry)->execute(),
            'energy' => new ResetEnergyData(user: $user, entry: $entry)->execute(),
            'cognitive_load' => new ResetCognitiveLoadData(user: $user, entry: $entry)->execute(),
            'social_density' => new ResetSocialDensityData(user: $user, entry: $entry)->execute(),
            'social_events' => new ResetSocialEventsData(user: $user, entry: $entry)->execute(),
            'hobbies' => new ResetHobbiesData(user: $user, entry: $entry)->execute(),
            'substances_habits' => new ResetSubstancesHabitsData(user: $user, entry: $entry)->execute(),
            'people_tags' => new ResetPeopleTagsData(user: $user, entry: $entry)->execute(),
            default => $entry,
        };
    }

    /**
     * @param  array<int, string>  $bookNames
     */
    private function applyRemoveBooks(User $user, JournalEntry $entry, array $bookNames): void
    {
        $entry->load('books');

        foreach ($bookNames as $bookName) {
            /** @var Book|null $book */
            $book = $entry->books->first(
                static fn(Book $loggedBook): bool => $loggedBook->name === $bookName,
            );

            if ($book === null) {
                continue;
            }

            new RemoveBook(
                user: $user,
                entry: $entry,
                book: $book,
            )->execute();
        }
    }

    /**
     * @param  array<int, array{name: string, status: BookStatus}>  $books
     */
    private function applyAddBooks(User $user, JournalEntry $entry, array $books): void
    {
        $userBooks = Book::query()
            ->where('user_id', $user->id)
            ->get();

        $entry->load('books');

        foreach ($books as $bookSpec) {
            /** @var Book|null $book */
            $book = $userBooks->first(
                static fn(Book $existingBook): bool => $existingBook->name === $bookSpec['name'],
            );

            if ($book === null) {
                $book = new CreateBook(
                    user: $user,
                    name: $bookSpec['name'],
                )->execute();
                $userBooks->push($book);
            }

            $alreadyLogged = $entry->books->first(
                static fn(Book $loggedBook): bool => $loggedBook->id === $book->id,
            );

            if ($alreadyLogged !== null) {
                $pivot = $alreadyLogged->getRelationValue('pivot');
                $existingStatus = is_object($pivot) && method_exists($pivot, 'getAttribute')
                    ? $pivot->getAttribute('status')
                    : null;

                if ($existingStatus === $bookSpec['status']->value) {
                    continue;
                }

                new RemoveBook(
                    user: $user,
                    entry: $entry,
                    book: $book,
                )->execute();
            }

            new LogBook(
                user: $user,
                entry: $entry,
                book: $book,
                status: $bookSpec['status'],
            )->execute();

            $entry->load('books');
        }
    }
}
