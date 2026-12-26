<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

use App\Models\Journal;
use App\Models\OwnerIntelligenceItem;
use App\Models\OwnerIntelligencePattern;
use App\Models\OwnerIntelligenceReport;
use App\Models\OwnerIntelligenceSnapshot;
use App\Models\User;
use App\Services\Intelligence\AiProviderManager;

/**
 * Generates immutable "The Mirror — The Unfiltered Self" reports answering all 10 mandatory
 * reflective questions, strictly distinguishing Observations, Interpretations, Hypotheses,
 * and Recommendations without fabrication or artificial encouragement.
 */
final readonly class TheMirrorService
{
    public function __construct(
        private AiProviderManager $ai = new AiProviderManager(),
    ) {}

    public function generate(
        Journal $journal,
        User $owner,
        bool $useAi = false,
    ): OwnerIntelligenceReport {
        $prevLocale = app()->getLocale();
        $ownerLocale = is_string($owner->locale) && $owner->locale !== '' ? $owner->locale : null;
        if ($ownerLocale !== null && in_array($ownerLocale, (array) config('app.supported_locales', ['en', 'it', 'fr']), true)) {
            app()->setLocale($ownerLocale);
        }

        try {
            $dna = OwnerIntelligenceSnapshot::query()
                ->where('journal_id', $journal->id)
                ->where('snapshot_type', 'personal_dna')
                ->latest('version')
                ->first();

            $items = OwnerIntelligenceItem::query()
                ->where('journal_id', $journal->id)
                ->where('is_current', true)
                ->where('is_hidden', false)
                ->get()
                ->keyBy('attribute_key');

            $patterns = OwnerIntelligencePattern::query()
                ->where('journal_id', $journal->id)
                ->get();

            /** @var array<int, string> $strengths */
            $strengths = array_values((array) ($items->get('observed_strengths')?->structured_value['strengths'] ?? []));
            /** @var array<int, string> $vulnerabilities */
            $vulnerabilities = array_values((array) ($items->get('observed_vulnerabilities')?->structured_value['vulnerabilities'] ?? []));
            $contradictions = $patterns->where('pattern_type', 'self_contradiction')->values();
            $blindSpots = $patterns->where('pattern_type', 'blind_spot')->values();
            $chains = $patterns->whereIn('pattern_type', ['behavioral_chain', 'emotional_sequence'])->values();
            $evolution = $items->get('latest_year_shift');
            $goals = $items->get('goals_portfolio_summary');
            $posHabits = $items->filter(static fn(OwnerIntelligenceItem $i): bool => $i->category === 'positive_habit' && $i->missing_state === 'true')->values();
            $negHabits = $items->filter(static fn(OwnerIntelligenceItem $i): bool => $i->category === 'negative_habit_watch' && $i->missing_state === 'true')->values();

            $sections = [
                [
                    'number' => 1,
                    'question' => (string) __("What are the owner's most evident strengths?"),
                    'observations' => $strengths !== [] ? $strengths : [(string) __('Insufficient longitudinal evidence to identify clear strengths yet.')],
                    'interpretations' => $strengths !== [] ? [(string) __('Repeated consistency across tracked periods suggests durable baseline habits.')] : [],
                    'hypotheses' => [],
                    'recommendations' => [(string) __('Protect the routines underpinning these observed strengths during high-stress weeks.')],
                ],
                [
                    'number' => 2,
                    'question' => (string) __('What are the most evident vulnerabilities?'),
                    'observations' => $vulnerabilities !== [] ? $vulnerabilities : [(string) __('No persistent vulnerability surpassed evidentiary thresholds in the current window.')],
                    'interpretations' => [],
                    'hypotheses' => $vulnerabilities !== [] ? [(string) __('Observed vulnerabilities may compound when sleep debt and high workload coincide.')] : [],
                    'recommendations' => $vulnerabilities !== [] ? [(string) __('Address the highest-frequency bottleneck with one small, measurable adjustment before adding new goals.')] : [],
                ],
                [
                    'number' => 3,
                    'question' => (string) __('Which behaviors contribute positively?'),
                    'observations' => $posHabits->map(static fn(OwnerIntelligenceItem $i): string => "{$i->title}: {$i->summary}")->all(),
                    'interpretations' => [],
                    'hypotheses' => [(string) __('Maintaining high-adherence positive habits tends to stabilize energy and mood baselines (observational).')],
                    'recommendations' => [(string) __('Review corresponding trend charts in Analytics to identify drop-off days.')],
                ],
                [
                    'number' => 4,
                    'question' => (string) __('Which behaviors might be harmful?'),
                    'observations' => $negHabits->map(static fn(OwnerIntelligenceItem $i): string => "{$i->title}: {$i->summary}")->all(),
                    'interpretations' => [],
                    'hypotheses' => [(string) __('Higher frequency on negative watch-list behaviors does not prove harm alone, but warrants tracking against next-day mood/energy.')],
                    'recommendations' => [(string) __('Use lagged correlations in Analytics to verify next-day impacts objectively.')],
                ],
                [
                    'number' => 5,
                    'question' => (string) __('What contradictions exist between intentions and actions?'),
                    'observations' => $contradictions->map(static fn(OwnerIntelligencePattern $p): string => "{$p->title} — {$p->description}")->all()
                        ?: ($goals !== null ? [$goals->summary ?? (string) __('No major goal contradiction detected yet.')] : [(string) __('No intent-vs-action contradictions detected with current evidence.')]),
                    'interpretations' => [],
                    'hypotheses' => [(string) __('Divergences between declared ratings and written language often reflect politeness bias, fatigue, or shifting priorities.')],
                    'recommendations' => [(string) __('Re-read the dated entries referenced in Self-Contradiction patterns before resetting goals.')],
                ],
                [
                    'number' => 6,
                    'question' => (string) __('In which areas has the owner improved?'),
                    'observations' => $evolution !== null && (($evolution->structured_value['mood_delta'] ?? 0) > 0)
                        ? [(string) $evolution->summary]
                        : [(string) __('Insufficient comparative multi-year data showing statistically positive improvement.')],
                    'interpretations' => [],
                    'hypotheses' => [],
                    'recommendations' => [(string) __('Use Then vs. Now to inspect two arbitrary historical windows side by side.')],
                ],
                [
                    'number' => 7,
                    'question' => (string) __('In which areas has the owner regressed?'),
                    'observations' => $evolution !== null && (($evolution->structured_value['mood_delta'] ?? 0) < 0)
                        ? [(string) $evolution->summary]
                        : [(string) __('No clear year-over-year regression flagged on headline wellbeing metrics.')],
                    'interpretations' => [],
                    'hypotheses' => [],
                    'recommendations' => [(string) __('Check Personal Anomalies to isolate when any downward shift began.')],
                ],
                [
                    'number' => 8,
                    'question' => (string) __('Which recurring patterns deserve attention?'),
                    'observations' => $chains->map(static fn(OwnerIntelligencePattern $p): string => "{$p->title}: {$p->description}")->all(),
                    'interpretations' => [],
                    'hypotheses' => [(string) __('Interrupting the earliest trigger step (e.g., overload without exercise) is typically easier than correcting the downstream mood dip.')],
                    'recommendations' => [],
                ],
                [
                    'number' => 9,
                    'question' => (string) __("Which aspects of the owner's behavior might be underestimated?"),
                    'observations' => $blindSpots->map(static fn(OwnerIntelligencePattern $p): string => "{$p->title}: {$p->description}")->all(),
                    'interpretations' => [],
                    'hypotheses' => [(string) __('Repeatedly draining contexts can normalize over time and become invisible without objective baseline comparisons.')],
                    'recommendations' => [],
                ],
                [
                    'number' => 10,
                    'question' => (string) __('What is the most relevant area for improvement right now?'),
                    'observations' => $vulnerabilities !== [] ? [$vulnerabilities[0]] : [(string) __('Focus on increasing domain tracking coverage so higher-confidence assessments become possible.')],
                    'interpretations' => [],
                    'hypotheses' => [],
                    'recommendations' => [(string) __('Pick a single concrete experiment for the next 14 days and re-run The Mirror afterwards to compare.')],
                ],
            ];

            $generationMode = 'deterministic';
            $modelIdentifier = OwnerIntelligenceEngine::MODEL_IDENTIFIER;
            $narrativeSummary = (string) __('Generated deterministically from verified journal analytics, patterns, and versioned Owner Intelligence items. Every claim separates direct observations from hypotheses.');

            if ($useAi && $journal->local_llm_enabled) {
                $aiLang = app()->getLocale() === 'it' ? ' ALWAYS write in Italian.' : '';
                $sys = 'You are The Mirror, an honest, direct, non-judgmental, evidence-grounded personal intelligence analyst. Never invent data or numbers. Never give clinical diagnoses.' . $aiLang;
                $prompt = "Write a concise, unfiltered executive reflection (max 250 words) strictly based on these precomputed sections:\n" . json_encode($sections, JSON_UNESCAPED_UNICODE);
                $aiRes = $this->ai->generate($journal, $sys, $prompt, 'report_generation', false, $owner->id);
                if ($aiRes['ok'] && $aiRes['text'] !== null && mb_trim($aiRes['text']) !== '') {
                    $narrativeSummary = mb_trim($aiRes['text']);
                    $generationMode = 'hybrid_ai';
                    $modelIdentifier = $aiRes['provider'] . ':' . $aiRes['model'];
                }
            }

            $prev = OwnerIntelligenceReport::query()
                ->where('journal_id', $journal->id)
                ->where('report_type', 'the_mirror')
                ->latest('version')
                ->first();

            return OwnerIntelligenceReport::query()->create([
                'journal_id' => $journal->id,
                'user_id' => $owner->id,
                'model_run_id' => $dna?->model_run_id,
                'report_type' => 'the_mirror',
                'title' => (string) __('The Mirror — Unfiltered Self Report v:version', ['version' => $prev !== null ? ($prev->version + 1) : 1]),
                'period_from' => $dna?->period_from,
                'period_to' => $dna?->period_to,
                'version' => $prev !== null ? ($prev->version + 1) : 1,
                'generation_mode' => $generationMode,
                'model_identifier' => $modelIdentifier,
                'sections' => $sections,
                'evidence_references' => $patterns->pluck('evidence_dates')->flatten()->filter()->unique()->values()->take(30)->all(),
                'narrative_summary' => $narrativeSummary,
                'metadata' => ['overall_coverage_pct' => $dna !== null ? $dna->overall_coverage_pct : 0.0],
                'generated_at' => now(),
            ]);
        } finally {
            app()->setLocale($prevLocale);
        }
    }
}
