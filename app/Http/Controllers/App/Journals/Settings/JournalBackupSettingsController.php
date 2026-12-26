<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals\Settings;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalBackup;
use App\Models\JournalEntity;
use App\Models\JournalPerson;
use App\Models\JournalTag;
use App\Models\LifeEvent;
use App\Models\ModuleHobbies;
use App\Services\Backup\JournalBackupService;
use App\Services\Backup\SelectiveExportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class JournalBackupSettingsController extends Controller
{
    public function index(Request $request, JournalBackupService $service): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');
        $user = $request->user();

        $backups = JournalBackup::query()
            ->where('user_id', $user->id)
            ->where(function ($q) use ($journal): void {
                $q->where('journal_id', $journal->id)->orWhereNull('journal_id');
            })
            ->orderByDesc('created_at')
            ->get();

        $verifications = [];
        foreach ($backups as $b) {
            $verifications[$b->id] = $service->verifyBackup($b);
        }

        $isSqliteFile = config('database.default') === 'sqlite'
            && is_file((string) config('database.connections.sqlite.database', ''));

        return view('app.journal.settings.backups.index', [
            'journal' => $journal,
            'backups' => $backups,
            'verifications' => $verifications,
            'keyFingerprint' => JournalBackupService::currentAppKeyFingerprint(),
            'isSqliteFile' => $isSqliteFile,
            'canExportRawAppKey' => (bool) $user->is_instance_admin || Journal::query()->where('user_id', $user->id)->count() > 0,
            'people' => JournalPerson::query()->where('journal_id', $journal->id)->orderBy('name')->get(['id', 'name']),
            'tags' => JournalTag::query()->where('journal_id', $journal->id)->orderBy('name')->get(['id', 'name']),
            'places' => JournalEntity::query()->where('journal_id', $journal->id)->where('entity_type', 'place')->orderBy('name')->pluck('name'),
            'eventCategories' => LifeEvent::query()->where('journal_id', $journal->id)->distinct()->pluck('event_type')->filter()->sort()->values(),
            'hobbyTypes' => ModuleHobbies::HOBBY_TYPES,
        ]);
    }

    public function exportSelective(Request $request, SelectiveExportService $service): BinaryFileResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'scope' => ['required', 'string', Rule::in(SelectiveExportService::SCOPES)],
            'person_id' => ['nullable', 'integer'],
            'place_query' => ['nullable', 'string', 'max:200'],
            'event_category' => ['nullable', 'string', 'max:120'],
            'hobby_type' => ['nullable', 'string', Rule::in(ModuleHobbies::HOBBY_TYPES)],
            'tag_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'include_raw_files' => ['nullable', 'boolean'],
            'include_processed' => ['nullable', 'boolean'],
        ]);

        $zipPath = $service->exportToZip($journal, [
            'scope' => $validated['scope'],
            'person_id' => isset($validated['person_id']) ? (int) $validated['person_id'] : null,
            'place_query' => $validated['place_query'] ?? null,
            'event_category' => $validated['event_category'] ?? null,
            'hobby_type' => $validated['hobby_type'] ?? null,
            'tag_id' => isset($validated['tag_id']) ? (int) $validated['tag_id'] : null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'include_raw_files' => $request->boolean('include_raw_files', true),
            'include_processed' => $request->boolean('include_processed', true),
        ]);

        $downloadName = sprintf('journalos-export-%s-%s.zip', $validated['scope'], now()->format('Ymd-His'));

        return response()->download($zipPath, $downloadName, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    public function exportPortable(Request $request, JournalBackupService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:200'],
            'encrypt' => ['nullable', 'boolean'],
            'passphrase' => ['nullable', 'string', 'min:8', 'max:255'],
        ]);

        $encrypt = $request->boolean('encrypt', false);
        $result = $service->exportJournal(
            journal: $journal,
            user: $request->user(),
            encrypt: $encrypt,
            passphrase: $validated['passphrase'] ?? null,
            label: $validated['label'] ?? null,
        );

        $redirect = back()->with('status', __('Backup #:id created successfully (SHA-256 verified).', ['id' => $result['backup']->id]));

        if ($result['decrypt_key'] !== null) {
            $redirect = $redirect->with('generated_decrypt_key', $result['decrypt_key']);
        }

        return $redirect;
    }

    public function snapshotSqlite(Request $request, JournalBackupService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'label' => ['nullable', 'string', 'max:200'],
        ]);

        $backup = $service->createSqliteDatabaseBackup(
            user: $request->user(),
            journal: $journal,
            label: $validated['label'] ?? null,
        );

        return back()->with('status', __('SQLite full database snapshot #:id created.', ['id' => $backup->id]));
    }

    public function import(Request $request, JournalBackupService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'import_mode' => ['required', 'string', 'in:portable,sqlite'],
            'backup_file' => ['required', 'file', 'max:204800'],
            'decrypt_key' => ['nullable', 'string', 'max:512'],
            'source_app_key' => ['nullable', 'string', 'max:512'],
        ]);

        $file = $request->file('backup_file');

        if ($validated['import_mode'] === 'sqlite') {
            $res = $service->restoreSqliteDatabase(
                user: $request->user(),
                sourceFilePath: $file->getRealPath(),
                sourceAppKey: $validated['source_app_key'] ?? null,
                journal: $journal,
            );

            return back()->with('status', __(
                'SQLite database restored cleanly (re-encrypted :rows rows across :tables tables). Pre-restore safety snapshot saved.',
                ['rows' => $res['reencrypted_rows'], 'tables' => $res['tables_reencrypted']],
            ));
        }

        $raw = file_get_contents($file->getRealPath());
        $res = $service->importJournal(
            targetJournal: $journal,
            user: $request->user(),
            rawContents: is_string($raw) ? $raw : '',
            decryptKey: $validated['decrypt_key'] ?? null,
            createSafetyBackup: true,
        );

        return back()->with('status', __(
            'Portable archive imported: :entries entries, :events events, :goals goals, :decisions decisions, :media media items.',
            [
                'entries' => $res['stats']['entries_restored'],
                'events' => $res['stats']['events_restored'],
                'goals' => $res['stats']['goals_restored'],
                'decisions' => $res['stats']['decisions_restored'],
                'media' => $res['stats']['media_restored'],
            ],
        ));
    }

    public function restore(Request $request, string $slug, int $backup, JournalBackupService $service): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $record = JournalBackup::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($backup);

        $validated = $request->validate([
            'decrypt_key' => ['nullable', 'string', 'max:512'],
            'source_app_key' => ['nullable', 'string', 'max:512'],
        ]);

        $disk = Storage::disk($record->disk);
        if (!$disk->exists($record->file_path)) {
            abort(404);
        }

        if ($record->scope === JournalBackup::SCOPE_DATABASE_SQLITE) {
            $res = $service->restoreSqliteDatabase(
                user: $request->user(),
                sourceFilePath: $disk->path($record->file_path),
                sourceAppKey: $validated['source_app_key'] ?? null,
                journal: $journal,
            );

            return back()->with('status', __(
                'Restored SQLite snapshot #:id (re-encrypted :rows rows). Pre-restore safety backup created.',
                ['id' => $record->id, 'rows' => $res['reencrypted_rows']],
            ));
        }

        $raw = (string) $disk->get($record->file_path);
        $res = $service->importJournal(
            targetJournal: $journal,
            user: $request->user(),
            rawContents: $raw,
            decryptKey: $validated['decrypt_key'] ?? null,
            createSafetyBackup: true,
        );

        return back()->with('status', __(
            'Restored backup #:id (:entries entries restored). Automatic safety backup saved.',
            ['id' => $record->id, 'entries' => $res['stats']['entries_restored']],
        ));
    }

    public function download(Request $request, string $slug, int $backup): StreamedResponse
    {
        $record = JournalBackup::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($backup);

        $disk = Storage::disk($record->disk);
        if (!$disk->exists($record->file_path)) {
            abort(404);
        }

        return $disk->download($record->file_path, basename($record->file_path));
    }

    public function downloadKeyBundle(Request $request): StreamedResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $bundle = json_encode([
            'warning' => 'SENSITIVE: Keep this decrypt key file offline in a password manager or encrypted vault. Required to decrypt raw SQLite database backups on another JournalOS instance.',
            'exported_at' => now()->toIso8601String(),
            'journal_name' => $journal->name,
            'cipher' => (string) config('app.cipher', 'AES-256-CBC'),
            'app_key' => (string) config('app.key', ''),
            'key_fingerprint' => JournalBackupService::currentAppKeyFingerprint(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $filename = sprintf('journalos-decrypt-key-%s.json', now()->format('Ymd'));

        return response()->streamDownload(static function () use ($bundle): void {
            echo $bundle;
        }, $filename, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function destroy(Request $request, string $slug, int $backup, JournalBackupService $service): RedirectResponse
    {
        $record = JournalBackup::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($backup);

        $id = $record->id;
        $service->deleteBackup($record);

        return back()->with('status', __('Backup #:id deleted permanently.', ['id' => $id]));
    }
}
