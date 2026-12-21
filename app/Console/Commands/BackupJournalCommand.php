<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Journal;
use App\Models\User;
use App\Services\Backup\JournalBackupService;
use Illuminate\Console\Command;

final class BackupJournalCommand extends Command
{
    protected $signature = 'journalos:backup
        {--journal= : Journal ID (required for portable/encrypted mode)}
        {--mode=sqlite : Backup mode: sqlite | portable | encrypted}
        {--passphrase= : Optional passphrase for encrypted portable backup}
        {--label= : Optional backup label}';

    protected $description = 'Create a verified JournalOS backup (SQLite snapshot, portable JSON, or AES-256-GCM encrypted archive)';

    public function handle(JournalBackupService $service): int
    {
        $mode = mb_strtolower((string) $this->option('mode'));
        $label = $this->option('label');
        $labelStr = is_string($label) && mb_trim($label) !== '' ? $label : null;

        if ($mode === 'sqlite') {
            $user = User::query()->orderBy('id')->first();
            if ($user === null) {
                $this->error('No user found in database.');

                return self::FAILURE;
            }
            $journalId = $this->option('journal');
            $journal = is_numeric($journalId) ? Journal::query()->find((int) $journalId) : null;

            $backup = $service->createSqliteDatabaseBackup($user, $journal, $labelStr);
            $this->info(sprintf('SQLite backup #%d created: %s (%d bytes, sha256=%s)', $backup->id, $backup->file_path, $backup->file_size_bytes, $backup->sha256_checksum));

            return self::SUCCESS;
        }

        $journalId = $this->option('journal');
        $journal = is_numeric($journalId)
            ? Journal::query()->find((int) $journalId)
            : Journal::query()->orderBy('id')->first();

        if ($journal === null || $journal->user === null) {
            $this->error('Journal not found.');

            return self::FAILURE;
        }

        $encrypt = $mode === 'encrypted';
        $passphrase = is_string($this->option('passphrase')) ? $this->option('passphrase') : null;

        $res = $service->exportJournal($journal, $journal->user, $encrypt, $passphrase, $labelStr);
        $this->info(sprintf(
            'Journal backup #%d created: %s (%d bytes, sha256=%s)',
            $res['backup']->id,
            $res['backup']->file_path,
            $res['backup']->file_size_bytes,
            $res['backup']->sha256_checksum,
        ));

        if ($res['decrypt_key'] !== null) {
            $this->warn('DECRYPT KEY (save securely, shown once): ' . $res['decrypt_key']);
        }

        return self::SUCCESS;
    }
}
