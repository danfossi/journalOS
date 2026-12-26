<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Journal;
use App\Services\OwnerIntelligence\OwnerIntelligenceEngine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class RecalculateOwnerIntelligenceJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(
        public int $journalId,
        public string $runType = 'incremental',
        public bool $force = false,
        public ?string $from = null,
        public ?string $to = null,
    ) {
        $this->onQueue('low');
    }

    public function handle(OwnerIntelligenceEngine $engine): void
    {
        $journal = Journal::query()->with('user')->find($this->journalId);
        if ($journal === null || $journal->user === null) {
            return;
        }

        $engine->runAnalysis(
            journal: $journal,
            owner: $journal->user,
            runType: $this->runType,
            from: $this->from,
            to: $this->to,
            force: $this->force,
        );
    }
}
