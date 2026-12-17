<?php

declare(strict_types=1);

namespace App\Actions\Intelligence;

use App\Enums\EntityType;
use App\Helpers\TextSanitizer;
use App\Models\Journal;
use App\Models\JournalEntity;
use App\Models\JournalEntityAlias;
use App\Models\JournalPerson;
use Illuminate\Validation\ValidationException;

final readonly class ResolveEntity
{
    /**
     * @param  array<int, string>  $aliases
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        private Journal $journal,
        private EntityType|string $entityType,
        private string $name,
        private ?string $sourceType = null,
        private ?string $externalIdentifier = null,
        private array $aliases = [],
        private ?array $metadata = null,
    ) {}

    public function execute(): JournalEntity
    {
        $type = $this->entityType instanceof EntityType
            ? $this->entityType
            : EntityType::tryFrom(mb_strtolower(TextSanitizer::plainText($this->entityType)));

        if ($type === null) {
            throw ValidationException::withMessages([
                'entity_type' => sprintf('Invalid entity type. Allowed: %s.', implode(', ', EntityType::values())),
            ]);
        }

        $cleanName = TextSanitizer::nullablePlainText($this->name);
        if ($cleanName === null || mb_strlen($cleanName) > 160) {
            throw ValidationException::withMessages([
                'name' => 'Entity name must be a non-empty string up to 160 characters.',
            ]);
        }

        $normalized = JournalEntity::normalizeName($cleanName);

        // 1. Direct lookup on canonical entities
        $entity = JournalEntity::query()
            ->where('journal_id', $this->journal->id)
            ->where('entity_type', $type->value)
            ->where('normalized_name', $normalized)
            ->first();

        // 2. Lookup via active alias
        if ($entity === null) {
            $aliasMatch = JournalEntityAlias::query()
                ->where('journal_id', $this->journal->id)
                ->where('normalized_alias', $normalized)
                ->where('is_active', true)
                ->with('entity')
                ->first();

            if ($aliasMatch?->entity !== null && $aliasMatch->entity->entity_type === $type) {
                $entity = $aliasMatch->entity;
            }
        }

        // Follow merge pointer safely (max 10 hops)
        if ($entity !== null) {
            $hops = 0;
            while ($entity->merged_into_entity_id !== null && $hops < 10) {
                $target = JournalEntity::query()
                    ->where('journal_id', $this->journal->id)
                    ->find($entity->merged_into_entity_id);
                if ($target === null) {
                    break;
                }
                $entity = $target;
                $hops++;
            }
        }

        // 3. Create canonical entity if not found (syncing person entities with journal_people)
        if ($entity === null) {
            $journalPersonId = null;
            if ($type === EntityType::Person) {
                $person = JournalPerson::query()->firstOrCreate(
                    [
                        'journal_id' => $this->journal->id,
                        'normalized_name' => JournalPerson::normalizeName($cleanName),
                    ],
                    ['name' => $cleanName],
                );
                $journalPersonId = $person->id;
            }

            $entity = JournalEntity::query()->create([
                'journal_id' => $this->journal->id,
                'entity_type' => $type,
                'canonical_name' => $cleanName,
                'normalized_name' => $normalized,
                'journal_person_id' => $journalPersonId,
                'metadata' => $this->metadata,
            ]);
        }

        // Register external identifier / extra aliases if provided
        $aliasesToStore = $this->aliases;
        if ($this->externalIdentifier !== null && mb_trim($this->externalIdentifier) !== '') {
            $aliasesToStore[] = $cleanName;
        }

        foreach (array_values(array_unique($aliasesToStore)) as $rawAlias) {
            $cleanAlias = TextSanitizer::nullablePlainText($rawAlias);
            if ($cleanAlias === null || mb_strlen($cleanAlias) > 160) {
                continue;
            }

            $normAlias = JournalEntity::normalizeName($cleanAlias);
            JournalEntityAlias::query()->firstOrCreate(
                [
                    'journal_id' => $this->journal->id,
                    'entity_id' => $entity->id,
                    'normalized_alias' => $normAlias,
                ],
                [
                    'alias' => $cleanAlias,
                    'source_type' => $this->sourceType,
                    'external_identifier' => $this->externalIdentifier,
                    'is_active' => true,
                ],
            );
        }

        return $entity;
    }
}
