<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Actions\Reports\DestroyHistoricalReport;
use App\Actions\Reports\GenerateHistoricalReport;
use App\Http\Controllers\Controller;
use App\Models\HistoricalReport;
use App\Models\HistoricalReportVersion;
use App\Models\Journal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class JournalReportController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $reports = HistoricalReport::query()
            ->where('journal_id', $journal->id)
            ->with('versions')
            ->orderByDesc('created_at')
            ->get();

        return view('app.journal.reports.index', [
            'journal' => $journal,
            'reports' => $reports,
            'allSections' => HistoricalReport::SECTION_TITLES,
            'defaults' => [
                'report_type' => 'historical',
                'period_type' => 'custom',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'timezone' => 'UTC',
                'output_format' => 'both',
                'detail_level' => 'complete',
                'include_evidence' => true,
                'include_statistics' => true,
                'include_charts' => true,
                'include_photos' => true,
                'include_sources' => true,
                'enabled_sections' => HistoricalReport::ALL_SECTIONS,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'report_type' => ['nullable', 'string', 'in:' . implode(',', HistoricalReport::REPORT_TYPES)],
            'period_type' => ['required', 'string', 'in:' . implode(',', HistoricalReport::PERIOD_TYPES)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'output_format' => ['required', 'string', 'in:' . implode(',', HistoricalReport::OUTPUT_FORMATS)],
            'detail_level' => ['required', 'string', 'in:' . implode(',', HistoricalReport::DETAIL_LEVELS)],
            'include_evidence' => ['nullable', 'boolean'],
            'include_statistics' => ['nullable', 'boolean'],
            'include_charts' => ['nullable', 'boolean'],
            'include_photos' => ['nullable', 'boolean'],
            'include_sources' => ['nullable', 'boolean'],
            'enabled_sections' => ['nullable', 'array'],
            'async' => ['nullable', 'boolean'],
        ]);

        $config = array_merge($validated, [
            'include_evidence' => $request->boolean('include_evidence', true),
            'include_statistics' => $request->boolean('include_statistics', true),
            'include_charts' => $request->boolean('include_charts', true),
            'include_photos' => $request->boolean('include_photos', true),
            'include_sources' => $request->boolean('include_sources', true),
        ]);

        $report = GenerateHistoricalReport::createConfiguration($journal, $config, $request->user());
        $version = GenerateHistoricalReport::generateNewVersion($report, async: $request->boolean('async', false));

        return back()->with('status', sprintf(
            'Historical report #%d (v%d) %s.',
            $report->id,
            $version->version_number,
            $version->status === HistoricalReportVersion::STATUS_COMPLETED ? 'generated' : 'queued',
        ));
    }

    public function regenerate(Request $request, string $slug, int $report): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = HistoricalReport::query()->where('journal_id', $journal->id)->findOrFail($report);
        $version = GenerateHistoricalReport::generateNewVersion($record, async: $request->boolean('async', false));

        return back()->with('status', sprintf(
            'Generated new immutable version v%d for report #%d (prior versions preserved).',
            $version->version_number,
            $record->id,
        ));
    }

    public function downloadPdf(Request $request, string $slug, int $report, int $version): StreamedResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = HistoricalReport::query()->where('journal_id', $journal->id)->findOrFail($report);
        $ver = HistoricalReportVersion::query()
            ->where('historical_report_id', $record->id)
            ->where('version_number', $version)
            ->firstOrFail();

        if ($ver->pdf_path === null || !Storage::disk($ver->pdf_disk)->exists($ver->pdf_path)) {
            abort(404);
        }

        $filename = sprintf('journalos-report-%d-v%d.pdf', $record->id, $ver->version_number);
        $inline = $request->boolean('inline', false);

        if ($inline) {
            return Storage::disk($ver->pdf_disk)->response($ver->pdf_path, $filename, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $filename . '"',
            ]);
        }

        return Storage::disk($ver->pdf_disk)->download($ver->pdf_path, $filename, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function downloadJson(Request $request, string $slug, int $report, int $version): StreamedResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = HistoricalReport::query()->where('journal_id', $journal->id)->findOrFail($report);
        $ver = HistoricalReportVersion::query()
            ->where('historical_report_id', $record->id)
            ->where('version_number', $version)
            ->firstOrFail();

        if ($ver->json_path === null || !Storage::disk($ver->json_disk)->exists($ver->json_path)) {
            abort(404);
        }

        $filename = sprintf('journalos-report-%d-v%d.json', $record->id, $ver->version_number);

        return Storage::disk($ver->json_disk)->download($ver->json_path, $filename, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }

    public function destroy(Request $request, string $slug, int $report): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = HistoricalReport::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($report);

        $title = $record->title;
        new DestroyHistoricalReport($record, $request->user())->execute();

        return back()->with('status', __('Historical report ":title" and all its versions have been deleted.', ['title' => $title]));
    }

    public function destroyVersion(Request $request, string $slug, int $report, int $version): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = HistoricalReport::query()
            ->where('journal_id', $journal->id)
            ->findOrFail($report);

        $ver = HistoricalReportVersion::query()
            ->where('historical_report_id', $record->id)
            ->where('version_number', $version)
            ->firstOrFail();

        DestroyHistoricalReport::destroyVersion($record, $ver, $request->user());

        return back()->with('status', __('Deleted version v:version of report #:id.', ['version' => $version, 'id' => $record->id]));
    }
}
