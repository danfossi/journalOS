<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Reports\GenerateHistoricalReport;
use App\Models\HistoricalReportVersion;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class GenerateHistoricalReportJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(
        public int $reportVersionId,
    ) {}

    public function handle(): void
    {
        $version = HistoricalReportVersion::query()->find($this->reportVersionId);
        if ($version === null || $version->status === HistoricalReportVersion::STATUS_COMPLETED) {
            return;
        }

        GenerateHistoricalReport::executeVersion($version);
    }
}
