<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\CheckPresenceOfContentInJournalEntry;
use App\Models\JournalEntry;
use Illuminate\Console\Command;

final class SyncJournalEntryContentCommand extends Command
{
    protected $signature = 'journalos:sync-entry-content {--journal= : Optional journal ID filter}';

    protected $description = 'Synchronously recompute has_content flags for journal entries';

    public function handle(): int
    {
        $query = JournalEntry::query()->orderBy('id');

        if ($this->option('journal') !== null && is_numeric($this->option('journal'))) {
            $query->where('journal_id', (int) $this->option('journal'));
        }

        $total = 0;
        $withContent = 0;

        $query->chunkById(200, function ($entries) use (&$total, &$withContent): void {
            foreach ($entries as $entry) {
                $total++;
                if (CheckPresenceOfContentInJournalEntry::syncNow($entry)) {
                    $withContent++;
                }
            }
        });

        $this->info(sprintf('Synced %d journal entries (%d with content).', $total, $withContent));

        return self::SUCCESS;
    }
}
