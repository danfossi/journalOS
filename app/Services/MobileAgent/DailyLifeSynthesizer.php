<?php

declare(strict_types=1);

namespace App\Services\MobileAgent;

use App\Actions\Intelligence\RecordDataAssertion;
use App\Actions\Intelligence\RecordLifeEvent;
use App\Actions\UpdateJournalEntryForLLM;
use App\Models\Journal;
use App\Models\JournalDaySynthesis;
use App\Models\JournalEntry;
use App\Models\MediaItem;
use App\Models\MobileEvidenceItem;
use App\Models\SourceRecord;
use App\Services\Intelligence\AiProviderManager;
use App\Services\Intelligence\DecisionIntelligenceService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Rationalizes raw heterogeneous smartphone signals (SMS, WhatsApp, Call Logs, GPS places,
 * Calendar, Health Connect, Screen Time, Photos, Payment Alerts) for a logical day
 * (03:31 -> next day 03:30) into structured diary narratives, modules, fused life events,
 * decisions, and media — supporting both Review Inbox drafts and Auto-Apply modes.
 */
final class DailyLifeSynthesizer
{
    public function __construct(
        private readonly AiProviderManager $aiProvider = new AiProviderManager(),
        private readonly DecisionIntelligenceService $decisionService = new DecisionIntelligenceService(),
    ) {}

    /**
     * List logical dates (`YYYY-MM-DD`) that currently have unsynthesized raw mobile evidence.
     *
     * @return array<int, array{date: string, unsynthesized_count: int, collectors: array<int, string>}>
     */
    public function pendingDates(Journal $journal, int $limitDays = 60): array
    {
        $items = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->whereNull('synthesized_at')
            ->whereNotNull('occurred_at')
            ->orderByDesc('occurred_at')
            ->limit(2500)
            ->get(['id', 'collector_id', 'occurred_at', 'payload']);

        /** @var array<string, array{count: int, collectors: array<string, bool>}> $grouped */
        $grouped = [];

        foreach ($items as $item) {
            $payload = is_array($item->payload) ? $item->payload : [];
            if (EvidenceNoiseFilter::shouldDiscard($item->collector_id, $payload)) {
                continue;
            }
            $logicalDate = $this->logicalDateForTimestamp($item->occurred_at);
            if ($logicalDate === null) {
                continue;
            }
            if (! isset($grouped[$logicalDate])) {
                $grouped[$logicalDate] = ['count' => 0, 'collectors' => []];
            }
            $grouped[$logicalDate]['count']++;
            $grouped[$logicalDate]['collectors'][$item->collector_id] = true;
        }

        krsort($grouped);
        $out = [];
        foreach (array_slice($grouped, 0, max(1, $limitDays), true) as $date => $info) {
            $out[] = [
                'date' => $date,
                'unsynthesized_count' => $info['count'],
                'collectors' => array_keys($info['collectors']),
            ];
        }

        return $out;
    }

    /**
     * Build the clean, noise-free raw evidence dossier for a logical date (`03:31` -> `+1d 03:30`),
     * ready for either internal LLM synthesis or external MCP/REST agent reasoning.
     *
     * @return array{
     *   date: string,
     *   window_start: string,
     *   window_end: string,
     *   evidence_ids: array<int, int>,
     *   total_signals: int,
     *   by_collector: array<string, int>,
     *   known_people_in_journal: array<int, string>,
     *   existing_entry: array{has_manual_notes: bool, existing_notes_preview: string|null, populated_modules: array<int, string>},
     *   signals: array<int, array<string, mixed>>
     * }
     */
    public function collectRawDossierForDate(
        Journal $journal,
        string $dateStr,
        bool $onlyUnsynthesized = false,
    ): array {
        $day = Date::parse($dateStr)->startOfDay();
        $windowStart = $day->copy()->setTime(3, 31, 0);
        $windowEnd = $day->copy()->addDay()->setTime(3, 30, 59);

        $query = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->whereBetween('occurred_at', [$windowStart, $windowEnd])
            ->orderBy('occurred_at');

        if ($onlyUnsynthesized) {
            $query->whereNull('synthesized_at');
        }

        /** @var Collection<int, MobileEvidenceItem> $rawItems */
        $rawItems = $query->limit(400)->get();

        $signals = [];
        $evidenceIds = [];
        /** @var array<string, int> $byCollector */
        $byCollector = [];

        foreach ($rawItems as $item) {
            $p = is_array($item->payload) ? $item->payload : [];
            if (EvidenceNoiseFilter::shouldDiscard($item->collector_id, $p)) {
                continue;
            }

            $evidenceIds[] = $item->id;
            $byCollector[$item->collector_id] = ($byCollector[$item->collector_id] ?? 0) + 1;

            $signals[] = [
                'evidence_id' => $item->id,
                'collector_id' => $item->collector_id,
                'occurred_at' => $item->occurred_at?->toIso8601String(),
                'completeness_level' => $item->completeness_level,
                'payload' => $p,
            ];
        }

        $entry = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->where('year', $day->year)
            ->where('month', $day->month)
            ->where('day', $day->day)
            ->with([
                'richTextNotes',
                'moduleMood',
                'moduleEnergy',
                'moduleWork',
                'modulePhysicalActivity',
                'moduleSleep',
                'moduleHobbies',
                'moduleTravel',
                'moduleDigitalActivity',
                'people',
                'tags',
            ])
            ->first();

        $plainNotes = $entry?->richTextNotes !== null
            ? mb_trim(strip_tags(html_entity_decode((string) ($entry->richTextNotes->body ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
            : '';

        $populatedModules = [];
        if ($entry !== null) {
            if ($entry->moduleMood?->mood !== null) {
                $populatedModules[] = 'mood';
            }
            if ($entry->moduleEnergy?->energy !== null) {
                $populatedModules[] = 'energy';
            }
            if ($entry->moduleWork?->worked !== null) {
                $populatedModules[] = 'work';
            }
            if ($entry->modulePhysicalActivity?->has_done_physical_activity !== null) {
                $populatedModules[] = 'physical_activity';
            }
            if ($entry->moduleSleep?->bedtime !== null || $entry->moduleSleep?->wake_up_time !== null) {
                $populatedModules[] = 'sleep';
            }
            if ($entry->moduleHobbies?->did_hobbies !== null) {
                $populatedModules[] = 'hobbies';
            }
            if ($entry->moduleTravel?->has_traveled_today !== null) {
                $populatedModules[] = 'travel';
            }
        }

        $knownPeople = $journal->people()
            ->orderBy('name')
            ->limit(80)
            ->pluck('name')
            ->filter(static fn(string $n): bool => ! EvidenceNoiseFilter::isUnresolvedPhoneOrGenericName($n))
            ->values()
            ->all();

        return [
            'date' => $day->toDateString(),
            'window_start' => $windowStart->toIso8601String(),
            'window_end' => $windowEnd->toIso8601String(),
            'evidence_ids' => $evidenceIds,
            'total_signals' => count($signals),
            'by_collector' => $byCollector,
            'known_people_in_journal' => $knownPeople,
            'existing_entry' => [
                'has_manual_notes' => $plainNotes !== '',
                'existing_notes_preview' => $plainNotes !== '' ? Str::limit($plainNotes, 300) : null,
                'populated_modules' => $populatedModules,
            ],
            'signals' => $signals,
        ];
    }

    /**
     * Synthesize a logical date using JournalOS's internal AI provider (or heuristic fallback when LLM is disabled),
     * routing either to Review Inbox (`pending_review`) or immediate `auto_applied` based on journal preferences.
     */
    public function synthesizeDate(
        Journal $journal,
        string $dateStr,
        ?bool $forceAutoApply = null,
        ?int $userId = null,
    ): JournalDaySynthesis {
        $dossier = $this->collectRawDossierForDate($journal, $dateStr, onlyUnsynthesized: false);
        $containsFinance = isset($dossier['by_collector']['financial_notifications']);

        $parsedJson = null;
        $sourceEngine = 'rule_assisted_fallback';
        $providerName = null;
        $modelName = null;

        if ($journal->local_llm_enabled && $dossier['total_signals'] > 0) {
            $aiRes = $this->aiProvider->generate(
                journal: $journal,
                systemPrompt: $this->buildSystemPrompt(),
                userPrompt: $this->buildUserPrompt($dossier),
                taskType: 'historical_reconstruction',
                containsFinancialData: $containsFinance,
                userId: $userId,
            );

            if ($aiRes['ok'] && is_string($aiRes['text']) && mb_trim($aiRes['text']) !== '') {
                $decoded = $this->extractJsonObject($aiRes['text']);
                if ($decoded !== null) {
                    $parsedJson = $decoded;
                    $sourceEngine = 'internal_ai';
                    $providerName = $aiRes['provider'];
                    $modelName = $aiRes['model'];
                }
            }
        }

        if ($parsedJson === null) {
            $parsedJson = $this->buildDeterministicFallbackDraft($dossier);
        }

        // Only auto-apply automatically if a real LLM produced it (or forceAutoApply === true);
        // fallback drafts default to pending_review so the user can polish them first.
        $shouldAutoApply = $forceAutoApply ?? (
            $journal->mobile_synthesis_mode === 'auto_apply' && $sourceEngine === 'internal_ai'
        );

        return $this->persistSynthesisProposal(
            journal: $journal,
            dateStr: $dossier['date'],
            proposal: $parsedJson,
            evidenceIds: $dossier['evidence_ids'],
            evidenceSummary: [
                'total_signals' => $dossier['total_signals'],
                'by_collector' => $dossier['by_collector'],
            ],
            sourceEngine: $sourceEngine,
            aiProvider: $providerName,
            aiModel: $modelName,
            autoApply: $shouldAutoApply,
        );
    }

    /**
     * Accept a structured day synthesis submitted by an external MCP / LLM REST agent.
     *
     * @param  array<string, mixed>  $proposal
     */
    public function submitExternalSynthesis(
        Journal $journal,
        string $dateStr,
        array $proposal,
        ?bool $forceAutoApply = null,
        string $agentLabel = 'external_mcp_or_api',
    ): JournalDaySynthesis {
        $dossier = $this->collectRawDossierForDate($journal, $dateStr, onlyUnsynthesized: false);
        $shouldAutoApply = $forceAutoApply ?? ($journal->mobile_synthesis_mode === 'auto_apply');

        return $this->persistSynthesisProposal(
            journal: $journal,
            dateStr: $dossier['date'],
            proposal: $proposal,
            evidenceIds: is_array($proposal['evidence_ids'] ?? null)
                ? array_values(array_map('intval', $proposal['evidence_ids']))
                : $dossier['evidence_ids'],
            evidenceSummary: [
                'total_signals' => $dossier['total_signals'],
                'by_collector' => $dossier['by_collector'],
            ],
            sourceEngine: 'external_mcp_or_api',
            aiProvider: 'external_agent',
            aiModel: mb_substr($agentLabel, 0, 120),
            autoApply: $shouldAutoApply,
        );
    }

    /**
     * Approve & apply a synthesis (with optional human edits from the Review UI) into the journal entry,
     * preserving any pre-existing manual notes and modules.
     *
     * @param  array{notes?: string|null, modules?: array<string, mixed>|null}|null  $overrides
     */
    public function applySynthesis(
        JournalDaySynthesis $synthesis,
        ?array $overrides = null,
        bool $isAutoApply = false,
    ): JournalDaySynthesis {
        $journal = $synthesis->journal;
        $d = $synthesis->synthesis_date;

        $notesToApply = array_key_exists('notes', $overrides ?? [])
            ? $overrides['notes']
            : $synthesis->proposed_notes;

        $rawModules = is_array($overrides['modules'] ?? null)
            ? $overrides['modules']
            : (is_array($synthesis->proposed_modules) ? $synthesis->proposed_modules : []);

        return DB::transaction(function () use ($synthesis, $journal, $d, $notesToApply, $rawModules, $isAutoApply): JournalDaySynthesis {
            $entry = JournalEntry::query()->firstOrCreate([
                'journal_id' => $journal->id,
                'year' => $d->year,
                'month' => $d->month,
                'day' => $d->day,
            ]);

            $entry->load([
                'richTextNotes',
                'moduleMood',
                'moduleEnergy',
                'moduleWork',
                'modulePhysicalActivity',
                'moduleSleep',
                'moduleHobbies',
                'moduleTravel',
                'people',
                'tags',
            ]);

            $existingPlain = $entry->richTextNotes !== null
                ? mb_trim(strip_tags(html_entity_decode((string) ($entry->richTextNotes->body ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
                : '';

            $finalNotes = is_string($notesToApply) && mb_trim($notesToApply) !== ''
                ? mb_trim($notesToApply)
                : null;
            $appendNotes = false;

            if ($finalNotes !== null && $existingPlain !== '') {
                if (str_contains($existingPlain, mb_substr($finalNotes, 0, min(60, mb_strlen($finalNotes))))) {
                    $finalNotes = null;
                } else {
                    $appendNotes = true;
                }
            }

            $safeModules = $this->filterNonDestructiveModules($entry, $rawModules);

            // Apply notes + modules through UpdateJournalEntryForLLM with per-module fallback if an LLM hallucinated an enum
            try {
                if ($finalNotes !== null || $safeModules !== []) {
                    $entry = new UpdateJournalEntryForLLM(
                        journal: $journal,
                        year: $d->year,
                        month: $d->month,
                        day: $d->day,
                        notes: $finalNotes,
                        appendNotes: $appendNotes,
                        modules: $safeModules,
                        provenance: [
                            'source_type' => 'mobile_agent',
                            'source_identifier' => 'synthesis:' . $synthesis->id . ':' . $d->toDateString(),
                            'inference_level' => 'extracted',
                            'confidence' => $synthesis->confidence ?? 0.85,
                        ],
                        bypassLlmGateForOwnerReview: true,
                    )->execute();
                }
            } catch (ValidationException) {
                // If one inferred module had an invalid enum value, still apply notes + people_tags safely
                $fallbackModules = isset($safeModules['people_tags']) ? ['people_tags' => $safeModules['people_tags']] : [];
                if ($finalNotes !== null || $fallbackModules !== []) {
                    $entry = new UpdateJournalEntryForLLM(
                        journal: $journal,
                        year: $d->year,
                        month: $d->month,
                        day: $d->day,
                        notes: $finalNotes,
                        appendNotes: $appendNotes,
                        modules: $fallbackModules,
                        bypassLlmGateForOwnerReview: true,
                    )->execute();
                }
            }

            $firstSource = $this->resolvePrimarySourceForEvidence($journal, $synthesis->evidence_ids ?? []);

            // Persist fused Life Events
            foreach ((array) ($synthesis->proposed_events ?? []) as $ev) {
                if (! is_array($ev) || ! is_string($ev['name'] ?? null) || mb_trim($ev['name']) === '') {
                    continue;
                }
                try {
                    new RecordLifeEvent(
                        journal: $journal,
                        eventType: is_string($ev['event_type'] ?? null) ? $ev['event_type'] : 'other',
                        name: mb_trim($ev['name']),
                        description: is_string($ev['description'] ?? null) ? $ev['description'] : null,
                        entry: $entry,
                        eventDate: $d->toDateString(),
                        startedAt: is_string($ev['started_at'] ?? null) ? $ev['started_at'] : null,
                        durationMinutes: isset($ev['duration_minutes']) && is_numeric($ev['duration_minutes']) ? (int) $ev['duration_minutes'] : null,
                        status: 'actual',
                        inferenceLevel: 'extracted',
                        verificationStatus: $isAutoApply ? 'unverified' : 'verified',
                        confidence: $synthesis->confidence ?? 0.85,
                        extractionMethod: 'daily_life_synthesizer',
                        sourceRecord: $firstSource,
                        people: is_array($ev['people'] ?? null) ? $ev['people'] : [],
                        locations: is_array($ev['locations'] ?? null) ? $ev['locations'] : [],
                        projects: is_array($ev['projects'] ?? null) ? $ev['projects'] : [],
                        allowAutoFusion: true,
                    )->execute();
                } catch (Throwable) {
                }
            }

            // Persist extracted Decisions
            foreach ((array) ($synthesis->proposed_decisions ?? []) as $dec) {
                if (! is_array($dec) || ! is_string($dec['title'] ?? null) || mb_trim($dec['title']) === '') {
                    continue;
                }
                try {
                    $this->decisionService->createDecision($journal, [
                        'journal_entry_id' => $entry->id,
                        'title' => mb_trim($dec['title']),
                        'decided_at' => $d->toDateString(),
                        'domain' => is_string($dec['domain'] ?? null) ? $dec['domain'] : 'personal',
                        'context' => is_string($dec['context'] ?? null) ? $dec['context'] : null,
                        'selected_option' => is_string($dec['selected_option'] ?? null) ? $dec['selected_option'] : null,
                        'reasoning' => is_string($dec['reasoning'] ?? null) ? $dec['reasoning'] : null,
                        'expected_outcomes' => is_string($dec['expected_outcomes'] ?? null) ? $dec['expected_outcomes'] : null,
                        'related_people' => is_array($dec['related_people'] ?? null) ? $dec['related_people'] : null,
                        'source_record_id' => $firstSource?->id,
                    ]);
                } catch (Throwable) {
                }
            }

            // Persist extracted Media & Culture items
            foreach ((array) ($synthesis->proposed_media ?? []) as $med) {
                if (! is_array($med) || ! is_string($med['title'] ?? null) || mb_trim($med['title']) === '') {
                    continue;
                }
                $mType = is_string($med['media_type'] ?? null) && in_array($med['media_type'], MediaItem::MEDIA_TYPES, true)
                    ? $med['media_type']
                    : 'movie';

                MediaItem::query()->firstOrCreate([
                    'journal_id' => $journal->id,
                    'media_type' => $mType,
                    'title' => mb_trim($med['title']),
                ], [
                    'journal_entry_id' => $entry->id,
                    'creator' => is_string($med['creator'] ?? null) ? $med['creator'] : null,
                    'consumed_at' => $d->toDateString(),
                    'completion_status' => 'completed',
                    'notes' => is_string($med['notes'] ?? null) ? $med['notes'] : null,
                    'source_record_id' => $firstSource?->id,
                ]);
            }

            // Persist extracted DataAssertions (personal facts)
            foreach ((array) ($synthesis->proposed_assertions ?? []) as $asrt) {
                if (! is_array($asrt) || ! is_string($asrt['attribute_key'] ?? null)) {
                    continue;
                }
                try {
                    new RecordDataAssertion(
                        journal: $journal,
                        domain: is_string($asrt['domain'] ?? null) ? $asrt['domain'] : 'personal',
                        attributeKey: $asrt['attribute_key'],
                        value: $asrt['value'] ?? null,
                        unit: is_string($asrt['unit'] ?? null) ? $asrt['unit'] : null,
                        assertionKind: 'fact',
                        inferenceLevel: 'extracted',
                        verificationStatus: $isAutoApply ? 'unverified' : 'verified',
                        confidence: $synthesis->confidence ?? 0.85,
                        extractionMethod: 'daily_life_synthesizer',
                        entry: $entry,
                        observedAt: $d,
                        evidences: $firstSource !== null ? [['source' => $firstSource]] : [],
                    )->execute();
                } catch (Throwable) {
                }
            }

            // Mark covered mobile evidence items as synthesized
            $evIds = array_values(array_filter(array_map('intval', $synthesis->evidence_ids ?? [])));
            if ($evIds !== []) {
                MobileEvidenceItem::query()
                    ->where('journal_id', $journal->id)
                    ->whereIn('id', $evIds)
                    ->update(['synthesized_at' => now()]);
            }

            $synthesis->update([
                'journal_entry_id' => $entry->id,
                'proposed_notes' => is_string($notesToApply) ? $notesToApply : $synthesis->proposed_notes,
                'status' => $isAutoApply ? JournalDaySynthesis::STATUS_AUTO_APPLIED : JournalDaySynthesis::STATUS_APPROVED,
                'reviewed_at' => now(),
                'applied_at' => now(),
            ]);

            return $synthesis->fresh() ?? $synthesis;
        });
    }

    public function rejectSynthesis(JournalDaySynthesis $synthesis, bool $markEvidenceHandled = true): JournalDaySynthesis
    {
        if ($markEvidenceHandled && is_array($synthesis->evidence_ids) && $synthesis->evidence_ids !== []) {
            MobileEvidenceItem::query()
                ->where('journal_id', $synthesis->journal_id)
                ->whereIn('id', $synthesis->evidence_ids)
                ->update(['synthesized_at' => now()]);
        }

        $synthesis->update([
            'status' => JournalDaySynthesis::STATUS_REJECTED,
            'reviewed_at' => now(),
        ]);

        return $synthesis;
    }

    /**
     * @param  array<string, mixed>  $proposal
     * @param  array<int, int>  $evidenceIds
     * @param  array<string, mixed>  $evidenceSummary
     */
    private function persistSynthesisProposal(
        Journal $journal,
        string $dateStr,
        array $proposal,
        array $evidenceIds,
        array $evidenceSummary,
        string $sourceEngine,
        ?string $aiProvider,
        ?string $aiModel,
        bool $autoApply,
    ): JournalDaySynthesis {
        $d = Date::parse($dateStr);
        $entry = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->where('year', $d->year)
            ->where('month', $d->month)
            ->where('day', $d->day)
            ->first();

        // Replace any existing unreviewed draft for the same date rather than stacking duplicate drafts
        $existingDraft = JournalDaySynthesis::query()
            ->where('journal_id', $journal->id)
            ->whereDate('synthesis_date', $d->toDateString())
            ->where('status', JournalDaySynthesis::STATUS_PENDING_REVIEW)
            ->first();

        $attributes = [
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry?->id,
            'synthesis_date' => $d->toDateString(),
            'status' => JournalDaySynthesis::STATUS_PENDING_REVIEW,
            'source_engine' => $sourceEngine,
            'ai_provider' => $aiProvider,
            'ai_model' => $aiModel,
            'proposed_notes' => is_string($proposal['notes'] ?? null) ? mb_trim($proposal['notes']) : null,
            'proposed_modules' => is_array($proposal['modules'] ?? null) ? $proposal['modules'] : [],
            'proposed_events' => is_array($proposal['events'] ?? null) ? array_values($proposal['events']) : [],
            'proposed_decisions' => is_array($proposal['decisions'] ?? null) ? array_values($proposal['decisions']) : [],
            'proposed_media' => is_array($proposal['media'] ?? null) ? array_values($proposal['media']) : [],
            'proposed_assertions' => is_array($proposal['assertions'] ?? null) ? array_values($proposal['assertions']) : [],
            'evidence_ids' => $evidenceIds,
            'evidence_summary' => $evidenceSummary,
            'confidence' => isset($proposal['confidence']) && is_numeric($proposal['confidence'])
                ? max(0.0, min(1.0, (float) $proposal['confidence']))
                : 0.82,
        ];

        if ($existingDraft !== null) {
            $existingDraft->update($attributes);
            $record = $existingDraft->fresh() ?? $existingDraft;
        } else {
            $record = JournalDaySynthesis::query()->create($attributes);
        }

        if ($autoApply) {
            return $this->applySynthesis($record, null, isAutoApply: true);
        }

        return $record;
    }

    /**
     * @param  array<string, mixed>  $proposed
     * @return array<string, mixed>
     */
    private function filterNonDestructiveModules(JournalEntry $entry, array $proposed): array
    {
        $safe = [];
        foreach ($proposed as $modKey => $modVal) {
            if (! is_string($modKey) || ! is_array($modVal) || $modVal === []) {
                continue;
            }

            if ($modKey === 'mood' && $entry->moduleMood?->mood !== null) {
                continue;
            }
            if ($modKey === 'energy' && $entry->moduleEnergy?->energy !== null) {
                continue;
            }
            if ($modKey === 'work' && $entry->moduleWork?->worked !== null) {
                continue;
            }
            if ($modKey === 'physical_activity' && $entry->modulePhysicalActivity?->has_done_physical_activity !== null) {
                continue;
            }
            if ($modKey === 'sleep' && ($entry->moduleSleep?->bedtime !== null || $entry->moduleSleep?->wake_up_time !== null)) {
                continue;
            }
            if ($modKey === 'hobbies' && $entry->moduleHobbies?->did_hobbies !== null) {
                continue;
            }
            if ($modKey === 'travel' && $entry->moduleTravel?->has_traveled_today !== null) {
                continue;
            }

            if ($modKey === 'people_tags') {
                $existingPeople = $entry->people->pluck('name')->all();
                $newPeople = array_filter(
                    is_array($modVal['people'] ?? null) ? $modVal['people'] : [],
                    static fn(mixed $p): bool => is_string($p) && ! EvidenceNoiseFilter::isUnresolvedPhoneOrGenericName($p),
                );
                $existingTags = $entry->tags->pluck('name')->all();
                $newTags = array_filter(
                    is_array($modVal['tags'] ?? null) ? $modVal['tags'] : [],
                    static fn(mixed $t): bool => is_string($t) && mb_trim($t) !== '',
                );

                $mergedPeople = array_values(array_unique(array_merge($existingPeople, $newPeople)));
                $mergedTags = array_values(array_unique(array_merge($existingTags, $newTags)));

                $pt = [];
                if ($mergedPeople !== []) {
                    $pt['people'] = array_slice($mergedPeople, 0, 25);
                }
                if ($mergedTags !== []) {
                    $pt['tags'] = array_slice($mergedTags, 0, 15);
                }
                if ($pt !== []) {
                    $safe['people_tags'] = $pt;
                }

                continue;
            }

            $safe[$modKey] = $modVal;
        }

        return $safe;
    }

    /**
     * @param  array<int, int>  $evidenceIds
     */
    private function resolvePrimarySourceForEvidence(Journal $journal, array $evidenceIds): ?SourceRecord
    {
        if ($evidenceIds === []) {
            return null;
        }

        $srId = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->whereIn('id', $evidenceIds)
            ->whereNotNull('source_record_id')
            ->value('source_record_id');

        return $srId !== null ? SourceRecord::query()->find((int) $srId) : null;
    }

    private function logicalDateForTimestamp(?Carbon $ts): ?string
    {
        if ($ts === null) {
            return null;
        }
        // Messages/GPS between 00:00 and 03:30 belong to the previous evening's logical day
        if ($ts->hour < 3 || ($ts->hour === 3 && $ts->minute <= 30)) {
            return $ts->copy()->subDay()->toDateString();
        }

        return $ts->toDateString();
    }

    private function buildSystemPrompt(): string
    {
        return <<<'PROMPT'
Sei l'Intelligence Engine & Archivista Personale di JournalOS.
Riceverai un dossier JSON con i segnali grezzi raccolti dallo smartphone dell'utente in una singola giornata (chiamate, SMS, WhatsApp, luoghi GPS, calendario, allenamenti/sonno Health Connect, screen time, foto, pagamenti).

REGOLE TASSATIVE:
1. NON fare MAI copia/incolla di log o elenchi meccanici. Trasforma gli indizi in un racconto diaristico naturale, umano, concreto, in ITALIANO e in PRIMA PERSONA ("Oggi...", "Nel pomeriggio..."), leggibile anche tra 10 anni.
2. Ignora qualsiasi rumore residuo (micro-messaggi tipo "ok", "arrivo", notifiche banali).
3. FONDI più segnali correlati (es. evento calendario + messaggi WhatsApp + luogo GPS + foto + pagamento) in UN UNICO evento reale dentro `events[]`.
4. ANTI-ALLUCINAZIONE: compila un modulo SOLO se supportato chiaramente dalle evidenze del giorno. Se un dato non emerge (es. umore o sonno non deducibili), OMETTILO.
5. Normalizza i nomi delle persone usando `known_people_in_journal` quando corrispondono, e non inserire MAI numeri di telefono come nomi di persona.

Rispondi ESCLUSIVAMENTE con un singolo oggetto JSON valido (senza testo fuori dal JSON) con questa struttura:
{
  "notes": "Racconto diaristico vivido in prima persona in italiano...",
  "confidence": 0.88,
  "modules": {
    "day_type": { "day_type": "workday|day off|weekend|vacation|sick day" },
    "mood": { "mood": "terrible|bad|okay|good|great" },
    "energy": { "energy": "very low|low|normal|high|very high" },
    "work": { "worked": "yes|no", "work_mode": "remote|on-site|hybrid", "work_load": "light|medium|heavy" },
    "physical_activity": { "has_done_physical_activity": "yes|no", "activity_types": ["weights","running","walking","gym","motorsport","other"], "duration_minutes": 60 },
    "travel": { "has_traveled": "yes|no", "travel_modes": ["car","train","plane","walk","other"] },
    "hobbies": { "did_hobbies": "yes|no", "hobby_types": ["music_instrument","gaming","concerts_live","motorsport","tech_homelab","movies_tv","art_creative","other"] },
    "social_density": { "social_density": "alone|few people|crowd|too much" },
    "people_tags": { "people": ["Nome Canonico"], "tags": ["tag-kebab-case"] }
  },
  "events": [
    {
      "event_type": "meeting|workout|dinner|trip|social|hobby|purchase|other",
      "name": "Titolo sintetico evento reale fuso",
      "description": "Contesto concreto...",
      "duration_minutes": 90,
      "people": ["Nome Canonico"],
      "locations": ["Luogo"]
    }
  ],
  "decisions": [
    { "title": "Decisione presa", "domain": "career|personal|finance|health|relationships|projects|lifestyle", "context": "...", "selected_option": "...", "reasoning": "..." }
  ],
  "media": [
    { "media_type": "movie|series|book|videogame|music|podcast|course", "title": "Titolo opera" }
  ],
  "assertions": [
    { "domain": "health|career|personal|projects", "attribute_key": "chiave_fatto", "value": "valore" }
  ]
}
PROMPT;
    }

    /**
     * @param  array<string, mixed>  $dossier
     */
    private function buildUserPrompt(array $dossier): string
    {
        return "Dossier evidenze smartphone per la data logica {$dossier['date']}:\n"
            . json_encode($dossier, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /**
     * Deterministic human-readable Italian synthesis draft used when no internal LLM provider is enabled yet.
     * Aggregates contacts, calls duration, conversations, places, appointments, workouts, and photos into prose.
     *
     * @param  array<string, mixed>  $dossier
     * @return array<string, mixed>
     */
    private function buildDeterministicFallbackDraft(array $dossier): array
    {
        $people = [];
        $places = [];
        $tags = [];
        $events = [];
        $callSummaries = [];
        $chatTopics = [];
        $photoCount = 0;

        foreach ($dossier['signals'] as $sig) {
            $cid = (string) $sig['collector_id'];
            $p = is_array($sig['payload']) ? $sig['payload'] : [];

            if ($cid === 'call_logs') {
                $who = mb_trim((string) ($p['contact_name'] ?? ''));
                $sec = (int) ($p['duration_seconds'] ?? 0);
                if ($who !== '' && ! EvidenceNoiseFilter::isUnresolvedPhoneOrGenericName($who) && $sec >= 15) {
                    $people[$who] = true;
                    $mins = max(1, (int) round($sec / 60));
                    $callSummaries[$who] = ($callSummaries[$who] ?? 0) + $mins;
                }
            } elseif (in_array($cid, ['whatsapp_communications', 'sms_messages', 'messaging_notifications'], true)) {
                $who = mb_trim((string) ($p['contact_name'] ?? $p['sender'] ?? ''));
                $txt = mb_trim((string) ($p['message_excerpt'] ?? ''));
                if ($who !== '' && ! EvidenceNoiseFilter::isUnresolvedPhoneOrGenericName($who)) {
                    $people[$who] = true;
                }
                if (mb_strlen($txt) >= 18 && count($chatTopics) < 4) {
                    $prefix = ($who !== '' && ! EvidenceNoiseFilter::isUnresolvedPhoneOrGenericName($who)) ? "{$who}: " : '';
                    $chatTopics[] = $prefix . Str::limit($txt, 110);
                }
            } elseif ($cid === 'gps_location') {
                $place = mb_trim((string) ($p['place_name'] ?? ''));
                if ($place !== '') {
                    $places[$place] = true;
                }
            } elseif ($cid === 'calendar_events') {
                $title = mb_trim((string) ($p['title'] ?? ''));
                if ($title !== '') {
                    $tags['appuntamento'] = true;
                    $events[] = [
                        'event_type' => 'meeting',
                        'name' => $title,
                        'description' => is_string($p['description'] ?? null) ? $p['description'] : null,
                        'duration_minutes' => isset($p['duration_minutes']) ? (int) $p['duration_minutes'] : null,
                        'locations' => is_string($p['location'] ?? null) && $p['location'] !== '' ? [$p['location']] : [],
                    ];
                }
            } elseif ($cid === 'personal_media') {
                $photoCount++;
            }
        }

        $sentences = [];
        if ($places !== []) {
            $sentences[] = 'Spostamenti/luoghi rilevati nella giornata: ' . implode(', ', array_keys($places)) . '.';
        }
        if ($events !== []) {
            $evNames = array_map(static fn(array $e): string => (string) $e['name'], $events);
            $sentences[] = 'In programma a calendario: ' . implode('; ', $evNames) . '.';
        }
        if ($callSummaries !== []) {
            $parts = [];
            foreach ($callSummaries as $name => $mins) {
                $parts[] = "{$name} (~{$mins} min)";
            }
            $sentences[] = 'Conversazioni telefoniche significative con ' . implode(', ', $parts) . '.';
        }
        if ($chatTopics !== []) {
            $sentences[] = 'Dalle conversazioni del giorno: ' . implode(' | ', $chatTopics) . '.';
        }
        if ($photoCount > 0) {
            $sentences[] = "Scattate o salvate {$photoCount} foto nella galleria.";
            $tags['fotografie'] = true;
        }

        $dayObj = Date::parse((string) $dossier['date']);
        $isWeekend = $dayObj->isWeekend();

        $modules = [
            'day_type' => ['day_type' => $isWeekend ? 'weekend' : 'workday'],
        ];
        if ($people !== [] || $tags !== []) {
            $modules['people_tags'] = [
                'people' => array_keys($people),
                'tags' => array_keys($tags),
            ];
        }

        return [
            'notes' => $sentences !== []
                ? implode(' ', $sentences)
                : 'Segnali minimi raccolti dallo smartphone senza eventi narrativi rilevanti.',
            'confidence' => 0.72,
            'modules' => $modules,
            'events' => $events,
            'decisions' => [],
            'media' => [],
            'assertions' => [],
        ];
    }

    /**
     * Extract a JSON object from an LLM response even if wrapped in ```json fences.
     *
     * @return array<string, mixed>|null
     */
    private function extractJsonObject(string $raw): ?array
    {
        $clean = mb_trim($raw);
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/su', $clean, $m) === 1) {
            $clean = $m[1];
        } else {
            $firstBrace = mb_strpos($clean, '{');
            $lastBrace = mb_strrpos($clean, '}');
            if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
                $clean = mb_substr($clean, $firstBrace, $lastBrace - $firstBrace + 1);
            }
        }

        try {
            $decoded = json_decode($clean, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : null;
        } catch (Throwable) {
            return null;
        }
    }
}
