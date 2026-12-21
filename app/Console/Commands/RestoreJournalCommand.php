<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Journal;
use App\Models\User;
use App\Services\Backup\JournalBackupService;
use Illuminate\Console\Command;

final class RestoreJournalCommand extends Command
{
    protected $signature = 'journalos:restore
        {path : Absolute path to the backup file (.json, .josenc.json, or .sqlite)}
        {--mode=portable : Restore mode: portable | sqlite}
        {--journal= : Target Journal ID (for portable mode)}
        {--decrypt-key= : Decrypt key / passphrase (for encrypted portable archives)}
        {--source-app-key= : Source APP_KEY (for re-encrypting SQLite DB from another instance)}';

    protected $description = 'Restore a JournalOS portable/encrypted archive or full SQLite database snapshot';

    public function handle(JournalBackupService $service): int
    {
        $path = (string) $this->argument('path');
        if (!is_file($path)) {
            $this->error('Backup file not found: ' . $path);

            return self::FAILURE;
        }

        $mode = mb_strtolower((string) $this->option('mode'));

        if ($mode === 'sqlite') {
            $user = User::query()->orderBy('id')->first();
            if ($user === null) {
                $this->error('No user found in database.');

                return self::FAILURE;
            }
            $sourceKey = is_string($this->option('source-app-key')) ? $this->option('source-app-key') : null;
            $res = $service->restoreSqliteDatabase($user, $path, $sourceKey);
            $safetyId = $res['safety_backup'] !== null ? $res['safety_backup']->id : 0;
            $this->info(sprintf(
                'SQLite restored cleanly (re-encrypted %d rows across %d tables). Safety backup #%d created.',
                $res['reencrypted_rows'],
                $res['tables_reencrypted'],
                $safetyId,
            ));

            return self::SUCCESS;
        }

        $journalId = $this->option('journal');
        $journal = is_numeric($journalId)
            ? Journal::query()->find((int) $journalId)
            : Journal::query()->orderBy('id')->first();

        if ($journal === null || $journal->user === null) {
            $this->error('Target journal not found.');

            return self::FAILURE;
        }

        $raw = file_get_contents($path);
        $decryptKey = is_string($this->option('decrypt-key')) ? $this->option('decrypt-key') : null;
        $res = $service->importJournal($journal, $journal->user, is_string($raw) ? $raw : '', $decryptKey, true);

        $this->info(sprintf(
            'Portable archive restored into "%s": %d entries, %d events, %d goals, %d decisions, %d media items.',
            $journal->name,
            $res['stats']['entries_restored'],
            $res['stats']['events_restored'],
            $res['stats']['goals_restored'],
            $res['stats']['decisions_restored'],
            $res['stats']['media_restored'],
        ));

        return self::SUCCESS;
    }
}
