<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalConnector;
use App\Models\JournalPerson;
use App\Models\RawEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ThemeStatsAndRawEvidenceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function user_can_update_theme_via_profile_and_quick_endpoint(): void
    {
        $user = User::factory()->create([
            'locale' => 'it',
            'theme' => 'system',
        ]);

        $this->actingAs($user)
            ->post(route('settings.theme.update'), ['theme' => 'dark'])
            ->assertRedirect();

        $this->assertSame('dark', $user->fresh()->theme);

        $this->actingAs($user)
            ->put(route('settings.profile.update'), [
                'first_name' => 'Dennis',
                'last_name' => 'Rossi',
                'nickname' => null,
                'email' => $user->email,
                'locale' => 'it',
                'theme' => 'light',
                'time_format_24h' => 'true',
            ])
            ->assertRedirect(route('settings.profile.index'));

        $this->assertSame('light', $user->fresh()->theme);

        $this->actingAs($user)
            ->post(route('settings.theme.update'), ['theme' => 'invalid'])
            ->assertSessionHasErrors('theme');
    }

    #[Test]
    public function connector_file_upload_preserves_untouched_raw_source_with_dedup(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $connector = JournalConnector::query()->create([
            'journal_id' => $journal->id,
            'provider_key' => 'csv_import',
            'name' => 'CSV Test',
            'status' => 'configured',
            'sync_schedule' => 'manual',
        ]);

        $csvContent = "date,notes\n2026-01-10,Raw test note\n";
        $file1 = UploadedFile::fake()->createWithContent('history.csv', $csvContent);
        $file2 = UploadedFile::fake()->createWithContent('history.csv', $csvContent);

        $this->actingAs($user)
            ->post(route('journal.settings.integrations.ingest', [
                'slug' => $journal->slug,
                'connector' => $connector->id,
            ]), ['import_file' => $file1])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('journal.settings.integrations.ingest', [
                'slug' => $journal->slug,
                'connector' => $connector->id,
            ]), ['import_file' => $file2])
            ->assertRedirect();

        $this->assertSame(1, JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->where('is_raw_source', true)
            ->count());

        $att = JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->firstOrFail();

        Storage::disk('local')->assertExists($att->storage_path);
        $this->assertSame($csvContent, Storage::disk('local')->get($att->storage_path));
    }

    #[Test]
    public function contact_raw_evidence_upload_saves_original_binary_and_indexes_text(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['locale' => 'it']);
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $person = JournalPerson::query()->create([
            'journal_id' => $journal->id,
            'name' => 'Marco Bianchi',
            'normalized_name' => 'marco bianchi',
        ]);

        $chatText = "12/05/2025, 21:10 - Marco: Ci vediamo venerdì a Torino!\n";
        $txtFile = UploadedFile::fake()->createWithContent('chat_marco.txt', $chatText);
        $binFile = UploadedFile::fake()->createWithContent('memory.png', "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDRfakebinary", 'image/png');

        $this->actingAs($user)
            ->post(route('journal.people.evidence.store', [
                'slug' => $journal->slug,
                'person' => $person->id,
            ]), [
                'files' => [$txtFile, $binFile],
                'source_type' => 'whatsapp',
                'entry_date' => '2025-05-12',
                'caption' => 'Export chat Marco',
            ])
            ->assertRedirect();

        $this->assertSame(2, JournalAttachment::query()
            ->where('journal_id', $journal->id)
            ->where('journal_person_id', $person->id)
            ->where('is_raw_source', true)
            ->count());

        $ev = RawEvidence::query()
            ->where('journal_id', $journal->id)
            ->where('journal_person_id', $person->id)
            ->firstOrFail();

        $this->assertSame('whatsapp', $ev->source_type);
        $this->assertStringContainsString('Torino', $ev->raw_excerpt_or_transcript);

        $this->actingAs($user)
            ->get(route('journal.people.show', [
                'slug' => $journal->slug,
                'person' => $person->id,
            ]))
            ->assertOk()
            ->assertSee('chat_marco.txt')
            ->assertSee('memory.png');
    }

    #[Test]
    public function stats_and_storage_page_renders_and_streams_raw_evidence(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['locale' => 'it']);
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $evidence = RawEvidence::query()->create([
            'journal_id' => $journal->id,
            'entry_date' => '2026-02-01',
            'source_type' => 'audio_transcript',
            'source_identifier' => 'memo_feb.txt',
            'sha256' => RawEvidence::computeSha256('audio_transcript', 'memo_feb.txt', '2026-02-01', 'Verbatim note line.'),
            'raw_excerpt_or_transcript' => 'Verbatim note line.',
        ]);

        $this->actingAs($user)
            ->get(route('journal.settings.stats.index', ['slug' => $journal->slug]))
            ->assertOk()
            ->assertSee('memo_feb.txt')
            ->assertSee('Statistiche e Archiviazione');

        $this->actingAs($user)
            ->get(route('journal.settings.stats.evidence.download', [
                'slug' => $journal->slug,
                'evidence' => $evidence->id,
            ]))
            ->assertOk()
            ->assertStreamedContent('Verbatim note line.');
    }

    #[Test]
    public function italian_translations_fix_ml_train_button_and_keep_travel_train(): void
    {
        $it = json_decode((string) file_get_contents(base_path('lang/it.json')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('Treno', $it['Train']);
        $this->assertSame('Addestra Modello', $it['Train Model']);
        $this->assertSame('nuovi', $it['new']);
        $this->assertSame('Previsore Temporale dell\'Umore', $it['Mood Temporal Forecaster']);
    }
}
