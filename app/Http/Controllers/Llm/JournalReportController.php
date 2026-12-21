<?php

declare(strict_types=1);

namespace App\Http\Controllers\Llm;

use App\Actions\LogJournalLlmAccess;
use App\Actions\Reports\DestroyHistoricalReport;
use App\Actions\Reports\GenerateHistoricalReport;
use App\Enums\LlmAccessAction;
use App\Http\Controllers\Controller;
use App\Models\HistoricalReport;
use App\Models\HistoricalReportVersion;
use App\Models\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

final class JournalReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $reports = HistoricalReport::query()
            ->where('journal_id', $journal->id)
            ->with('versions')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json(['reports' => $reports]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'report_type' => ['nullable', 'string', 'in:' . implode(',', HistoricalReport::REPORT_TYPES)],
            'period_type' => ['nullable', 'string'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'timezone' => ['nullable', 'string'],
            'output_format' => ['nullable', 'string'],
            'detail_level' => ['nullable', 'string'],
            'include_evidence' => ['nullable', 'boolean'],
            'include_statistics' => ['nullable', 'boolean'],
            'include_charts' => ['nullable', 'boolean'],
            'include_photos' => ['nullable', 'boolean'],
            'include_sources' => ['nullable', 'boolean'],
            'enabled_sections' => ['nullable', 'array'],
            'async' => ['nullable', 'boolean'],
        ]);

        $report = GenerateHistoricalReport::createConfiguration($journal, $validated);
        $version = GenerateHistoricalReport::generateNewVersion($report, async: (bool) ($validated['async'] ?? false));

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json([
            'report' => $report->fresh(),
            'version' => $version,
        ], 201);
    }

    public function regenerate(Request $request, string $accessKey, int $report): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = HistoricalReport::query()->where('journal_id', $journal->id)->findOrFail($report);
        $version = GenerateHistoricalReport::generateNewVersion($record, async: $request->boolean('async', false));

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json([
            'report' => $record->fresh(),
            'version' => $version,
        ], 201);
    }

    public function showVersion(Request $request, string $accessKey, int $report, int $version): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::READ)->execute();

        $record = HistoricalReport::query()->where('journal_id', $journal->id)->findOrFail($report);
        $ver = HistoricalReportVersion::query()
            ->where('historical_report_id', $record->id)
            ->where('version_number', $version)
            ->firstOrFail();

        $dataset = null;
        if ($ver->json_path !== null && Storage::disk($ver->json_disk)->exists($ver->json_path)) {
            $raw = Storage::disk($ver->json_disk)->get($ver->json_path);
            if (is_string($raw)) {
                $dataset = json_decode($raw, true);
            }
        }

        return response()->json([
            'report' => $record,
            'version' => $ver,
            'dataset' => $dataset,
        ]);
    }

    public function destroy(Request $request, string $accessKey, int $report): JsonResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = HistoricalReport::query()->where('journal_id', $journal->id)->findOrFail($report);
        new DestroyHistoricalReport($record)->execute();

        new LogJournalLlmAccess($journal, $request->fullUrl(), null, null, null, LlmAccessAction::WRITE)->execute();

        return response()->json(['deleted' => true, 'report_id' => $report]);
    }
}
