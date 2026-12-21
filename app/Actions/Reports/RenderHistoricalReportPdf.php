<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Models\HistoricalReport;
use App\Services\Pdf\NativePdfDocument;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Renders a deterministic Historical Life Report dataset into an archival A4 PDF 1.4 document.
 *
 * Includes:
 * - Cover page with report metadata & SHA-256 dataset snapshot hash
 * - Auto-numbered Table of Contents
 * - Executive Summary (validated claims + deterministic key totals)
 * - ALL 13 mandatory sections (explicitly disclosing empty sections)
 * - Native vector charts (monthly entries & monthly mood trend)
 * - Contextual & Photographic Appendix image embedding (JPEG/PNG via private disk)
 * - Data Completeness Appendix (missing months & day coverage)
 * - Methodology & Epistemic Integrity Appendix
 */
final readonly class RenderHistoricalReportPdf
{
    /**
     * @param  array<string, mixed>  $dataset
     */
    public function __construct(
        private HistoricalReport $report,
        private array $dataset,
        private int $versionNumber,
    ) {}

    public function execute(): string
    {
        $meta = $this->dataset['metadata'];
        $pdf = new NativePdfDocument();
        $pdf->setRunningHeader(sprintf(
            '%s (%s to %s) — v%d',
            $meta['title'],
            $meta['start_date'],
            $meta['end_date'],
            $this->versionNumber,
        ));

        // 1. Cover Page
        $pdf->addCoverPage(
            title: (string) $meta['title'],
            subtitle: sprintf(
                'Journal: %s | Period: %s to %s (%s) | Detail: %s',
                $meta['journal_name'],
                $meta['start_date'],
                $meta['end_date'],
                $meta['timezone'],
                ucfirst((string) $meta['detail_level']),
            ),
            metadataRows: [
                'Report ID / Version' => sprintf('#%d — Version %d (Immutable)', $meta['report_id'], $this->versionNumber),
                'Report Type' => ucwords(str_replace('_', ' ', (string) ($meta['report_type'] ?? 'historical'))),
                'Reporting Interval' => sprintf('%s to %s (%s)', $meta['start_date'], $meta['end_date'], $meta['period_type']),
                'Generated At' => (string) $meta['generated_at'],
                'Dataset Snapshot SHA-256' => mb_substr((string) ($meta['dataset_snapshot_hash'] ?? ''), 0, 32) . '...',
                'Template / Methodology' => sprintf('Template v%s | Stats v%s', $meta['template_version'], $meta['methodology_version']),
                'Data Coverage' => sprintf(
                    '%d / %d days (%.1f%%) | %d missing month(s)',
                    $this->dataset['data_completeness']['observed_days'],
                    $this->dataset['data_completeness']['total_calendar_days'],
                    $this->dataset['data_completeness']['day_coverage_pct'],
                    count($this->dataset['data_completeness']['missing_months']),
                ),
            ],
        );

        // 2. Table of Contents placeholder (auto-filled with exact page numbers!)
        $pdf->reserveTableOfContentsPage();

        // 3. Executive Summary
        $pdf->startNewSectionPage('Executive Summary', 'Deterministic overview grounded exclusively in recorded observations and verified analytics.');
        foreach ($this->dataset['executive_summary']['claims'] as $claim) {
            $pdf->addParagraph(sprintf('[%s] %s', mb_strtoupper((string) $claim['classification']), $claim['text']));
        }
        $totals = $this->dataset['executive_summary']['key_totals'];
        $pdf->addTable(
            ['Metric', 'Deterministic Value', 'Classification'],
            [
                ['Journal Entries Logged', (string) $totals['entries_count'], 'Observed / Calculated'],
                ['Deduplicated Life Events', (string) $totals['structured_events_count'], 'Observed / Extracted'],
                ['Average Mood (1-5)', $totals['avg_mood'] !== null ? number_format((float) $totals['avg_mood'], 2) : 'Unavailable', 'Calculated'],
                ['Average Energy (1-5)', $totals['avg_energy'] !== null ? number_format((float) $totals['avg_energy'], 2) : 'Unavailable', 'Calculated'],
                ['Average Sleep (hours)', $totals['avg_sleep_hours'] !== null ? number_format((float) $totals['avg_sleep_hours'], 2) . ' h' : 'Unavailable', 'Calculated'],
                ['Workout Days / Total Min', sprintf('%d days (%d min)', $totals['workout_days'], $totals['total_workout_minutes']), 'Observed / Calculated'],
                ['Hobbies Days', (string) $totals['hobbies_days'], 'Observed'],
                ['Tracked Goals', (string) $totals['goals_count'], 'Observed'],
                ['Decisions Recorded', (string) ($totals['decisions_count'] ?? 0), 'Observed'],
                ['Cultural / Media Items', (string) ($totals['media_items_count'] ?? 0), 'Observed'],
                ['Original Source Records', (string) $totals['sources_count'], 'Extracted'],
                ['Photos & Attachments', (string) $totals['attachments_count'], 'Observed'],
            ],
            [210.0, 155.0, 134.28],
        );

        // 4. All 13 Mandatory Sections
        foreach (HistoricalReport::ALL_SECTIONS as $sectionKey) {
            $sec = $this->dataset['sections'][$sectionKey];
            $pdf->startNewSectionPage((string) $sec['title']);

            if (!$sec['has_data']) {
                $pdf->addCalloutBox(
                    'Unavailable / Not Collected',
                    (string) $sec['empty_notice'],
                    bgRgb: [0.99, 0.97, 0.93],
                    borderRgb: [0.88, 0.76, 0.54],
                );
                continue;
            }

            foreach ($sec['narratives'] as $nar) {
                $refs = implode(', ', array_slice($nar['supporting_refs'], 0, 4));
                $pdf->addParagraph(sprintf('[%s] %s (refs: %s)', mb_strtoupper((string) $nar['classification']), $nar['text'], $refs));
            }

            $this->renderSectionBody($pdf, $sectionKey, $sec);
        }

        // 5. Data Completeness Appendix
        $pdf->startNewSectionPage('Appendix A — Data Completeness & Source Coverage', 'Full disclosure of observed days, missing days, missing months, and source distribution.');
        $comp = $this->dataset['data_completeness'];
        $pdf->addParagraph(sprintf(
            'Calendar span: %d days | Observed: %d days (%.1f%%) | Missing: %d days. Missing information is never treated as zero or negative.',
            $comp['total_calendar_days'],
            $comp['observed_days'],
            $comp['day_coverage_pct'],
            $comp['missing_days'],
        ));
        if ($comp['missing_months'] !== []) {
            $pdf->addCalloutBox('Missing Months Disclosed', 'Months with zero logged entries: ' . implode(', ', $comp['missing_months']), [0.99, 0.96, 0.94], [0.86, 0.65, 0.60]);
        }
        if ($comp['months_breakdown'] !== []) {
            $rows = [];
            foreach ($comp['months_breakdown'] as $mb) {
                $rows[] = [
                    (string) $mb['month'],
                    (string) $mb['expected_days'],
                    (string) $mb['observed_days'],
                    (string) $mb['missing_days'],
                    $mb['coverage_pct'] . '%',
                ];
            }
            $pdf->addTable(['Month', 'Expected Days', 'Observed', 'Missing', 'Coverage'], $rows, [110.0, 100.0, 95.0, 95.0, 99.28]);
        }

        // 6. Methodology Appendix
        $pdf->startNewSectionPage('Appendix B — Methodology & Archival Integrity', 'Reproducibility parameters and epistemic rules governing this historical archive.');
        $meth = $this->dataset['methodology'];
        $bullets = [
            'Template Version: ' . $meth['template_version'] . ' | Statistical Methodology Version: ' . $meth['statistical_methodology_version'],
            'Snapshot SHA-256: ' . ($meta['dataset_snapshot_hash'] ?? 'n/a'),
            'Causation Disclaimer: ' . $meth['causation_disclaimer'],
            'Deduplication Policy: ' . $meth['deduplication_policy'],
            'Temporal Integrity: ' . $meth['temporal_integrity_policy'],
        ];
        foreach ($meth['epistemic_taxonomy'] as $k => $desc) {
            $bullets[] = mb_strtoupper($k) . ': ' . $desc;
        }
        $pdf->addBulletList($bullets);

        $binary = $pdf->output();

        // Step 10: Validate generated PDF artifact
        if (!str_starts_with($binary, '%PDF-1.4') || !str_contains($binary, '%%EOF') || $pdf->pageCount() < 15) {
            throw new RuntimeException('Generated PDF failed structural archival validation.');
        }

        return $binary;
    }

    /**
     * @param  array<string, mixed>  $sec
     */
    private function renderSectionBody(NativePdfDocument $pdf, string $key, array $sec): void
    {
        if ($key === 'historical_events') {
            $rows = [];
            foreach (array_slice($sec['records'], 0, 80) as $ev) {
                $dateDisplay = (string) ($ev['event_date'] ?? 'unknown');
                if ($ev['date_uncertainty'] !== null) {
                    $dateDisplay .= ' (~' . $ev['date_uncertainty'] . ')';
                }
                $rows[] = [
                    $dateDisplay,
                    (string) $ev['event_type'],
                    (string) $ev['name'],
                    (string) $ev['classification'],
                    (string) count($ev['sources']) . ' src',
                ];
            }
            if ($rows !== []) {
                $pdf->addTable(['Event Date', 'Type', 'Event Name', 'Class', 'Sources'], $rows, [95.0, 65.0, 215.0, 68.0, 56.28]);
            }

            $retro = $this->dataset['chronology']['retrospective_records_outside_period'] ?? [];
            if ($retro !== []) {
                $pdf->addSubheading('Records Logged During Period About Events Outside Interval');
                $pdf->addBulletList(array_map(
                    static fn(array $r): string => sprintf('%s — actual event date: %s (recorded: %s)', $r['name'], $r['event_date'] ?? 'unknown', mb_substr((string) $r['recorded_at'], 0, 10)),
                    array_slice($retro, 0, 15),
                ));
            }

            return;
        }

        if ($key === 'people_relationships') {
            $top = $sec['summary']['top_people'] ?? [];
            if ($top !== []) {
                $rows = array_map(static fn(array $p): array => [(string) $p['name'], (string) $p['count']], array_slice($top, 0, 25));
                $pdf->addTable(['Person', 'Logged Days'], $rows, [320.0, 179.28]);
            }
            if ($sec['records'] !== []) {
                $pdf->addSubheading('Structured Social Interactions');
                $rows = array_map(static fn(array $si): array => [
                    mb_substr((string) ($si['interacted_at'] ?? ''), 0, 10),
                    (string) $si['person'],
                    (string) $si['channel'],
                    $si['is_in_person'] ? 'In-person' : 'Digital',
                    (string) $si['interaction_type'],
                ], array_slice($sec['records'], 0, 40));
                $pdf->addTable(['Date', 'Person', 'Channel', 'Mode', 'Type'], $rows, [80.0, 130.0, 90.0, 80.0, 119.28]);
            }

            return;
        }

        if ($key === 'work_productivity') {
            $rows = array_map(static fn(array $w): array => [
                (string) $w['date'],
                (string) ($w['work_mode'] ?? '-'),
                (string) ($w['work_load'] ?? '-'),
                $w['focus_minutes'] !== null ? $w['focus_minutes'] . 'm' : '-',
                $w['tasks_completed'] !== null ? (string) $w['tasks_completed'] : '-',
                (string) ($w['project_progress'] ?? ''),
            ], array_slice($sec['records'], 0, 45));
            if ($rows !== []) {
                $pdf->addTable(['Date', 'Mode', 'Load', 'Focus', 'Tasks', 'Progress'], $rows, [72.0, 62.0, 58.0, 54.0, 48.0, 205.28]);
            }

            return;
        }

        if ($key === 'health_fitness') {
            $metrics = $sec['records']['metrics'] ?? [];
            if ($metrics !== []) {
                $pdf->addSubheading('Quantitative Biometric & Health Measurements');
                $rows = array_map(static fn(array $m): array => [
                    mb_substr((string) ($m['measured_at'] ?? ''), 0, 10),
                    (string) $m['metric_type'],
                    $m['value'] . ' ' . $m['unit'],
                    (string) $m['measurement_kind'],
                    (string) ($m['device'] ?? '-'),
                ], array_slice($metrics, 0, 45));
                $pdf->addTable(['Date', 'Metric', 'Value', 'Kind', 'Device'], $rows, [78.0, 125.0, 95.0, 75.0, 126.28]);
            }

            return;
        }

        if ($key === 'sleep_nutrition') {
            $items = $sec['records']['nutrition_items'] ?? [];
            if ($items !== []) {
                $pdf->addSubheading('Nutrition Log (Measured vs Estimated Explicitly Labeled)');
                $rows = array_map(static fn(array $n): array => [
                    mb_substr((string) ($n['eaten_at'] ?? ''), 0, 10),
                    (string) $n['food_name'],
                    $n['calories'] !== null ? round((float) $n['calories']) . ' kcal' : '-',
                    (string) $n['measurement_kind'],
                    (string) ($n['estimation_source'] ?? '-'),
                ], array_slice($items, 0, 40));
                $pdf->addTable(['Date', 'Food Item', 'Calories', 'Kind', 'Source'], $rows, [75.0, 190.0, 75.0, 75.0, 84.28]);
            }

            return;
        }

        if ($key === 'hobbies_activities') {
            $rows = array_map(static fn(array $h): array => [
                (string) $h['date'],
                implode(', ', $h['hobby_types']),
                $h['duration_minutes'] !== null ? $h['duration_minutes'] . 'm' : '-',
                (string) ($h['enjoyment'] ?? '-'),
            ], array_slice($sec['records'], 0, 40));
            if ($rows !== []) {
                $pdf->addTable(['Date', 'Hobbies', 'Duration', 'Enjoyment'], $rows, [85.0, 240.0, 80.0, 94.28]);
            }

            return;
        }

        if ($key === 'travel_locations') {
            $locs = $sec['summary']['locations'] ?? [];
            if ($locs !== []) {
                $rows = [];
                foreach (array_slice($locs, 0, 25, true) as $name => $cnt) {
                    $rows[] = [(string) $name, (string) $cnt];
                }
                $pdf->addTable(['Canonical Location', 'Event Mentions'], $rows, [350.0, 149.28]);
            }

            return;
        }

        if ($key === 'goals_milestones') {
            $rows = array_map(static fn(array $g): array => [
                (string) $g['title'],
                (string) $g['category'],
                (string) $g['status'],
                $g['progress_percent'] !== null ? $g['progress_percent'] . '%' : '-',
                sprintf('%d/%d', $g['milestones_completed'], $g['milestones_total']),
            ], $sec['records']);
            if ($rows !== []) {
                $pdf->addTable(['Goal', 'Category', 'Status', 'Progress', 'Milestones'], $rows, [200.0, 90.0, 70.0, 65.0, 74.28]);
            }

            return;
        }

        if ($key === 'achievements_difficulties') {
            $bullets = [];
            foreach ($sec['records']['events'] ?? [] as $ev) {
                $bullets[] = sprintf('[%s | %s] %s', $ev['event_date'] ?? 'n/a', mb_strtoupper((string) $ev['event_type']), $ev['name']);
            }
            foreach (array_slice($sec['records']['notes'] ?? [], 0, 15) as $n) {
                $bullets[] = sprintf('[%s | mood=%s] %s', $n['date'], $n['mood'], $n['excerpt']);
            }
            $pdf->addBulletList($bullets);

            return;
        }

        if ($key === 'statistics_analytics') {
            $monthly = $sec['summary']['monthly'] ?? [];
            if ($this->report->include_charts && $monthly !== []) {
                $barData = array_map(static fn(array $m): array => [
                    'label' => mb_substr((string) $m['month'], 5),
                    'value' => (float) $m['entries'],
                ], array_slice($monthly, 0, 12));
                $pdf->addVectorBarChart('Monthly Logged Entries (Vector Chart)', $barData);

                $moodPts = [];
                foreach (array_slice($monthly, 0, 12) as $m) {
                    if ($m['avg_mood'] !== null) {
                        $moodPts[] = ['label' => (string) $m['month'], 'value' => (float) $m['avg_mood']];
                    }
                }
                if (count($moodPts) >= 2) {
                    $pdf->addVectorLineChart('Monthly Average Mood Trend (1-5 Scale)', $moodPts, 1.0, 5.0);
                }
            }

            $quarterly = $sec['summary']['quarterly'] ?? [];
            if ($quarterly !== []) {
                $rows = array_map(static fn(array $q): array => [
                    (string) $q['quarter'],
                    (string) $q['days_logged'],
                    $q['avg_mood'] !== null ? number_format((float) $q['avg_mood'], 2) : '-',
                    $q['avg_energy'] !== null ? number_format((float) $q['avg_energy'], 2) : '-',
                    $q['avg_sleep_hours'] !== null ? number_format((float) $q['avg_sleep_hours'], 2) . 'h' : '-',
                    (string) $q['workout_days'],
                ], $quarterly);
                $pdf->addTable(['Quarter', 'Days', 'Avg Mood', 'Avg Energy', 'Avg Sleep', 'Workouts'], $rows, [90.0, 65.0, 85.0, 85.0, 90.0, 84.28]);
            }

            return;
        }

        if ($key === 'correlations_trends') {
            $matrix = array_values(array_filter(
                $sec['summary']['correlation_matrix'] ?? [],
                static fn(array $r): bool => ($r['sufficient_sample'] ?? false) === true && $r['pearson_r'] !== null,
            ));
            if ($matrix !== []) {
                $rows = array_map(static fn(array $r): array => [
                    str_replace('_', ' ', (string) $r['metric_x']) . ' <-> ' . str_replace('_', ' ', (string) $r['metric_y']),
                    (string) $r['n'],
                    number_format((float) $r['pearson_r'], 2),
                    $r['spearman_rho'] !== null ? number_format((float) $r['spearman_rho'], 2) : '-',
                ], $matrix);
                $pdf->addTable(['Cross-Module Pair', 'n', 'Pearson r', 'Spearman rho'], $rows, [260.0, 60.0, 90.0, 89.28]);
            }

            return;
        }

        if ($key === 'original_source_references') {
            $rows = array_map(static fn(array $s): array => [
                '#' . $s['source_id'],
                (string) $s['source_type'],
                (string) $s['source_identifier'],
                mb_substr((string) ($s['source_timestamp'] ?? 'unknown'), 0, 10),
                mb_substr((string) ($s['recorded_at'] ?? ''), 0, 10),
            ], array_slice($sec['records'], 0, 60));
            if ($rows !== []) {
                $pdf->addTable(['ID', 'Source Type', 'Identifier', 'Source Date', 'Recorded'], $rows, [48.0, 85.0, 190.0, 88.0, 88.28]);
            }

            return;
        }

        if ($key === 'photos_attachments' && $this->report->include_photos) {
            // Process images incrementally from private storage (memory-safe!)
            foreach (array_slice($sec['records'], 0, 30) as $att) {
                $captionParts = array_filter([
                    $att['caption'] ?? $att['filename'],
                    $att['taken_at'] !== null ? 'Taken: ' . mb_substr((string) $att['taken_at'], 0, 10) : null,
                    $att['life_event_name'] !== null ? 'Event: ' . $att['life_event_name'] : null,
                    $att['source_reference'] !== null ? 'Ref: ' . $att['source_reference'] : null,
                ]);
                $caption = implode(' | ', $captionParts);

                $disk = (string) ($att['disk'] ?? 'local');
                $path = (string) ($att['storage_path'] ?? '');
                if ($path !== '' && Storage::disk($disk)->exists($path)) {
                    $binary = Storage::disk($disk)->get($path);
                    if (is_string($binary)) {
                        $pdf->addImage($binary, (string) $att['mime_type'], $caption);
                        unset($binary);
                        continue;
                    }
                }
                $pdf->addParagraph($caption . ' [file reference preserved]', italic: true, fontSize: 8.5);
            }
        }
    }
}
