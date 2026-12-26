<?php

declare(strict_types=1);

namespace App\Services\OwnerIntelligence;

/**
 * Extensible registry of the 12 Owner Intelligence functional domains.
 * New domains can be registered here without rewriting the core engine or UI.
 */
final class OwnerDomainRegistry
{
    /**
     * @return array<string, array{
     *   order: int,
     *   label: string,
     *   short_description: string,
     *   analytics_anchor: string,
     *   expected_attributes: int,
     *   color: string,
     *   disclaimer: string|null
     * }>
     */
    public static function all(): array
    {
        return [
            'identity' => [
                'order' => 1,
                'label' => 'Identity & Self Profile',
                'short_description' => 'Self-declared vs observed identity, profession, values, principles, interests, and aspirations.',
                'analytics_anchor' => 'distributions',
                'expected_attributes' => 8,
                'color' => 'indigo',
                'disclaimer' => null,
            ],
            'psychological' => [
                'order' => 2,
                'label' => 'Psychological Intelligence',
                'short_description' => 'Optional Big Five / OCEAN behavioral hypotheses, motivations, avoidance, and decision tendencies.',
                'analytics_anchor' => 'correlations',
                'expected_attributes' => 8,
                'color' => 'violet',
                'disclaimer' => 'Analytical behavioral hypotheses only — never clinical or psychiatric diagnoses.',
            ],
            'behavioral' => [
                'order' => 3,
                'label' => 'Behavioral Intelligence',
                'short_description' => 'Positive routines, negative habits/vices, frequency, intensity, triggers, and behavioral chains.',
                'analytics_anchor' => 'trends',
                'expected_attributes' => 9,
                'color' => 'sky',
                'disclaimer' => 'Identified links are observational hypotheses unless causal evidence exists.',
            ],
            'emotional' => [
                'order' => 4,
                'label' => 'Emotional Intelligence',
                'short_description' => 'Emotional stability, variability, recovery speed, triggers, and EVENT → EMOTION → BEHAVIOR sequences.',
                'analytics_anchor' => 'trends',
                'expected_attributes' => 6,
                'color' => 'rose',
                'disclaimer' => 'Explicitly reported moods are distinguished from text-inferred emotional signals.',
            ],
            'social' => [
                'order' => 5,
                'label' => 'Social Intelligence',
                'short_description' => 'Social Energy, interaction reciprocity, positive/draining ties (reusing People Intelligence).',
                'analytics_anchor' => 'correlations',
                'expected_attributes' => 5,
                'color' => 'cyan',
                'disclaimer' => 'Reuses existing People Intelligence records; respects third-party privacy.',
            ],
            'cognitive' => [
                'order' => 6,
                'label' => 'Cognitive Intelligence',
                'short_description' => 'Observable focus, learning, reading, context switching, planning, and cognitive workload.',
                'analytics_anchor' => 'trends',
                'expected_attributes' => 5,
                'color' => 'blue',
                'disclaimer' => 'Observable work/learning behaviors only — does not claim to measure IQ or innate ability.',
            ],
            'physical_health' => [
                'order' => 7,
                'label' => 'Physical & Health Intelligence',
                'short_description' => 'Sleep, exercise, nutrition, hydration, energy, recovery, and body metrics linked to wellbeing.',
                'analytics_anchor' => 'trends',
                'expected_attributes' => 7,
                'color' => 'emerald',
                'disclaimer' => 'Does not generate medical diagnoses.',
            ],
            'productivity' => [
                'order' => 8,
                'label' => 'Productivity & Performance',
                'short_description' => 'Peak Performance Profile, workload, procrastination, focus minutes, and consistency.',
                'analytics_anchor' => 'correlations',
                'expected_attributes' => 6,
                'color' => 'amber',
                'disclaimer' => 'Distinguishes measured metrics from subjective assessments.',
            ],
            'goals_aspirations' => [
                'order' => 9,
                'label' => 'Goals & Aspirations',
                'short_description' => 'Active, completed, and abandoned goals plus non-judgmental INTENT VS. ACTION GAP analysis.',
                'analytics_anchor' => 'overview',
                'expected_attributes' => 5,
                'color' => 'teal',
                'disclaimer' => null,
            ],
            'personal_evolution' => [
                'order' => 10,
                'label' => 'Personal Evolution',
                'short_description' => 'Longitudinal changes across years and eras, THEN VS. NOW comparisons, and life phases.',
                'analytics_anchor' => 'multi-year',
                'expected_attributes' => 4,
                'color' => 'fuchsia',
                'disclaimer' => 'Missing periods are explicitly flagged and never imputed.',
            ],
            'strengths_vulnerabilities' => [
                'order' => 11,
                'label' => 'Strengths & Vulnerabilities',
                'short_description' => 'Evidence-backed strengths, vulnerabilities, self-contradictions, and blind spots discovery.',
                'analytics_anchor' => 'correlations',
                'expected_attributes' => 6,
                'color' => 'orange',
                'disclaimer' => 'Presented as evidence-backed hypotheses for reflection.',
            ],
            'predictive' => [
                'order' => 12,
                'label' => 'Predictive Personal Intelligence',
                'short_description' => 'Goal abandonment risk, habit sustainability, wellbeing dip risk, and cycle forecasting.',
                'analytics_anchor' => 'advanced',
                'expected_attributes' => 4,
                'color' => 'slate',
                'disclaimer' => 'Probabilities are withheld whenever sample size is insufficient.',
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function isValid(string $domainKey): bool
    {
        return array_key_exists($domainKey, self::all());
    }

    /**
     * @return array{
     *   order: int,
     *   label: string,
     *   short_description: string,
     *   analytics_anchor: string,
     *   expected_attributes: int,
     *   color: string,
     *   disclaimer: string|null
     * }|null
     */
    public static function get(string $domainKey): ?array
    {
        return self::all()[$domainKey] ?? null;
    }
}
