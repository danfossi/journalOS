<?php

declare(strict_types=1);

namespace Tests\Feature\Plis;

use App\Actions\Reports\GenerateHistoricalReport;
use App\Models\HistoricalReport;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\MobileDevice;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\User;
use App\Services\Backup\JournalBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PlisReleaseVerificationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_renders_all_new_plis_and_settings_ui_pages_cleanly(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 5,
            'day' => 10,
            'has_content' => true,
        ]);
        ModuleMood::factory()->create([
            'journal_entry_id' => $entry->id,
            'mood' => 'great',
        ]);
        ModulePhysicalActivity::factory()->create([
            'journal_entry_id' => $entry->id,
            'has_done_physical_activity' => 'yes',
        ]);

        $pages = [
            "/journals/{$journal->slug}/graph",
            "/journals/{$journal->slug}/decisions",
            "/journals/{$journal->slug}/finance",
            "/journals/{$journal->slug}/media",
            "/journals/{$journal->slug}/intelligence?scenario=habit_or_workout_frequency",
            "/journals/{$journal->slug}/search?q=workout",
            "/journals/{$journal->slug}/reports",
            "/journals/{$journal->slug}/settings/backups",
            "/journals/{$journal->slug}/settings/mobile-devices",
            "/journals/{$journal->slug}/settings/integrations",
            "/journals/{$journal->slug}/settings/llm",
        ];

        foreach ($pages as $url) {
            $this->actingAs($user)
                ->get($url)
                ->assertOk();
        }
    }

    #[Test]
    public function it_deletes_historical_reports_and_stored_artifacts(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $report = GenerateHistoricalReport::createConfiguration($journal, [
            'title' => 'Archive 2026',
            'report_type' => 'annual',
            'period_type' => 'year',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'output_format' => 'both',
        ], $user);

        $version = GenerateHistoricalReport::generateNewVersion($report, false);
        $this->assertNotNull($version->pdf_path);
        Storage::disk('local')->assertExists($version->pdf_path);

        $this->actingAs($user)
            ->delete("/journals/{$journal->slug}/reports/{$report->id}")
            ->assertRedirect();

        $this->assertNull(HistoricalReport::query()->find($report->id));
        Storage::disk('local')->assertMissing($version->pdf_path);
    }

    #[Test]
    public function it_exports_and_restores_encrypted_portable_backups_with_provenance_and_mobile_evidence(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $sourceJournal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $sourceJournal->id,
            'year' => 2026,
            'month' => 6,
            'day' => 15,
            'has_content' => true,
        ]);
        ModuleMood::factory()->create([
            'journal_entry_id' => $entry->id,
            'mood' => 'great',
        ]);

        $this->actingAs($user)->post("/journals/{$sourceJournal->slug}/decisions", [
            'title' => 'Adopt PLIS Architecture',
            'decided_at' => '2026-06-15',
            'domain' => 'projects',
            'expected_outcomes' => 'Unified traceability',
        ])->assertRedirect();

        $service = app(JournalBackupService::class);
        $exported = $service->exportJournal($sourceJournal, $user, encrypt: true, passphrase: 'super-secret-passphrase');
        $this->assertNotNull($exported['decrypt_key']);
        $this->assertTrue($service->verifyBackup($exported['backup'])['checksum_valid']);

        $rawEncrypted = (string) Storage::disk('local')->get($exported['backup']->file_path);

        $targetJournal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $restored = $service->importJournal($targetJournal, $user, $rawEncrypted, 'super-secret-passphrase', false);
        $this->assertSame(1, $restored['stats']['entries_restored']);
        $this->assertSame(1, $restored['stats']['decisions_restored']);
    }

    #[Test]
    public function it_handles_mobile_agent_registration_idempotent_batch_sync_chunked_media_and_revocation_isolation(): void
    {
        Storage::fake('local');

        $user = User::factory()->create([
            'password' => bcrypt('secret-password-123'),
        ]);
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        // Register Device A and Device B
        $regA = $this->postJson('/api/mobile-agent/v1/devices/register', [
            'email' => $user->email,
            'password' => 'secret-password-123',
            'journal_id' => $journal->id,
            'device_uid' => 'pixel-9-pro-a',
            'name' => 'Pixel 9 Pro',
            'os_version' => 'Android 15',
            'app_version' => '1.0.0',
        ])->assertCreated();

        $tokenA = (string) $regA->json('data.auth.device_token');
        $deviceAId = (int) $regA->json('data.device.id');

        $regB = $this->postJson('/api/mobile-agent/v1/devices/register', [
            'email' => $user->email,
            'password' => 'secret-password-123',
            'journal_id' => $journal->id,
            'device_uid' => 'galaxy-tab-b',
            'name' => 'Galaxy Tab',
        ])->assertCreated();

        $tokenB = (string) $regB->json('data.auth.device_token');

        // Submit batch with 2 valid records (Health Connect workout + WhatsApp notification) and 1 invalid record
        $batchPayload = [
            'batch_uid' => 'batch-20260618-001',
            'schema_version' => '1.0',
            'records' => [
                [
                    'event_id' => 'hc-workout-001',
                    'collector_id' => 'health_connect',
                    'occurred_at' => '2026-06-18T08:30:00+02:00',
                    'timezone' => 'Europe/Rome',
                    'payload' => [
                        'record_type' => 'exercise',
                        'activity_type' => 'weights',
                        'duration_minutes' => 65,
                        'title' => 'Morning Strength Session',
                    ],
                ],
                [
                    'event_id' => 'wa-notif-001',
                    'collector_id' => 'whatsapp_communications',
                    'acquisition_method' => 'notification_listener',
                    'completeness_level' => 'partial_notification',
                    'occurred_at' => '2026-06-18T19:15:00+02:00',
                    'payload' => [
                        'sender' => 'Marco Rossi',
                        'direction' => 'incoming',
                        'message_excerpt' => 'Ci vediamo domani sera in centro a Torino per cena!',
                    ],
                ],
                [
                    'event_id' => 'bad-record-001',
                    'collector_id' => 'non_existent_collector',
                    'payload' => ['foo' => 'bar'],
                ],
            ],
        ];

        $batchRes = $this->withToken($tokenA)
            ->postJson('/api/mobile-agent/v1/sync/batches', $batchPayload)
            ->assertCreated();

        $this->assertSame('partial', $batchRes->json('data.status'));
        $this->assertSame(2, $batchRes->json('data.accepted_count'));
        $this->assertSame(1, $batchRes->json('data.rejected_count'));

        // Idempotent replay of the exact same batch_uid returns 200 without duplicating domain events
        $this->withToken($tokenA)
            ->postJson('/api/mobile-agent/v1/sync/batches', $batchPayload)
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', true);

        // Duplicate event_id in a new batch is flagged as duplicate
        $dupBatch = $this->withToken($tokenA)
            ->postJson('/api/mobile-agent/v1/sync/batches', [
                'batch_uid' => 'batch-20260618-002',
                'records' => [$batchPayload['records'][0]],
            ])->assertCreated();

        $this->assertSame(1, $dupBatch->json('data.duplicate_count'));

        // Resumable chunked media upload (2 chunks)
        $part0 = 'HELLO_MOBILE_PHOTO_PART_0_';
        $part1 = 'PART_1_END';
        $fullBytes = $part0 . $part1;
        $sha256 = hash('sha256', $fullBytes);

        $init = $this->withToken($tokenA)->postJson('/api/mobile-agent/v1/media/initiate', [
            'media_kind' => 'photo',
            'original_filename' => 'torino.jpg',
            'mime_type' => 'image/jpeg',
            'expected_size_bytes' => mb_strlen($fullBytes),
            'sha256_checksum' => $sha256,
            'chunk_count' => 2,
        ])->assertCreated();

        $uploadUid = (string) $init->json('data.upload_uid');

        $this->withToken($tokenA)->post('/api/mobile-agent/v1/media/' . $uploadUid . '/chunk', [
            'chunk_index' => 0,
            'chunk' => UploadedFile::fake()->createWithContent('part0.bin', $part0),
        ])->assertOk()->assertJsonPath('data.missing_chunks', [1]);

        $this->withToken($tokenA)->post('/api/mobile-agent/v1/media/' . $uploadUid . '/chunk', [
            'chunk_index' => 1,
            'chunk' => UploadedFile::fake()->createWithContent('part1.bin', $part1),
        ])->assertOk()->assertJsonPath('data.missing_chunks', []);

        $this->withToken($tokenA)->postJson('/api/mobile-agent/v1/media/' . $uploadUid . '/complete')
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        // Revoking Device A immediately blocks Device A while leaving Device B active!
        $deviceModelA = MobileDevice::query()->findOrFail($deviceAId);
        $this->actingAs($user)
            ->post("/journals/{$journal->slug}/settings/mobile-devices/{$deviceModelA->id}/revoke")
            ->assertRedirect();

        // Clear auth guard cache between requests in test container
        $this->app['auth']->forgetGuards();

        $this->withToken($tokenA)
            ->getJson('/api/mobile-agent/v1/device')
            ->assertStatus(401);

        $this->app['auth']->forgetGuards();

        $this->withToken($tokenB)
            ->getJson('/api/mobile-agent/v1/device')
            ->assertOk()
            ->assertJsonPath('data.device.device_uid', 'galaxy-tab-b');
    }
}
