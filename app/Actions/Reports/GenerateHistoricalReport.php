<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Helpers\TextSanitizer;
use App\Jobs\GenerateHistoricalReportJob;
use App\Models\HistoricalReport;
use App\Models\HistoricalReportVersion;
use App\Models\Journal;
use App\Models\User;
use App\Services\Analytics\AdvancedAnalyticsEngine;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Orchestrates creation and immutable versioned generation of Complete Historical Life Reports.
 *
 * Guarantees:
 * - Never hardcodes any year (e.g. 2026) — accepts any arbitrary configurable date range.
 * - Previously generated HistoricalReportVersion rows and artifacts on disk are strictly IMMUTABLE.
 * - Regenerating a report ALWAYS allocates version_number = latest_version + 1 and writes to a new path.
 */
final class GenerateHistoricalReport
{
    /**
     * @param  array<string, mixed>  $config
     */
    public static function createConfiguration(Journal $journal, array $config, ?User $user = null): HistoricalReport
    {
        $periodType = is_string($config['period_type'] ?? null) ? mb_strtolower($config['period_type']) : 'custom';
        if (!in_array($periodType, HistoricalReport::PERIOD_TYPES, true)) {
            throw ValidationException::withMessages(['period_type' => 'Invalid period_type.']);
        }

        $startRaw = $config['start_date'] ?? null;
        $endRaw = $config['end_date'] ?? null;
        if (!is_string($startRaw) || !is_string($endRaw)) {
            throw ValidationException::withMessages(['date_range' => 'start_date and end_date are required.']);
        }

        $start = Date::parse($startRaw)->startOfDay();
        $end = Date::parse($endRaw)->endOfDay();
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['end_date' => 'end_date must be on or after start_date.']);
        }

        $format = is_string($config['output_format'] ?? null) ? mb_strtolower($config['output_format']) : 'both';
        if (!in_array($format, HistoricalReport::OUTPUT_FORMATS, true)) {
            throw ValidationException::withMessages(['output_format' => 'output_format must be pdf, json, or both.']);
        }

        $detail = is_string($config['detail_level'] ?? null) ? mb_strtolower($config['detail_level']) : 'complete';
        if (!in_array($detail, HistoricalReport::DETAIL_LEVELS, true)) {
            throw ValidationException::withMessages(['detail_level' => 'detail_level must be complete or summary.']);
        }

        $tz = is_string($config['timezone'] ?? null) && in_array($config['timezone'], timezone_identifiers_list(), true)
            ? $config['timezone']
            : 'UTC';

        $enabledSections = is_array($config['enabled_sections'] ?? null) && $config['enabled_sections'] !== []
            ? array_values(array_intersect(HistoricalReport::ALL_SECTIONS, array_map(strval(...), $config['enabled_sections'])))
            : HistoricalReport::ALL_SECTIONS;

        if ($enabledSections === []) {
            $enabledSections = HistoricalReport::ALL_SECTIONS;
        }

        $title = is_string($config['title'] ?? null) && mb_trim($config['title']) !== ''
            ? TextSanitizer::plainText($config['title'])
            : sprintf('Historical Life Report (%s to %s)', $start->format('Y-m-d'), $end->format('Y-m-d'));

        $reportType = is_string($config['report_type'] ?? null) ? mb_strtolower($config['report_type']) : 'historical';
        if (!in_array($reportType, HistoricalReport::REPORT_TYPES, true)) {
            $reportType = 'historical';
        }

        return HistoricalReport::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user?->id,
            'title' => mb_substr($title, 0, 255),
            'report_type' => $reportType,
            'period_type' => $periodType,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'timezone' => $tz,
            'output_format' => $format,
            'detail_level' => $detail,
            'include_evidence' => (bool) ($config['include_evidence'] ?? true),
            'include_statistics' => (bool) ($config['include_statistics'] ?? true),
            'include_charts' => (bool) ($config['include_charts'] ?? true),
            'include_photos' => (bool) ($config['include_photos'] ?? true),
            'include_sources' => (bool) ($config['include_sources'] ?? true),
            'enabled_sections' => $enabledSections,
            'filters' => is_array($config['filters'] ?? null) ? $config['filters'] : null,
            'latest_version' => 0,
        ]);
    }

    /**
     * Allocates a new immutable version row and executes (synchronously or queued).
     */
    public static function generateNewVersion(HistoricalReport $report, bool $async = false): HistoricalReportVersion
    {
        $version = DB::transaction(static function () use ($report): HistoricalReportVersion {
            $locked = HistoricalReport::query()->lockForUpdate()->findOrFail($report->id);
            $nextVersion = $locked->latest_version + 1;
            $locked->latest_version = $nextVersion;
            $locked->save();

            return HistoricalReportVersion::query()->create([
                'historical_report_id' => $locked->id,
                'version_number' => $nextVersion,
                'status' => HistoricalReportVersion::STATUS_PENDING,
                'progress_pct' => 5,
                'template_version' => BuildHistoricalReportDataset::TEMPLATE_VERSION,
                'methodology_version' => AdvancedAnalyticsEngine::METHODOLOGY_VERSION,
                'llm_model' => 'deterministic-evidence-engine',
                'prompt_version' => BuildHistoricalReportDataset::PROMPT_VERSION,
                'pdf_disk' => 'local',
                'json_disk' => 'local',
            ]);
        });

        if ($async) {
            GenerateHistoricalReportJob::dispatch($version->id)->onQueue('low');

            return $version;
        }

        return self::executeVersion($version);
    }

    /**
     * Executes the 12-step archival pipeline for a pending version.
     * Refuses to mutate an already-completed immutable version!
     */
    public static function executeVersion(HistoricalReportVersion $version): HistoricalReportVersion
    {
        if ($version->status === HistoricalReportVersion::STATUS_COMPLETED) {
            return $version;
        }

        $version->status = HistoricalReportVersion::STATUS_PROCESSING;
        $version->progress_pct = 15;
        $version->error_message = null;
        $version->save();

        try {
            $report = $version->report()->with('journal')->firstOrFail();

            // Steps 2-7: Deterministic retrieval, deduplication, statistics, chronology, validated narratives
            $dataset = new BuildHistoricalReportDataset($report)->execute();
            $version->progress_pct = 55;
            $version->dataset_snapshot_hash = (string) ($dataset['metadata']['dataset_snapshot_hash'] ?? '');
            $version->source_coverage = $dataset['data_completeness'];
            $version->save();

            $baseDir = sprintf('reports/journal-%d/report-%d/v%d', $report->journal_id, $report->id, $version->version_number);

            // Persist immutable JSON snapshot artifact (always stored for reproducibility & JSON export)
            $jsonContent = (string) json_encode($dataset, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $jsonPath = $baseDir . '/report.json';
            Storage::disk('local')->put($jsonPath, $jsonContent);
            $version->json_disk = 'local';
            $version->json_path = $jsonPath;
            $version->json_size_bytes = mb_strlen($jsonContent, '8bit');
            $version->progress_pct = 75;
            $version->save();

            // Steps 8-10: Process images incrementally, render & validate A4 PDF
            if (in_array($report->output_format, ['pdf', 'both'], true)) {
                $pdfBinary = new RenderHistoricalReportPdf($report, $dataset, $version->version_number)->execute();
                $pdfPath = $baseDir . '/report.pdf';
                Storage::disk('local')->put($pdfPath, $pdfBinary);
                $version->pdf_disk = 'local';
                $version->pdf_path = $pdfPath;
                $version->pdf_size_bytes = mb_strlen($pdfBinary, '8bit');
                unset($pdfBinary);
            }

            // Step 11: Seal immutable completed metadata
            $version->status = HistoricalReportVersion::STATUS_COMPLETED;
            $version->progress_pct = 100;
            $version->generated_at = now();
            $version->save();

            return $version;
        } catch (Throwable $e) {
            $version->status = HistoricalReportVersion::STATUS_FAILED;
            $version->error_message = mb_substr($e->getMessage(), 0, 2000);
            $version->save();

            throw $e;
        }
    }
}
