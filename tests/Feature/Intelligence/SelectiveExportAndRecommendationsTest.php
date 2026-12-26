<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\JournalAttachment;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\ModuleEnergy;
use App\Models\ModuleHobbies;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\RawEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ZipArchive;

final class SelectiveExportAndRecommendationsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function selective_export_by_person_bundles_raw_and_processed_files(): void
    {
        Storage::fake('local');

        $user = User::factory()->create(['locale' => 'it']);
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $person = JournalPerson::query()->create([
            'journal_id' => $journal->id,
            'name' => 'Elena Conti',
            'normalized_name' => 'elena conti',
        ]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 5,
            'day' => 10,
            'notes' => 'Cena piacevole con Elena Conti in centro a Torino.',
        ]);
        $entry->people()->attach($person->id);

        ModuleMood::factory()->create([
            'journal_entry_id' => $entry->id,
            'mood' => 'good',
        ]);

        $rawBytes = "10/05/2026 - Elena: ci vediamo alle 20:30!\n";
        Storage::disk('local')->put("journals/{$journal->id}/raw_sources/elena_chat.txt", $rawBytes);

        JournalAttachment::query()->create([
            'journal_id' => $journal->id,
            'journal_person_id' => $person->id,
            'is_raw_source' => true,
            'disk' => 'local',
            'storage_path' => "journals/{$journal->id}/raw_sources/elena_chat.txt",
            'original_filename' => 'elena_chat.txt',
            'mime_type' => 'text/plain',
            'size_bytes' => strlen($rawBytes),
            'sha256' => hash('sha256', $rawBytes),
        ]);

        RawEvidence::query()->create([
            'journal_id' => $journal->id,
            'journal_person_id' => $person->id,
            'entry_date' => '2026-05-10',
            'source_type' => 'whatsapp',
            'source_identifier' => 'elena_chat.txt',
            'sha256' => RawEvidence::computeSha256('whatsapp', 'elena_chat.txt', '2026-05-10', $rawBytes),
            'raw_excerpt_or_transcript' => $rawBytes,
        ]);

        $response = $this->actingAs($user)
            ->post(route('journal.settings.backups.selective', ['slug' => $journal->slug]), [
                'scope' => 'person',
                'person_id' => $person->id,
                'include_raw_files' => '1',
                'include_processed' => '1',
            ])
            ->assertOk();

        $file = $response->baseResponse->getFile();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($file->getPathname()) === true);

        $this->assertNotFalse($zip->locateName('manifest.json'));
        $this->assertNotFalse($zip->locateName('processed/entries.json'));
        $this->assertNotFalse($zip->locateName('processed/person_dossier.json'));
        $this->assertNotFalse($zip->locateName('raw/raw_evidence_index.json'));

        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $manifest['counts']['entries']);
        $this->assertSame(1, $manifest['counts']['raw_evidences']);
        $this->assertSame(1, $manifest['counts']['raw_files_bundled']);

        $zip->close();
    }

    #[Test]
    public function selective_export_by_hobby_filters_encrypted_modules_in_php(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $entryMusic = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 4,
            'day' => 1,
            'notes' => 'Suonato la chitarra.',
        ]);
        ModuleHobbies::query()->create([
            'journal_entry_id' => $entryMusic->id,
            'did_hobbies' => 'yes',
            'hobby_types' => ['music_instrument'],
        ]);

        $entryGaming = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 4,
            'day' => 2,
            'notes' => 'Sessione gaming.',
        ]);
        ModuleHobbies::query()->create([
            'journal_entry_id' => $entryGaming->id,
            'did_hobbies' => 'yes',
            'hobby_types' => ['gaming'],
        ]);

        $response = $this->actingAs($user)
            ->post(route('journal.settings.backups.selective', ['slug' => $journal->slug]), [
                'scope' => 'hobby',
                'hobby_type' => 'music_instrument',
                'include_raw_files' => '0',
                'include_processed' => '1',
            ])
            ->assertOk();

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()) === true);
        $entries = json_decode((string) $zip->getFromName('processed/entries.json'), true, 512, JSON_THROW_ON_ERROR);
        $zip->close();

        $this->assertCount(1, $entries);
        $this->assertSame('2026-04-01', $entries[0]['date']);
    }

    #[Test]
    public function recommendations_hub_works_on_web_rest_and_mcp(): void
    {
        $user = User::factory()->create(['locale' => 'it']);
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ,
            'llm_access_key' => str_repeat('r', 64),
        ]);

        for ($i = 1; $i <= 6; $i++) {
            $date = now()->subDays($i);
            $entry = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $date->year,
                'month' => $date->month,
                'day' => $date->day,
            ]);
            ModuleMood::factory()->create([
                'journal_entry_id' => $entry->id,
                'mood' => $i <= 3 ? 'great' : 'okay',
            ]);
            ModuleEnergy::factory()->create([
                'journal_entry_id' => $entry->id,
                'energy' => $i <= 3 ? 'high' : 'normal',
            ]);
            ModulePhysicalActivity::factory()->create([
                'journal_entry_id' => $entry->id,
                'has_done_physical_activity' => $i <= 3 ? 'yes' : 'no',
            ]);
        }

        // Web page
        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.recommendations', ['slug' => $journal->slug, 'horizon' => 7]))
            ->assertOk()
            ->assertSee('Hub Raccomandazioni');

        // LLM REST
        $this->getJson("/llm/{$journal->llm_access_key}/recommendations?horizon=30")
            ->assertOk()
            ->assertJsonPath('recommendations.horizon_days', 30)
            ->assertJsonStructure([
                'journal_id',
                'recommendations' => ['horizon_days', 'context', 'buckets', 'disclaimer'],
            ]);

        // MCP tool
        $this->postJson("/llm/{$journal->llm_access_key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'get_recommendations',
                'arguments' => ['horizon_days' => 7],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('result.isError', false);
    }
}
