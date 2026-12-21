<?php

declare(strict_types=1);

namespace App\Services\Intelligence;

use App\Models\Decision;
use App\Models\Goal;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalEntity;
use App\Models\LifeEvent;
use App\Models\LifeInsight;
use App\Models\MediaItem;
use App\Models\MobileEvidenceItem;

/**
 * Global Knowledge Retrieval service searching across Events, Entities (People/Places/Organizations/Projects),
 * Decisions, Goals, Media, Documents/Attachments, Insights, AI Memory, and Mobile Evidence.
 */
final class GlobalKnowledgeSearchService
{
    public function __construct(
        private readonly PersonalAiMemoryService $memoryService,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public function searchAllDomains(
        Journal $journal,
        ?string $query,
        ?string $from = null,
        ?string $to = null,
        ?string $domain = null,
    ): array {
        $q = $query !== null ? mb_trim($query) : '';
        if ($q === '' && ($domain === null || $domain === '' || $domain === 'entries')) {
            return [
                'events' => [],
                'entities' => [],
                'decisions' => [],
                'goals' => [],
                'media' => [],
                'documents' => [],
                'insights' => [],
                'memories' => [],
                'mobile_evidence' => [],
            ];
        }

        $like = '%' . $q . '%';
        $wantAll = $domain === null || $domain === '' || $domain === 'all';

        $events = ($wantAll || $domain === 'events')
            ? LifeEvent::query()
                ->where('journal_id', $journal->id)
                ->whereNull('merged_into_event_id')
                ->when($q !== '', static fn($b) => $b->where(static fn($sq) => $sq->where('name', 'like', $like)->orWhere('description', 'like', $like)))
                ->when($from, static fn($b) => $b->whereDate('event_date', '>=', $from))
                ->when($to, static fn($b) => $b->whereDate('event_date', '<=', $to))
                ->orderByDesc('event_date')
                ->limit(25)
                ->get()
                ->all()
            : [];

        $entities = ($wantAll || $domain === 'entities')
            ? JournalEntity::query()
                ->where('journal_id', $journal->id)
                ->whereNull('merged_into_entity_id')
                ->when($q !== '', static fn($b) => $b->where('canonical_name', 'like', $like)->orWhere('description', 'like', $like))
                ->limit(25)
                ->get()
                ->all()
            : [];

        $decisions = ($wantAll || $domain === 'decisions')
            ? Decision::query()
                ->where('journal_id', $journal->id)
                ->when($q !== '', static fn($b) => $b->where(static fn($sq) => $sq->where('title', 'like', $like)->orWhere('problem', 'like', $like)->orWhere('reasoning', 'like', $like)))
                ->when($from, static fn($b) => $b->whereDate('decided_at', '>=', $from))
                ->when($to, static fn($b) => $b->whereDate('decided_at', '<=', $to))
                ->orderByDesc('decided_at')
                ->limit(20)
                ->get()
                ->all()
            : [];

        $goals = ($wantAll || $domain === 'goals')
            ? Goal::query()
                ->where('journal_id', $journal->id)
                ->when($q !== '', static fn($b) => $b->where(static fn($sq) => $sq->where('title', 'like', $like)->orWhere('description', 'like', $like)))
                ->limit(20)
                ->get()
                ->all()
            : [];

        $media = ($wantAll || $domain === 'media')
            ? MediaItem::query()
                ->where('journal_id', $journal->id)
                ->when($q !== '', static fn($b) => $b->where(static fn($sq) => $sq->where('title', 'like', $like)->orWhere('creator', 'like', $like)->orWhere('notes', 'like', $like)))
                ->orderByDesc('consumed_at')
                ->limit(20)
                ->get()
                ->all()
            : [];

        $documents = ($wantAll || $domain === 'documents')
            ? JournalAttachment::query()
                ->where('journal_id', $journal->id)
                ->when($q !== '', static fn($b) => $b->where(static fn($sq) => $sq->where('original_filename', 'like', $like)->orWhere('caption', 'like', $like)))
                ->orderByDesc('taken_at')
                ->limit(20)
                ->get()
                ->all()
            : [];

        $insights = ($wantAll || $domain === 'insights')
            ? LifeInsight::query()
                ->where('journal_id', $journal->id)
                ->when($q !== '', static fn($b) => $b->where(static fn($sq) => $sq->where('title', 'like', $like)->orWhere('description', 'like', $like)))
                ->orderByDesc('generated_at')
                ->limit(15)
                ->get()
                ->all()
            : [];

        $memories = ($wantAll || $domain === 'memories') && $q !== ''
            ? $this->memoryService->retrieve($journal, $q, ['from' => $from, 'to' => $to], 15)
            : [];

        $mobileEvidence = ($wantAll || $domain === 'mobile_evidence')
            ? MobileEvidenceItem::query()
                ->where('journal_id', $journal->id)
                ->when($q !== '', static fn($b) => $b->where(static fn($sq) => $sq->where('collector_id', 'like', $like)->orWhere('event_id', 'like', $like)->orWhere('processing_notes', 'like', $like)))
                ->orderByDesc('occurred_at')
                ->limit(20)
                ->get()
                ->all()
            : [];

        return [
            'events' => $events,
            'entities' => $entities,
            'decisions' => $decisions,
            'goals' => $goals,
            'media' => $media,
            'documents' => $documents,
            'insights' => $insights,
            'memories' => $memories,
            'mobile_evidence' => $mobileEvidence,
        ];
    }
}
