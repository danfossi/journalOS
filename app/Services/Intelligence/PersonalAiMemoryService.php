<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\AiMemoryItem;
use App\Models\DataAssertion;
use App\Models\Decision;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\LifeEvent;
use App\Models\MediaItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Provider-independent Persistent Personal AI Memory with hybrid FTS5 + sparse TF-IDF cosine
 * similarity + entity/temporal/domain ranking and strict provenance tier labeling.
 */
final class PersonalAiMemoryService
{
    private const array STOPWORDS = [
        'the', 'and', 'for', 'with', 'that', 'this', 'from', 'have', 'was', 'were', 'what', 'when', 'which', 'how',
        'che', 'per', 'con', 'una', 'uno', 'del', 'della', 'delle', 'degli', 'nel', 'nella', 'sono', 'stato', 'stata',
        'anche', 'come', 'più', 'molto', 'oggi', 'ieri', 'dopo', 'prima', 'fatto', 'giorno', 'vita', 'anni', 'anno',
    ];

    /**
     * Synchronize persistent AI memory items from verified/extracted assertions, events, decisions, media, and rich diary notes.
     *
     * @return array{indexed: int, total_memories: int}
     */
    public function syncMemoriesFromJournal(Journal $journal): array
    {
        $indexed = 0;

        DB::transaction(function () use ($journal, &$indexed): void {
            foreach (Decision::query()->where('journal_id', $journal->id)->limit(200)->get() as $dec) {
                $body = implode(' | ', array_filter([
                    $dec->problem,
                    $dec->selected_option !== null ? 'Selected: ' . $dec->selected_option : null,
                    $dec->reasoning,
                    $dec->actual_outcomes !== null ? 'Outcome: ' . $dec->actual_outcomes : null,
                    $dec->lessons_learned !== null ? 'Lesson: ' . $dec->lessons_learned : null,
                ]));
                $this->upsertMemory(
                    journalId: $journal->id,
                    type: 'decision',
                    domain: $dec->domain,
                    title: 'Decision: ' . $dec->title,
                    content: $body !== '' ? $body : $dec->title,
                    entities: $dec->related_people ?? [],
                    occurredAt: $dec->decided_at->format('Y-m-d'),
                    inferenceLevel: 'observed',
                    verificationStatus: 'verified',
                    confidence: 1.0,
                    sourceRecordId: $dec->source_record_id,
                    journalEntryId: $dec->journal_entry_id,
                );
                $indexed++;
            }

            foreach (LifeEvent::query()->where('journal_id', $journal->id)->whereNull('merged_into_event_id')->with('entities')->orderByDesc('event_date')->limit(300)->get() as $ev) {
                $this->upsertMemory(
                    journalId: $journal->id,
                    type: 'event',
                    domain: $ev->event_type,
                    title: $ev->name,
                    content: $ev->description ?: sprintf('%s (%s)', $ev->name, $ev->event_type),
                    entities: $ev->entities->pluck('canonical_name')->values()->all(),
                    occurredAt: $ev->event_date?->format('Y-m-d'),
                    inferenceLevel: $ev->inference_level->value,
                    verificationStatus: $ev->verification_status->value,
                    confidence: $ev->confidence ?? 0.9,
                    journalEntryId: $ev->journal_entry_id,
                );
                $indexed++;
            }

            foreach (DataAssertion::query()->where('journal_id', $journal->id)->whereNull('superseded_by_assertion_id')->whereNull('invalidated_at')->limit(250)->get() as $da) {
                $valText = $da->value_text ?? json_encode($da->value_json);
                if (!is_string($valText) || $valText === '') {
                    continue;
                }
                $this->upsertMemory(
                    journalId: $journal->id,
                    type: 'fact',
                    domain: $da->domain,
                    title: sprintf('%s: %s', ucfirst($da->domain), $da->attribute_key),
                    content: Str::limit($valText, 500),
                    entities: [],
                    occurredAt: $da->observed_at?->format('Y-m-d'),
                    inferenceLevel: $da->inference_level->value,
                    verificationStatus: $da->verification_status->value,
                    confidence: $da->confidence ?? 0.85,
                    journalEntryId: $da->journal_entry_id,
                );
                $indexed++;
            }

            foreach (MediaItem::query()->where('journal_id', $journal->id)->limit(200)->get() as $media) {
                $this->upsertMemory(
                    journalId: $journal->id,
                    type: 'preference',
                    domain: 'culture_' . $media->media_type,
                    title: sprintf('%s: %s', ucfirst($media->media_type), $media->title),
                    content: implode(' | ', array_filter([
                        $media->creator !== null ? 'By ' . $media->creator : null,
                        $media->rating !== null ? 'Rating: ' . $media->rating . '/10' : null,
                        $media->notes,
                    ])) ?: $media->title,
                    entities: array_merge($media->related_people ?? [], $media->interests ?? []),
                    occurredAt: $media->consumed_at?->format('Y-m-d'),
                    inferenceLevel: 'observed',
                    verificationStatus: 'verified',
                    confidence: 1.0,
                    sourceRecordId: $media->source_record_id,
                    journalEntryId: $media->journal_entry_id,
                );
                $indexed++;
            }

            // Index high-salience diary notes
            $noteEntries = JournalEntry::query()
                ->where('journal_id', $journal->id)
                ->where('has_content', true)
                ->whereHas('richTextNotes')
                ->with(['richTextNotes', 'people', 'tags'])
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->orderByDesc('day')
                ->limit(400)
                ->get();

            foreach ($noteEntries as $entry) {
                $raw = $entry->richTextNotes?->getRawOriginal('body');
                $plain = is_string($raw) ? mb_trim(html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
                if (mb_strlen($plain) < 50) {
                    continue;
                }
                $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
                $this->upsertMemory(
                    journalId: $journal->id,
                    type: 'episode',
                    domain: 'journal_note',
                    title: sprintf('Journal Episode [%s]', $dateStr),
                    content: Str::limit($plain, 650),
                    entities: array_merge(
                        $entry->people->pluck('name')->values()->all(),
                        $entry->tags->pluck('name')->values()->all(),
                    ),
                    occurredAt: $dateStr,
                    inferenceLevel: 'observed',
                    verificationStatus: 'verified',
                    confidence: 1.0,
                    journalEntryId: $entry->id,
                );
                $indexed++;
            }
        });

        return [
            'indexed' => $indexed,
            'total_memories' => AiMemoryItem::query()->where('journal_id', $journal->id)->count(),
        ];
    }

    /**
     * Hybrid search combining FTS5 lexical match, sparse TF-IDF vector cosine similarity,
     * entity match, and temporal/domain filters with explicit provenance classification.
     *
     * @param  array{domain?: string|null, memory_type?: string|null, entity?: string|null, from?: string|null, to?: string|null}  $filters
     * @return array<int, array<string, mixed>>
     */
    public function retrieve(Journal $journal, string $query, array $filters = [], int $limit = 15): array
    {
        if (AiMemoryItem::query()->where('journal_id', $journal->id)->count() === 0) {
            $this->syncMemoriesFromJournal($journal);
        }

        $queryVector = $this->computeTokenWeights($query);
        $ftsScores = $this->searchFtsIds($journal->id, $query);

        $builder = AiMemoryItem::query()->where('journal_id', $journal->id);

        if (!empty($filters['domain'])) {
            $builder->where('domain', $filters['domain']);
        }
        if (!empty($filters['memory_type'])) {
            $builder->where('memory_type', $filters['memory_type']);
        }
        if (!empty($filters['from'])) {
            $builder->whereDate('occurred_at', '>=', $filters['from']);
        }
        if (!empty($filters['to'])) {
            $builder->whereDate('occurred_at', '<=', $filters['to']);
        }

        $candidates = $builder->orderByDesc('occurred_at')->limit(500)->get();
        $entityFilter = is_string($filters['entity'] ?? null) && mb_trim($filters['entity']) !== ''
            ? mb_strtolower(mb_trim($filters['entity']))
            : null;

        $scored = [];
        foreach ($candidates as $item) {
            if ($entityFilter !== null) {
                $ents = array_map('mb_strtolower', $item->entities ?? []);
                $matchedEntity = false;
                foreach ($ents as $en) {
                    if (str_contains($en, $entityFilter)) {
                        $matchedEntity = true;
                        break;
                    }
                }
                if (!$matchedEntity && !str_contains(mb_strtolower($item->content), $entityFilter)) {
                    continue;
                }
            }

            $cosine = $queryVector !== []
                ? $this->cosineSimilarity($queryVector, is_array($item->token_weights) ? $item->token_weights : [])
                : 0.4;

            $ftsBoost = isset($ftsScores[$item->id]) ? 0.35 : 0.0;
            $entityBoost = 0.0;
            foreach ($item->entities ?? [] as $entName) {
                if ($query !== '' && str_contains(mb_strtolower($query), mb_strtolower((string) $entName))) {
                    $entityBoost = 0.25;
                    break;
                }
            }

            $totalScore = round(($cosine * 0.65) + $ftsBoost + $entityBoost, 4);
            if ($queryVector !== [] && $totalScore < 0.05) {
                continue;
            }

            $scored[] = [
                'id' => $item->id,
                'memory_type' => $item->memory_type,
                'domain' => $item->domain,
                'title' => $item->title,
                'content' => $item->content,
                'entities' => $item->entities ?? [],
                'occurred_at' => $item->occurred_at?->format('Y-m-d'),
                'score' => $totalScore,
                'inference_level' => $item->inference_level,
                'verification_status' => $item->verification_status,
                'evidence_tier' => $this->classifyEvidenceTier($item),
                'confidence' => $item->confidence,
                'source_record_id' => $item->source_record_id,
                'journal_entry_id' => $item->journal_entry_id,
            ];
        }

        usort($scored, static fn(array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, max(1, min(50, $limit)));
    }

    /**
     * @param  array<int, string>  $entities
     */
    public function upsertMemory(
        int $journalId,
        string $type,
        string $domain,
        string $title,
        string $content,
        array $entities = [],
        ?string $occurredAt = null,
        string $inferenceLevel = 'observed',
        string $verificationStatus = 'unverified',
        float $confidence = 0.85,
        ?int $sourceRecordId = null,
        ?int $journalEntryId = null,
    ): AiMemoryItem {
        $weights = $this->computeTokenWeights($title . ' ' . $content . ' ' . implode(' ', $entities));
        $keywords = array_slice(array_keys($weights), 0, 15);

        return AiMemoryItem::query()->updateOrCreate([
            'journal_id' => $journalId,
            'memory_type' => $type,
            'title' => mb_substr($title, 0, 255),
        ], [
            'domain' => mb_substr($domain, 0, 48),
            'content' => $content,
            'entities' => array_values(array_unique(array_filter($entities))),
            'keywords' => $keywords,
            'token_weights' => $weights,
            'occurred_at' => $occurredAt,
            'inference_level' => $inferenceLevel,
            'verification_status' => $verificationStatus,
            'confidence' => $confidence,
            'source_record_id' => $sourceRecordId,
            'journal_entry_id' => $journalEntryId,
        ]);
    }

    /**
     * @return array<string, float>
     */
    public function computeTokenWeights(string $text): array
    {
        $clean = mb_strtolower(preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text) ?? '');
        $parts = preg_split('/\s+/u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $counts = [];
        foreach ($parts as $tok) {
            if (mb_strlen($tok) < 3 || in_array($tok, self::STOPWORDS, true)) {
                continue;
            }
            $counts[$tok] = ($counts[$tok] ?? 0) + 1;
        }

        if ($counts === []) {
            return [];
        }

        arsort($counts);
        $top = array_slice($counts, 0, 35, true);
        $normSq = 0.0;
        $weights = [];
        foreach ($top as $tok => $tf) {
            $w = 1.0 + log((float) $tf);
            $weights[$tok] = $w;
            $normSq += $w * $w;
        }

        $norm = sqrt($normSq) ?: 1.0;
        foreach ($weights as $tok => $w) {
            $weights[$tok] = round($w / $norm, 4);
        }

        return $weights;
    }

    /**
     * @param  array<string, float>  $a
     * @param  array<string, float>  $b
     */
    private function cosineSimilarity(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }

        $dot = 0.0;
        foreach ($a as $tok => $w) {
            if (isset($b[$tok])) {
                $dot += ((float) $w) * ((float) $b[$tok]);
            }
        }

        return max(0.0, min(1.0, $dot));
    }

    /**
     * @return array<int, true>
     */
    private function searchFtsIds(int $journalId, string $query): array
    {
        if (DB::getDriverName() !== 'sqlite' || mb_trim($query) === '') {
            return [];
        }

        $tokens = array_keys($this->computeTokenWeights($query));
        if ($tokens === []) {
            return [];
        }

        $ftsExpr = implode(' OR ', array_map(static fn(string $t): string => '"' . str_replace('"', '', $t) . '"*', array_slice($tokens, 0, 6)));

        try {
            $rows = DB::select(
                'SELECT memory_id FROM ai_memory_items_fts WHERE journal_id = ? AND ai_memory_items_fts MATCH ? LIMIT 80',
                [$journalId, $ftsExpr],
            );
            $map = [];
            foreach ($rows as $r) {
                $map[(int) $r->memory_id] = true;
            }

            return $map;
        } catch (Throwable) {
            return [];
        }
    }

    private function classifyEvidenceTier(AiMemoryItem $item): string
    {
        if ($item->verification_status === 'verified' && $item->inference_level === 'observed') {
            return $item->domain === 'journal_note' ? 'user_reported' : 'verified_fact';
        }
        if ($item->source_record_id !== null && in_array($item->inference_level, ['observed', 'extracted'], true)) {
            return 'imported_information';
        }
        if ($item->inference_level === 'calculated') {
            return 'statistical_observation';
        }

        return 'ai_generated_interpretation';
    }
}
