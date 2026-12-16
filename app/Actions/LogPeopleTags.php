<?php

declare(strict_types=1);

namespace App\Actions;

use App\Helpers\TextSanitizer;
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
use Illuminate\Validation\ValidationException;

final readonly class LogPeopleTags
{
    use PreventPastEntryEdits;

    /**
     * @param  array<int, string>|null  $people
     * @param  array<int, string>|null  $tags
     * @param  array<int, string>  $addPeople
     * @param  array<int, string>  $removePeople
     * @param  array<int, string>  $addTags
     * @param  array<int, string>  $removeTags
     */
    public function __construct(
        private User $user,
        private JournalEntry $entry,
        private ?array $people = null,
        private ?array $tags = null,
        private array $addPeople = [],
        private array $removePeople = [],
        private array $addTags = [],
        private array $removeTags = [],
    ) {}

    public function execute(): JournalEntry
    {
        $this->validate();

        DB::transaction(function (): void {
            $this->syncPeople();
            $this->syncTags();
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

        if (
            $this->people === null
            && $this->tags === null
            && $this->addPeople === []
            && $this->removePeople === []
            && $this->addTags === []
            && $this->removeTags === []
        ) {
            throw ValidationException::withMessages([
                'people_tags' => 'At least one people or tags update must be provided.',
            ]);
        }

        foreach (array_merge($this->people ?? [], $this->addPeople, $this->removePeople) as $personName) {
            $clean = TextSanitizer::nullablePlainText($personName);
            if ($clean !== null && mb_strlen($clean) > 120) {
                throw ValidationException::withMessages([
                    'people' => 'Each person name may not exceed 120 characters.',
                ]);
            }
        }

        foreach (array_merge($this->tags ?? [], $this->addTags, $this->removeTags) as $tagName) {
            $clean = TextSanitizer::nullablePlainText(JournalTag::cleanName($tagName));
            if ($clean !== null && mb_strlen($clean) > 100) {
                throw ValidationException::withMessages([
                    'tags' => 'Each tag may not exceed 100 characters.',
                ]);
            }
        }
    }

    private function syncPeople(): void
    {
        $journalId = $this->entry->journal_id;
        $detachedIds = [];

        if ($this->people !== null) {
            $targetIds = $this->resolveOrCreatePersonIds($journalId, $this->people);
            $changes = $this->entry->people()->sync($targetIds);
            $detachedIds = $changes['detached'];
        } else {
            if ($this->addPeople !== []) {
                $addIds = $this->resolveOrCreatePersonIds($journalId, $this->addPeople);
                $this->entry->people()->syncWithoutDetaching($addIds);
            }

            if ($this->removePeople !== []) {
                $normalizedRemovals = array_values(array_unique(array_filter(
                    array_map(
                        static fn(string $name): string => JournalPerson::normalizeName(TextSanitizer::plainText($name)),
                        $this->removePeople,
                    ),
                    static fn(string $norm): bool => $norm !== '',
                )));

                if ($normalizedRemovals !== []) {
                    $removeIds = JournalPerson::query()
                        ->where('journal_id', $journalId)
                        ->whereIn('normalized_name', $normalizedRemovals)
                        ->pluck('id')
                        ->all();

                    if ($removeIds !== []) {
                        $this->entry->people()->detach($removeIds);
                        $detachedIds = $removeIds;
                    }
                }
            }
        }

        if ($detachedIds !== []) {
            JournalPerson::query()
                ->where('journal_id', $journalId)
                ->whereIn('id', $detachedIds)
                ->doesntHave('entries')
                ->delete();
        }
    }

    private function syncTags(): void
    {
        $journalId = $this->entry->journal_id;
        $detachedIds = [];

        if ($this->tags !== null) {
            $targetIds = $this->resolveOrCreateTagIds($journalId, $this->tags);
            $changes = $this->entry->tags()->sync($targetIds);
            $detachedIds = $changes['detached'];
        } else {
            if ($this->addTags !== []) {
                $addIds = $this->resolveOrCreateTagIds($journalId, $this->addTags);
                $this->entry->tags()->syncWithoutDetaching($addIds);
            }

            if ($this->removeTags !== []) {
                $normalizedRemovals = array_values(array_unique(array_filter(
                    array_map(
                        static fn(string $tag): string => JournalTag::normalizeName(TextSanitizer::plainText($tag)),
                        $this->removeTags,
                    ),
                    static fn(string $norm): bool => $norm !== '',
                )));

                if ($normalizedRemovals !== []) {
                    $removeIds = JournalTag::query()
                        ->where('journal_id', $journalId)
                        ->whereIn('normalized_name', $normalizedRemovals)
                        ->pluck('id')
                        ->all();

                    if ($removeIds !== []) {
                        $this->entry->tags()->detach($removeIds);
                        $detachedIds = $removeIds;
                    }
                }
            }
        }

        if ($detachedIds !== []) {
            JournalTag::query()
                ->where('journal_id', $journalId)
                ->whereIn('id', $detachedIds)
                ->doesntHave('entries')
                ->delete();
        }
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, int>
     */
    private function resolveOrCreatePersonIds(int $journalId, array $names): array
    {
        $ids = [];
        $seen = [];

        foreach ($names as $rawName) {
            $clean = TextSanitizer::nullablePlainText($rawName);
            if ($clean === null) {
                continue;
            }

            $normalized = JournalPerson::normalizeName($clean);
            if ($normalized === '' || array_key_exists($normalized, $seen)) {
                continue;
            }

            $seen[$normalized] = true;

            $person = JournalPerson::query()->firstOrCreate(
                [
                    'journal_id' => $journalId,
                    'normalized_name' => $normalized,
                ],
                [
                    'name' => $clean,
                ],
            );

            $ids[] = $person->id;
        }

        return $ids;
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, int>
     */
    private function resolveOrCreateTagIds(int $journalId, array $names): array
    {
        $ids = [];
        $seen = [];

        foreach ($names as $rawTag) {
            $clean = TextSanitizer::nullablePlainText(JournalTag::cleanName($rawTag));
            if ($clean === null) {
                continue;
            }

            $normalized = JournalTag::normalizeName($clean);
            if ($normalized === '' || array_key_exists($normalized, $seen)) {
                continue;
            }

            $seen[$normalized] = true;

            $tag = JournalTag::query()->firstOrCreate(
                [
                    'journal_id' => $journalId,
                    'normalized_name' => $normalized,
                ],
                [
                    'name' => $clean,
                ],
            );

            $ids[] = $tag->id;
        }

        return $ids;
    }

    private function logUserAction(): void
    {
        LogUserAction::dispatch(
            user: $this->user,
            journal: $this->entry->journal,
            action: 'people_tags_logged',
            description: 'Logged people & tags for ' . $this->entry->getDate(),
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
