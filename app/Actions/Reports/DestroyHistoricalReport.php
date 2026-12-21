<?php

declare(strict_types=1);

namespace App\Actions\Reports;

use App\Jobs\LogUserAction;
use App\Models\HistoricalReport;
use App\Models\HistoricalReportVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final readonly class DestroyHistoricalReport
{
    public function __construct(
        private HistoricalReport $report,
        private ?User $user = null,
    ) {}

    /**
     * Permanently delete the report configuration, all version rows, and stored PDF/JSON artifacts.
     */
    public function execute(): void
    {
        $reportId = $this->report->id;
        $reportTitle = $this->report->title;
        $journal = $this->report->journal;

        /** @var array<int, array{disk: string, path: string}> $filesToDelete */
        $filesToDelete = [];

        $versions = HistoricalReportVersion::query()
            ->where('historical_report_id', $this->report->id)
            ->get();

        foreach ($versions as $version) {
            if ($version->pdf_path !== null) {
                $filesToDelete[] = ['disk' => $version->pdf_disk, 'path' => $version->pdf_path];
            }
            if ($version->json_path !== null) {
                $filesToDelete[] = ['disk' => $version->json_disk, 'path' => $version->json_path];
            }
        }

        DB::transaction(function (): void {
            HistoricalReportVersion::query()
                ->where('historical_report_id', $this->report->id)
                ->delete();

            $this->report->delete();
        });

        foreach ($filesToDelete as $file) {
            if (Storage::disk($file['disk'])->exists($file['path'])) {
                Storage::disk($file['disk'])->delete($file['path']);
            }
        }

        if ($this->user !== null && $journal !== null) {
            LogUserAction::dispatch(
                user: $this->user,
                journal: $journal,
                action: 'historical_report_deleted',
                description: sprintf('Deleted historical report #%d (%s)', $reportId, $reportTitle),
            )->onQueue('low');
        }
    }

    /**
     * Delete a single historical report version and its stored artifacts.
     */
    public static function destroyVersion(HistoricalReport $report, HistoricalReportVersion $version, ?User $user = null): void
    {
        if ($version->historical_report_id !== $report->id) {
            abort(404);
        }

        $versionNumber = $version->version_number;
        $filesToDelete = [];
        if ($version->pdf_path !== null) {
            $filesToDelete[] = ['disk' => $version->pdf_disk, 'path' => $version->pdf_path];
        }
        if ($version->json_path !== null) {
            $filesToDelete[] = ['disk' => $version->json_disk, 'path' => $version->json_path];
        }

        DB::transaction(function () use ($report, $version): void {
            $version->delete();

            $remainingMax = (int) HistoricalReportVersion::query()
                ->where('historical_report_id', $report->id)
                ->max('version_number');

            $report->latest_version = $remainingMax;
            $report->save();
        });

        foreach ($filesToDelete as $file) {
            if (Storage::disk($file['disk'])->exists($file['path'])) {
                Storage::disk($file['disk'])->delete($file['path']);
            }
        }

        if ($user !== null && $report->journal !== null) {
            LogUserAction::dispatch(
                user: $user,
                journal: $report->journal,
                action: 'historical_report_version_deleted',
                description: sprintf('Deleted version v%d of historical report #%d', $versionNumber, $report->id),
            )->onQueue('low');
        }
    }
}
