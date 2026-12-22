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
        private readonly CrossSourceDayAnalyzer $analyzer = new CrossSourceDayAnalyzer(),
    ) {}

    /**
     * List logical dates (`YYYY-MM-DD`) that currently have unsynthesized raw mobile evidence
     * without an up-to-date pending review draft.
     *
     * @return array<int, array{date: string, unsynthesized_count: int, collectors: array<int, string>}>
     */
    public function pendingDates(Journal $journal, int $limitDays = 365): array
    {
        $items = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->whereNull('synthesized_at')
            ->whereNotNull('occurred_at')
            ->orderByDesc('occurred_at')
            ->get(['id', 'collector_id', 'occurred_at', 'received_at', 'payload']);

        $activeDrafts = JournalDaySynthesis::query()
            ->where('journal_id', $journal->id)
            ->where('status', JournalDaySynthesis::STATUS_PENDING_REVIEW)
            ->get(['synthesis_date', 'updated_at'])
            ->keyBy(static fn(JournalDaySynthesis $s): string => $s->synthesis_date->toDateString());

        $noiseIds = [];
        /** @var array<string, array{count: int, collectors: array<string, bool>, latest_received: Carbon|null}> $grouped */
        $grouped = [];

        foreach ($items as $item) {
            $payload = is_array($item->payload) ? $item->payload : [];
            if (EvidenceNoiseFilter::shouldDiscard($item->collector_id, $payload)) {
                $noiseIds[] = $item->id;

                continue;
            }
            $logicalDate = $this->logicalDateForTimestamp($item->occurred_at);
            if ($logicalDate === null) {
                continue;
            }
            if (!isset($grouped[$logicalDate])) {
                $grouped[$logicalDate] = ['count' => 0, 'collectors' => [], 'latest_received' => null];
            }
            $grouped[$logicalDate]['count']++;
            $grouped[$logicalDate]['collectors'][$item->collector_id] = true;
            if ($item->received_at !== null && ($grouped[$logicalDate]['latest_received'] === null || $item->received_at->gt($grouped[$logicalDate]['latest_received']))) {
                $grouped[$logicalDate]['latest_received'] = $item->received_at;
            }
        }

        if ($noiseIds !== []) {
            foreach (array_chunk($noiseIds, 500) as $chunk) {
                MobileEvidenceItem::query()
                    ->where('journal_id', $journal->id)
                    ->whereIn('id', $chunk)
                    ->update(['synthesized_at' => now()]);
            }
        }

        krsort($grouped);
        $todayStr = now()->toDateString();
        $out = [];
        foreach ($grouped as $date => $info) {
            if ($date > $todayStr) {
                continue;
            }
            /** @var JournalDaySynthesis|null $draft */
            $draft = $activeDrafts->get($date);
            if ($draft !== null && ($info['latest_received'] === null || $info['latest_received']->lte($draft->updated_at))) {
                continue;
            }

            $out[] = [
                'date' => $date,
                'unsynthesized_count' => $info['count'],
                'collectors' => array_keys($info['collectors']),
            ];

            if (count($out) >= max(1, $limitDays)) {
                break;
            }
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
        $rawItems = $query->limit(2500)->get();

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
                'moduleDayType',
                'moduleWeather',
                'modulePrimaryObligation',
                'moduleHygiene',
                'moduleShopping',
                'moduleMeals',
                'moduleSocialDensity',
                'moduleSocialEvents',
                'moduleCognitiveLoad',
                'moduleReading',
                'moduleSubstancesHabits',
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

        $dossier = [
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

        $dossier['cross_source_analysis'] = $this->analyzer->analyze($journal, $dossier);

        return $dossier;
    }

    /**
     * Synthesize a logical date using JournalOS's internal AI provider (merged with objective cross-source
     * smartphone telemetry) or the deterministic CrossSourceDayAnalyzer when LLM is disabled,
     * routing either to Review Inbox (`pending_review`) or immediate `auto_applied` based on journal preferences.
     */
    public function synthesizeDate(
        Journal $journal,
        string $dateStr,
        ?bool $forceAutoApply = null,
        ?int $userId = null,
    ): JournalDaySynthesis {
        if (Date::parse($dateStr)->toDateString() > now()->toDateString()) {
            throw ValidationException::withMessages([
                'date' => 'Future dates cannot be synthesized.',
            ]);
        }

        $dossier = $this->collectRawDossierForDate($journal, $dateStr, onlyUnsynthesized: false);
        $containsFinance = isset($dossier['by_collector']['financial_notifications']);
        /** @var array<string, mixed> $crossSource */
        $crossSource = is_array($dossier['cross_source_analysis'] ?? null)
            ? $dossier['cross_source_analysis']
            : $this->analyzer->analyze($journal, $dossier);

        $parsedJson = null;
        $sourceEngine = 'cross_source_intelligence';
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
                    $parsedJson = $this->mergeObjectiveTelemetry($decoded, $crossSource);
                    $sourceEngine = 'internal_ai';
                    $providerName = $aiRes['provider'];
                    $modelName = $aiRes['model'];
                }
            }
        }

        if ($parsedJson === null) {
            $parsedJson = $crossSource;
        }

        $shouldAutoApply = $forceAutoApply ?? ($journal->mobile_synthesis_mode === 'auto_apply');

        return $this->persistSynthesisProposal(
            journal: $journal,
            dateStr: $dossier['date'],
            proposal: $parsedJson,
            evidenceIds: $dossier['evidence_ids'],
            evidenceSummary: [
                'total_signals' => $dossier['total_signals'],
                'by_collector' => $dossier['by_collector'],
                'telemetry_summary' => $crossSource['telemetry_summary'] ?? null,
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
        if (Date::parse($dateStr)->toDateString() > now()->toDateString()) {
            throw ValidationException::withMessages([
                'date' => 'Future dates cannot be synthesized.',
            ]);
        }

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
        bool $allowReplaceMachineNotes = false,
    ): JournalDaySynthesis {
        $journal = $synthesis->relationLoaded('journal') && $synthesis->journal !== null
            ? $synthesis->journal
            : Journal::query()->findOrFail($synthesis->journal_id);
        $d = $synthesis->synthesis_date;

        if ($d->toDateString() > now()->toDateString()) {
            $synthesis->update([
                'status' => JournalDaySynthesis::STATUS_REJECTED,
                'reviewed_at' => now(),
            ]);

            return $synthesis->fresh() ?? $synthesis;
        }

        $notesToApply = array_key_exists('notes', $overrides ?? [])
            ? $overrides['notes']
            : $synthesis->proposed_notes;

        $rawModules = is_array($overrides['modules'] ?? null)
            ? $overrides['modules']
            : (is_array($synthesis->proposed_modules) ? $synthesis->proposed_modules : []);

        return DB::transaction(function () use ($synthesis, $journal, $d, $notesToApply, $rawModules, $isAutoApply, $allowReplaceMachineNotes): JournalDaySynthesis {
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
                'moduleDayType',
                'moduleWeather',
                'modulePrimaryObligation',
                'moduleHygiene',
                'moduleShopping',
                'moduleMeals',
                'moduleSocialDensity',
                'moduleSocialEvents',
                'moduleCognitiveLoad',
                'moduleReading',
                'moduleSubstancesHabits',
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
                $existingMatchesMachineSynthesis = $allowReplaceMachineNotes && $this->matchesPreviousMachineNotes($journal, $d->toDateString(), $existingPlain, $synthesis->id);
                if ($existingMatchesMachineSynthesis) {
                    $appendNotes = false;
                } elseif (str_contains($existingPlain, mb_substr($finalNotes, 0, min(60, mb_strlen($finalNotes))))) {
                    $finalNotes = null;
                } else {
                    $appendNotes = true;
                }
            }

            $safeModules = $this->filterNonDestructiveModules($entry, $rawModules);

            // Apply notes + modules through UpdateJournalEntryForLLM with per-module fallback so
            // one invalid enum value never drops notes or other valid inferred modules.
            $provenanceMeta = [
                'source_type' => 'mobile_agent',
                'source_identifier' => 'synthesis:' . $synthesis->id . ':' . $d->toDateString(),
                'inference_level' => 'extracted',
                'confidence' => $synthesis->confidence ?? 0.85,
            ];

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
                        provenance: $provenanceMeta,
                        bypassLlmGateForOwnerReview: true,
                    )->execute();
                }
            } catch (ValidationException) {
                if ($finalNotes !== null) {
                    try {
                        $entry = new UpdateJournalEntryForLLM(
                            journal: $journal,
                            year: $d->year,
                            month: $d->month,
                            day: $d->day,
                            notes: $finalNotes,
                            appendNotes: $appendNotes,
                            bypassLlmGateForOwnerReview: true,
                        )->execute();
                    } catch (Throwable) {
                    }
                }

                foreach ($safeModules as $modKey => $modVal) {
                    try {
                        $entry = new UpdateJournalEntryForLLM(
                            journal: $journal,
                            year: $d->year,
                            month: $d->month,
                            day: $d->day,
                            modules: [$modKey => $modVal],
                            provenance: $provenanceMeta,
                            bypassLlmGateForOwnerReview: true,
                        )->execute();
                    } catch (Throwable) {
                    }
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

            // Mark ALL mobile evidence items covered by this logical day window (03:31 -> +1d 03:30) as synthesized
            $this->markWindowEvidenceSynthesized($journal, $d->toDateString(), $synthesis->evidence_ids ?? []);

            $synthesis->update([
                'journal_entry_id' => $entry->id,
                'proposed_notes' => is_string($notesToApply) ? $notesToApply : $synthesis->proposed_notes,
                'status' => $isAutoApply ? JournalDaySynthesis::STATUS_AUTO_APPLIED : JournalDaySynthesis::STATUS_APPROVED,
                'reviewed_at' => now(),
                'applied_at' => now(),
            ]);

            try {
                new \App\Services\Tracking\GoalSyncService()->syncLinkedGoals($journal);
            } catch (Throwable) {
            }

            return $synthesis->fresh() ?? $synthesis;
        });
    }

    public function rejectSynthesis(JournalDaySynthesis $synthesis, bool $markEvidenceHandled = true): JournalDaySynthesis
    {
        $journal = $synthesis->relationLoaded('journal') && $synthesis->journal !== null
            ? $synthesis->journal
            : Journal::query()->findOrFail($synthesis->journal_id);

        if ($markEvidenceHandled) {
            $this->markWindowEvidenceSynthesized(
                $journal,
                $synthesis->synthesis_date->toDateString(),
                is_array($synthesis->evidence_ids) ? $synthesis->evidence_ids : [],
            );
        }

        $synthesis->update([
            'status' => JournalDaySynthesis::STATUS_REJECTED,
            'reviewed_at' => now(),
        ]);

        return $synthesis;
    }

    /**
     * @param  array<int, int>  $evidenceIds
     */
    private function markWindowEvidenceSynthesized(Journal $journal, string $dateStr, array $evidenceIds): void
    {
        $now = now();
        $evIds = array_values(array_filter(array_map('intval', $evidenceIds)));
        if ($evIds !== []) {
            foreach (array_chunk($evIds, 500) as $chunk) {
                MobileEvidenceItem::query()
                    ->where('journal_id', $journal->id)
                    ->whereIn('id', $chunk)
                    ->whereNull('synthesized_at')
                    ->update(['synthesized_at' => $now]);
            }
        }

        $day = Date::parse($dateStr)->startOfDay();
        $windowStart = $day->copy()->setTime(3, 31, 0);
        $windowEnd = $day->copy()->addDay()->setTime(3, 30, 59);

        MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->whereNull('synthesized_at')
            ->whereBetween('occurred_at', [$windowStart, $windowEnd])
            ->update(['synthesized_at' => $now]);
    }

    private function matchesPreviousMachineNotes(Journal $journal, string $dateStr, string $existingPlain, int $currentId): bool
    {
        $prevRecords = JournalDaySynthesis::query()
            ->where('journal_id', $journal->id)
            ->whereDate('synthesis_date', $dateStr)
            ->where('id', '!=', $currentId)
            ->get(['proposed_notes']);

        $normExisting = preg_replace('/\s+/u', ' ', mb_trim($existingPlain)) ?? '';
        foreach ($prevRecords as $prev) {
            $prevPlain = preg_replace('/\s+/u', ' ', mb_trim((string) ($prev->proposed_notes ?? ''))) ?? '';
            if ($prevPlain !== '' && $normExisting === $prevPlain) {
                return true;
            }
        }

        return false;
    }

    /**
     * Preserve objective smartphone telemetry (sleep wake/bedtime, weather, steps/activity, people/tags)
     * whenever an internal LLM omits those modules.
     *
     * @param  array<string, mixed>  $llmProposal
     * @param  array<string, mixed>  $crossSource
     * @return array<string, mixed>
     */
    private function mergeObjectiveTelemetry(array $llmProposal, array $crossSource): array
    {
        $llmMods = is_array($llmProposal['modules'] ?? null) ? $llmProposal['modules'] : [];
        $csMods = is_array($crossSource['modules'] ?? null) ? $crossSource['modules'] : [];

        foreach (['day_type', 'sleep', 'weather', 'physical_activity', 'travel', 'shopping', 'hygiene', 'primary_obligation'] as $key) {
            if (!isset($llmMods[$key]) && isset($csMods[$key])) {
                $llmMods[$key] = $csMods[$key];
            }
        }

        $llmPt = is_array($llmMods['people_tags'] ?? null) ? $llmMods['people_tags'] : [];
        $csPt = is_array($csMods['people_tags'] ?? null) ? $csMods['people_tags'] : [];
        if ($csPt !== []) {
            $mergedPeople = array_values(array_unique(array_merge(
                is_array($llmPt['people'] ?? null) ? $llmPt['people'] : [],
                is_array($csPt['people'] ?? null) ? $csPt['people'] : [],
            )));
            $mergedTags = array_values(array_unique(array_merge(
                is_array($llmPt['tags'] ?? null) ? $llmPt['tags'] : [],
                is_array($csPt['tags'] ?? null) ? $csPt['tags'] : [],
            )));
            $pt = [];
            if ($mergedPeople !== []) {
                $pt['people'] = array_slice($mergedPeople, 0, 20);
            }
            if ($mergedTags !== []) {
                $pt['tags'] = array_slice($mergedTags, 0, 15);
            }
            if ($pt !== []) {
                $llmMods['people_tags'] = $pt;
            }
        }

        $llmProposal['modules'] = $llmMods;

        if ((!is_array($llmProposal['events'] ?? null) || $llmProposal['events'] === []) && is_array($crossSource['events'] ?? null)) {
            $llmProposal['events'] = $crossSource['events'];
        }
        if ((!is_array($llmProposal['assertions'] ?? null) || $llmProposal['assertions'] === []) && is_array($crossSource['assertions'] ?? null)) {
            $llmProposal['assertions'] = $crossSource['assertions'];
        }

        return $llmProposal;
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
            if ($modKey === 'sleep' && ($entry->moduleSleep?->bedtime !== null && $entry->moduleSleep->wake_up_time !== null)) {
                continue;
            }
            if ($modKey === 'sleep' && $entry->moduleSleep !== null) {
                $sleepPatch = [];
                if ($entry->moduleSleep->bedtime === null && isset($modVal['bedtime'])) {
                    $sleepPatch['bedtime'] = $modVal['bedtime'];
                }
                if ($entry->moduleSleep->wake_up_time === null && isset($modVal['wake_up_time'])) {
                    $sleepPatch['wake_up_time'] = $modVal['wake_up_time'];
                }
                if ($sleepPatch !== []) {
                    $safe['sleep'] = $sleepPatch;
                }

                continue;
            }
            if ($modKey === 'hobbies' && $entry->moduleHobbies?->did_hobbies !== null) {
                continue;
            }
            if ($modKey === 'travel' && $entry->moduleTravel?->has_traveled_today !== null) {
                continue;
            }
            if ($modKey === 'day_type' && $entry->moduleDayType?->day_type !== null) {
                continue;
            }
            if ($modKey === 'weather' && $entry->moduleWeather?->condition !== null) {
                continue;
            }
            if ($modKey === 'primary_obligation' && $entry->modulePrimaryObligation?->primary_obligation !== null) {
                continue;
            }
            if ($modKey === 'hygiene' && $entry->moduleHygiene?->showered !== null) {
                continue;
            }
            if ($modKey === 'shopping' && $entry->moduleShopping?->has_shopped_today !== null) {
                continue;
            }
            if ($modKey === 'meals' && $entry->moduleMeals?->meal_type !== null) {
                continue;
            }
            if ($modKey === 'social_density' && $entry->moduleSocialDensity?->social_density !== null) {
                continue;
            }
            if ($modKey === 'social_events' && $entry->moduleSocialEvents?->event_type !== null) {
                continue;
            }
            if ($modKey === 'cognitive_load' && $entry->moduleCognitiveLoad?->cognitive_load !== null) {
                continue;
            }
            if ($modKey === 'reading' && $entry->moduleReading?->did_read_today !== null) {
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
