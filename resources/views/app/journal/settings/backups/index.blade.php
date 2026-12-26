<?php
/**
 * @var \App\Models\Journal $journal
 * @var \Illuminate\Support\Collection<int, \App\Models\JournalBackup> $backups
 * @var array<int, array{exists: bool, checksum_valid: bool, key_matches_current_app_key: bool|null, size_bytes: int}> $verifications
 * @var string $keyFingerprint
 * @var bool $isSqliteFile
 * @var bool $canExportRawAppKey
 */
?>

<x-app-layout :journal="$journal">
  <x-slot:title>
    {{ __('Backups, Export & Restore') }}
  </x-slot>

  <x-breadcrumb :items="[
    ['label' => __('Dashboard'), 'route' => route('journal.index')],
    ['label' => $journal->name, 'route' => route('journal.show', ['slug' => $journal->slug])],
    ['label' => __('Settings'), 'route' => route('journal.settings.modules.index', ['slug' => $journal->slug])],
    ['label' => __('Backups & Export')]
  ]" />

  <div class="grid grow bg-gray-50 sm:grid-cols-[220px_1fr] dark:bg-gray-950">
    @include('app.journal.settings.partials.sidebar', ['journal' => $journal])

    <section class="p-4 sm:p-8">
      <div class="mx-auto max-w-4xl space-y-6 rounded-lg border border-gray-200 bg-white p-6 shadow-xs dark:border-gray-700 dark:bg-gray-900">
        <div>
          <h1 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ __('Backups, Database Export/Import & Encryption Keys') }}</h1>
          <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            {{ __('Export portable or AES-256-GCM encrypted archives (including entries, modules, provenance, mobile evidence, attachments, Knowledge Graph, decisions, finance, and AI memory) or create full SQLite snapshots.') }}
          </p>
        </div>

        @if (session('status'))
          <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200">
            {{ session('status') }}
          </div>
        @endif

        @if (session('generated_decrypt_key'))
          <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-700 dark:bg-amber-950/70 dark:text-amber-100">
            <p class="font-semibold">{{ __('Save Your Decrypt Key Now (Shown Only Once)') }}</p>
            <p class="mt-1 text-xs">{{ __('You will need this key to decrypt and import your encrypted archive on any JournalOS instance:') }}</p>
            <code class="mt-2 block break-all rounded bg-white px-3 py-2 font-mono text-xs text-gray-900 ring-1 ring-amber-300 select-all dark:bg-gray-900 dark:text-amber-100 dark:ring-amber-700">{{ session('generated_decrypt_key') }}</code>
          </div>
        @endif

        @if ($errors->any())
          <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-200">
            <ul class="list-inside list-disc space-y-1">
              @foreach ($errors->all() as $err)
                <li>{{ $err }}</li>
              @endforeach
            </ul>
          </div>
        @endif

        <!-- Key Fingerprint & Decrypt Key Bundle -->
        <div class="rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800/50">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Instance Encryption Key Fingerprint') }}</h2>
              <p class="mt-0.5 font-mono text-xs text-gray-600 dark:text-gray-400">SHA-256: {{ substr($keyFingerprint, 0, 24) }}&hellip;</p>
              <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                {{ __('Raw SQLite columns are encrypted at rest with APP_KEY. Export the decrypt key bundle if you plan to restore raw .sqlite files onto a new server.') }}
              </p>
            </div>
            @if ($canExportRawAppKey)
              <a href="{{ route('journal.settings.backups.key', ['slug' => $journal->slug]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-amber-300 bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-900 hover:bg-amber-100 dark:border-amber-700 dark:bg-amber-950/60 dark:text-amber-200">
                <x-phosphor-key class="size-4" />
                {{ __('Download Decrypt Key Bundle (.json)') }}
              </a>
            @endif
          </div>
        </div>

        <!-- Create Backups Grid -->
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
          <!-- Portable / Encrypted Archive -->
          <form method="POST" action="{{ route('journal.settings.backups.portable', ['slug' => $journal->slug]) }}" class="space-y-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700" x-data="{ encrypt: true }">
            @csrf
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('1. Create Portable / Encrypted Archive') }}</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Cross-instance portable archive containing all journal entries, modules, provenance, mobile evidence, attachments, and intelligence records.') }}</p>

            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Label (optional)') }}</label>
              <input type="text" name="label" placeholder="{{ __('Pre-migration archive') }}" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
            </div>

            <label class="flex items-center gap-2 text-xs font-medium text-gray-700 dark:text-gray-300">
              <input type="checkbox" name="encrypt" value="1" x-model="encrypt" class="rounded border-gray-300 text-indigo-600" />
              {{ __('Encrypt archive with AES-256-GCM (PBKDF2-SHA256)') }}
            </label>

            <div x-show="encrypt">
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Custom Passphrase (leave empty to auto-generate a random 256-bit key)') }}</label>
              <input type="password" name="passphrase" minlength="8" placeholder="{{ __('Min 8 chars or leave blank for auto key') }}" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
            </div>

            <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-500">
              {{ __('Create Journal Archive') }}
            </button>
          </form>

          <!-- Full SQLite Database Snapshot -->
          <form method="POST" action="{{ route('journal.settings.backups.sqlite', ['slug' => $journal->slug]) }}" class="space-y-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
            @csrf
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('2. Full SQLite Database Snapshot') }}</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Atomic VACUUM INTO snapshot of the entire SQLite database file with SHA-256 integrity verification.') }}</p>

            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Snapshot Label (optional)') }}</label>
              <input type="text" name="label" placeholder="{{ __('Weekly full DB snapshot') }}" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
            </div>

            <button type="submit" @disabled(!$isSqliteFile) class="cursor-pointer rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-500 disabled:opacity-50">
              {{ __('Create Full SQLite Snapshot') }}
            </button>
          </form>
        </div>

        <!-- 3. Selective Export ZIP (Raw Originals + Processed Data) -->
        <form method="POST" action="{{ route('journal.settings.backups.selective', ['slug' => $journal->slug]) }}" class="space-y-4 rounded-lg border border-indigo-200 bg-indigo-50/40 p-4 dark:border-indigo-900 dark:bg-indigo-950/20" x-data="{ scope: 'person' }">
          @csrf
          <div>
            <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('3. Selective Export (ZIP — Raw + Processed)') }}</h2>
            <p class="mt-0.5 text-xs text-gray-600 dark:text-gray-400">
              {{ __('Download a focused ZIP archive filtered by person, place, event category, hobby, tag, or date range — bundling BOTH untouched original files / verbatim evidence and processed notes, modules, events, and dossiers.') }}
            </p>
          </div>

          <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Export Scope') }}</label>
              <select name="scope" x-model="scope" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
                <option value="person">{{ __('Person (dossier + raw + history)') }}</option>
                <option value="place">{{ __('Place') }}</option>
                <option value="event_category">{{ __('Event Category') }}</option>
                <option value="hobby">{{ __('Hobby') }}</option>
                <option value="tag">{{ __('Tag') }}</option>
                <option value="date_range">{{ __('Date Range') }}</option>
              </select>
            </div>

            <div x-show="scope === 'person'">
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Person') }}</label>
              <select name="person_id" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
                @foreach (($people ?? []) as $p)
                  <option value="{{ $p->id }}">{{ $p->name }}</option>
                @endforeach
              </select>
            </div>

            <div x-show="scope === 'place'" x-cloak>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Place Name') }}</label>
              <input type="text" name="place_query" list="selective-places-list" placeholder="Torino" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
              <datalist id="selective-places-list">
                @foreach (($places ?? []) as $pl)
                  <option value="{{ $pl }}"></option>
                @endforeach
              </datalist>
            </div>

            <div x-show="scope === 'event_category'" x-cloak>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Event Category') }}</label>
              <input type="text" name="event_category" list="selective-event-cats" placeholder="travel" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
              <datalist id="selective-event-cats">
                @foreach (($eventCategories ?? []) as $ec)
                  <option value="{{ $ec }}"></option>
                @endforeach
              </datalist>
            </div>

            <div x-show="scope === 'hobby'" x-cloak>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Hobby') }}</label>
              <select name="hobby_type" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
                @foreach (($hobbyTypes ?? []) as $ht)
                  <option value="{{ $ht }}">{{ __(ucfirst(str_replace('_', ' ', $ht))) }}</option>
                @endforeach
              </select>
            </div>

            <div x-show="scope === 'tag'" x-cloak>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Tag') }}</label>
              <select name="tag_id" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
                @foreach (($tags ?? []) as $tg)
                  <option value="{{ $tg->id }}">#{{ $tg->name }}</option>
                @endforeach
              </select>
            </div>

            <div class="grid grid-cols-2 gap-2">
              <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('From') }}</label>
                <input type="date" name="from" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
              </div>
              <div>
                <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('To') }}</label>
                <input type="date" name="to" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
              </div>
            </div>
          </div>

          <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-4 text-xs text-gray-700 dark:text-gray-300">
              <label class="flex items-center gap-1.5">
                <input type="checkbox" name="include_raw_files" value="1" checked class="rounded border-gray-300 text-indigo-600" />
                {{ __('Include untouched raw files & verbatim evidence') }}
              </label>
              <label class="flex items-center gap-1.5">
                <input type="checkbox" name="include_processed" value="1" checked class="rounded border-gray-300 text-indigo-600" />
                {{ __('Include processed notes, modules & dossiers') }}
              </label>
            </div>
            <button type="submit" class="cursor-pointer rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-indigo-500">
              {{ __('Download Selective ZIP') }}
            </button>
          </div>
        </form>

        <!-- Import / Restore External File -->
        <form method="POST" action="{{ route('journal.settings.backups.import', ['slug' => $journal->slug]) }}" enctype="multipart/form-data" class="space-y-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700" x-data="{ mode: 'portable' }">
          @csrf
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Import / Restore from File') }}</h2>
          <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('An automatic pre-restore safety backup is always created before applying any import or SQLite replacement.') }}</p>

          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Import Mode') }}</label>
              <select name="import_mode" x-model="mode" class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100">
                <option value="portable">{{ __('Portable JSON / Encrypted .josenc.json Archive') }}</option>
                <option value="sqlite">{{ __('Full SQLite Database (.sqlite)') }}</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Backup File') }}</label>
              <input type="file" name="backup_file" required class="mt-1 w-full text-xs text-gray-700 dark:text-gray-300" />
            </div>
          </div>

          <div x-show="mode === 'portable'">
            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Decrypt Key / Passphrase (required only for encrypted .josenc.json archives)') }}</label>
            <input type="password" name="decrypt_key" placeholder="joskey:..." class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
          </div>

          <div x-show="mode === 'sqlite'">
            <label class="block text-xs font-medium text-gray-700 dark:text-gray-300">{{ __('Source Instance APP_KEY (optional — automatically re-encrypts columns if DB came from another server)') }}</label>
            <input type="password" name="source_app_key" placeholder="base64:..." class="mt-1 w-full rounded-md border border-gray-300 bg-white px-2.5 py-1.5 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100" />
          </div>

          <button type="submit" class="cursor-pointer rounded-lg bg-gray-900 px-3.5 py-2 text-xs font-semibold text-white hover:bg-gray-800 dark:bg-gray-100 dark:text-gray-900 dark:hover:bg-gray-200">
            {{ __('Upload & Restore') }}
          </button>
        </form>

        <!-- Stored Backups History -->
        <div class="space-y-3">
          <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('Saved Backups (:count)', ['count' => $backups->count()]) }}</h2>

          @forelse ($backups as $b)
            @php($v = $verifications[$b->id] ?? ['exists' => false, 'checksum_valid' => false])
            <div class="rounded-lg border border-gray-200 p-3 text-xs dark:border-gray-700">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <span class="font-semibold text-gray-900 dark:text-gray-100">#{{ $b->id }} &middot; {{ $b->label }}</span>
                  <span class="ml-1.5 rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-medium uppercase text-gray-700 dark:bg-gray-800 dark:text-gray-300">{{ $b->scope }}</span>
                  @if ($v['checksum_valid'])
                    <span class="ml-1 rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-medium text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300">{{ __('SHA-256 OK') }}</span>
                  @else
                    <span class="ml-1 rounded bg-rose-50 px-1.5 py-0.5 text-[10px] font-medium text-rose-700 dark:bg-rose-950/60 dark:text-rose-300">{{ __('Missing/Corrupt') }}</span>
                  @endif
                  <p class="mt-0.5 text-gray-500 dark:text-gray-400">
                    {{ $b->created_at->format('Y-m-d H:i:s') }} &middot; {{ number_format($b->file_size_bytes / 1024, 1) }} KB &middot; SHA256: {{ substr($b->sha256_checksum, 0, 16) }}&hellip;
                  </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                  @if ($v['exists'])
                    <a href="{{ route('journal.settings.backups.download', ['slug' => $journal->slug, 'backup' => $b->id]) }}" class="rounded border border-gray-300 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800">
                      {{ __('Download') }}
                    </a>

                    <form method="POST" action="{{ route('journal.settings.backups.restore', ['slug' => $journal->slug, 'backup' => $b->id]) }}" class="inline-flex items-center gap-1" onsubmit="return confirm('{{ __('Restore this backup? An automatic safety backup of current data will be created first.') }}')">
                      @csrf
                      @if ($b->scope === 'journal_encrypted')
                        <input type="password" name="decrypt_key" required placeholder="{{ __('Decrypt key') }}" class="w-32 rounded border border-gray-300 px-2 py-1 text-xs dark:border-gray-700 dark:bg-gray-800" />
                      @endif
                      <button type="submit" class="cursor-pointer rounded border border-indigo-300 bg-indigo-50 px-2.5 py-1 font-medium text-indigo-700 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-200">
                        {{ __('Restore') }}
                      </button>
                    </form>
                  @endif

                  <form method="POST" action="{{ route('journal.settings.backups.destroy', ['slug' => $journal->slug, 'backup' => $b->id]) }}" onsubmit="return confirm('{{ __('Delete this backup file permanently?') }}')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="cursor-pointer rounded border border-rose-200 px-2.5 py-1 font-medium text-rose-600 hover:bg-rose-50 dark:border-rose-800 dark:text-rose-300">
                      {{ __('Delete') }}
                    </button>
                  </form>
                </div>
              </div>
            </div>
          @empty
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('No backups stored yet.') }}</p>
          @endforelse
        </div>
      </div>
    </section>
  </div>
</x-app-layout>
