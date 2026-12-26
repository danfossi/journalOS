<?php

declare(strict_types=1);

namespace App\Services\Ml\Domains;

use App\Models\Journal;
use App\Models\JournalEntity;
use App\Models\LifeEvent;
use App\Models\User;
use App\Services\Ml\Algorithms\SemanticSimilarityService;
use App\Services\Ml\MlConfiguration;
use App\Services\Ml\MlEngine;

/**
 * Phase 3: ML enrichment for Journal & Knowledge Layer.
 * Suggest-only: never auto-merges events or entities and never overwrites provenance.
 */
final readonly class KnowledgeMlService
{
    public function __construct(
        private MlEngine $engine = new MlEngine(),
        private MlConfiguration $config = new MlConfiguration(),
        private SemanticSimilarityService $similarity = new SemanticSimilarityService(),
    ) {}

    /**
     * Suggest an event category using the trained Naive Bayes model without mutating the record.
     *
     * @return array<string, mixed>
     */
    public function classifyEvent(Journal $journal, User $owner, string $name, ?string $description = null): array
    {
        $res = $this->engine->infer(
            journal: $journal,
            owner: $owner,
            modelKey: 'event_category_classifier',
            input: ['name' => $name, 'description' => $description ?? ''],
            targetDate: null,
            persist: false,
        );

        if (!$res['ok']) {
            return [
                'ok' => false,
                'source' => 'ml_suggestion',
                'status' => $res['status'] ?? 'unavailable',
                'message' => $res['message'] ?? 'ML event classifier unavailable.',
            ];
        }

        return [
            'ok' => true,
            'source' => 'ml_suggestion',
            'predicted_label' => $res['predicted_label'],
            'probability' => $res['probability'],
            'top_tokens' => $res['feature_importances'],
            'requires_user_confirmation' => true,
        ];
    }

    /**
     * Find likely duplicate non-merged LifeEvents within <= 2 days using local semantic similarity.
     *
     * @return array{enabled: bool, candidates: array<int, array<string, mixed>>}
     */
    public function findDuplicateEventCandidates(Journal $journal, int $lookbackDays = 365, float $minScore = 0.65): array
    {
        if (!$this->config->isEnabledForJournal($journal)) {
            return ['enabled' => false, 'candidates' => []];
        }

        $cutoff = now()->subDays(max(1, $lookbackDays))->toDateString();
        $events = LifeEvent::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_event_id')
            ->whereNotNull('event_date')
            ->whereDate('event_date', '>=', $cutoff)
            ->orderByDesc('event_date')
            ->limit(300)
            ->get(['id', 'name', 'description', 'event_type', 'event_date']);

        $candidates = [];
        $n = $events->count();
        for ($i = 0; $i < $n; $i++) {
            $a = $events[$i];
            if ($a->event_date === null) {
                continue;
            }
            $textA = mb_trim($a->name . ' ' . ($a->description ?? ''));
            for ($j = $i + 1; $j < $n; $j++) {
                $b = $events[$j];
                if ($b->event_date === null) {
                    continue;
                }
                if (abs($a->event_date->diffInDays($b->event_date, false)) > 2) {
                    continue;
                }
                $textB = mb_trim($b->name . ' ' . ($b->description ?? ''));
                $sim = $this->similarity->compare($textA, $textB);
                if ($sim['score'] >= $minScore) {
                    $candidates[] = [
                        'event_a_id' => $a->id,
                        'event_a_name' => $a->name,
                        'event_a_date' => $a->event_date->toDateString(),
                        'event_b_id' => $b->id,
                        'event_b_name' => $b->name,
                        'event_b_date' => $b->event_date->toDateString(),
                        'similarity_score' => $sim['score'],
                        'requires_user_confirmation' => true,
                    ];
                }
            }
        }

        usort($candidates, static fn(array $x, array $y): int => $y['similarity_score'] <=> $x['similarity_score']);

        return ['enabled' => true, 'candidates' => array_slice($candidates, 0, 50)];
    }

    /**
     * Suggest potential alias/duplicate JournalEntity pairs grouped by entity type.
     *
     * @return array{enabled: bool, candidates: array<int, array<string, mixed>>}
     */
    public function suggestEntityAliases(Journal $journal, float $minScore = 0.72): array
    {
        if (!$this->config->isEnabledForJournal($journal)) {
            return ['enabled' => false, 'candidates' => []];
        }

        $entities = JournalEntity::query()
            ->where('journal_id', $journal->id)
            ->whereNull('merged_into_entity_id')
            ->limit(300)
            ->get(['id', 'entity_type', 'canonical_name']);

        $grouped = $entities->groupBy(static fn(JournalEntity $e): string => $e->entity_type->value);
        $candidates = [];

        foreach ($grouped as $type => $group) {
            $items = $group->values();
            $n = $items->count();
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $sim = $this->similarity->compare($items[$i]->canonical_name, $items[$j]->canonical_name);
                    // For short entity names, high character similarity catches 1-2 char typos/truncations
                    $effectiveScore = $sim['string_similarity'] >= 0.85
                        ? max($sim['score'], round($sim['string_similarity'] * 0.92, 4))
                        : $sim['score'];
                    if ($effectiveScore >= $minScore) {
                        $candidates[] = [
                            'entity_type' => (string) $type,
                            'entity_a_id' => $items[$i]->id,
                            'entity_a_name' => $items[$i]->canonical_name,
                            'entity_b_id' => $items[$j]->id,
                            'entity_b_name' => $items[$j]->canonical_name,
                            'similarity_score' => $effectiveScore,
                            'requires_user_confirmation' => true,
                        ];
                    }
                }
            }
        }

        usort($candidates, static fn(array $x, array $y): int => $y['similarity_score'] <=> $x['similarity_score']);

        return ['enabled' => true, 'candidates' => array_slice($candidates, 0, 50)];
    }
}
