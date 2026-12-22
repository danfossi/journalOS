<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Journal;
use App\Services\MobileAgent\DailyLifeSynthesizer;
use Illuminate\Console\Command;

final class SynthesizePendingMobileDaysCommand extends Command
{
    protected $signature = 'journalos:synthesize-mobile-days {--journal= : Optional journal ID} {--limit=10 : Max days per journal}';

    protected $description = 'Rationalize and synthesize pending raw smartphone evidence into daily drafts or auto-applied entries.';

    public function handle(DailyLifeSynthesizer $synthesizer): int
    {
        $query = Journal::query();
        if ($this->option('journal') !== null) {
            $query->whereKey((int) $this->option('journal'));
        }

        $limit = max(1, min(60, (int) $this->option('limit')));
        $today = now()->toDateString();
        $processedTotal = 0;

        foreach ($query->get() as $journal) {
            $pending = $synthesizer->pendingDates($journal, $limit + 1);
            foreach ($pending as $item) {
                // Skip the still-ongoing current day during nightly batch runs so we wait until day completion (04:00)
                if ($item['date'] === $today && $this->option('journal') === null) {
                    continue;
                }
                $synthesizer->synthesizeDate($journal, $item['date']);
                $processedTotal++;
                if ($processedTotal >= $limit) {
                    break;
                }
            }
        }

        $this->info("Synthesized {$processedTotal} day(s).");

        return self::SUCCESS;
    }
}
