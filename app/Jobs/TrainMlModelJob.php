<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Journal;
use App\Services\Ml\MlEngine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class TrainMlModelJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 180;

    public function __construct(
        public readonly int $journalId,
        public readonly string $modelKey,
        public readonly string $triggerSource = 'queued',
        public readonly bool $autoPromote = true,
    ) {
        $this->onQueue('low');
    }

    public function handle(MlEngine $engine): void
    {
        $journal = Journal::query()->with('user')->find($this->journalId);
        if ($journal === null || $journal->user === null) {
            return;
        }

        $engine->trainModel(
            journal: $journal,
            owner: $journal->user,
            modelKey: $this->modelKey,
            triggerSource: $this->triggerSource,
            autoPromote: $this->autoPromote,
        );
    }
}
