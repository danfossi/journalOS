<?php

declare(strict_types=1);

namespace Tests\Feature\Plis;

use App\Actions\Intelligence\RecordDataAssertion;
use App\Actions\Intelligence\RecordLifeEvent;
use App\Actions\Intelligence\ResolveEntity;
use App\Actions\Intelligence\ResolveSourceRecord;
use App\Actions\Reports\GenerateHistoricalReport;
use App\Enums\LlmAccessMode;
use App\Models\HistoricalReport;
use App\Models\Journal;
use App\Models\JournalConnector;
use App\Models\JournalEntry;
use App\Models\MobileDevice;
use App\Models\ModuleHealth;
use App\Models\ModuleMeals;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleWork;
use App\Models\User;
use App\Services\Backup\JournalBackupService;
use App\Services\Intelligence\AiProviderManager;
use App\Services\Intelligence\ConnectorManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PlisReleaseVerificationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_renders_all_new_plis_and_settings_ui_pages_including_interactive_zoom_draggable_graph(): void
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

        new RecordLifeEvent(
            journal: $journal,
            eventType: 'trip',
            name: 'Weekend in Torino',
            entry: $entry,
            eventDate: '2026-05-10',
            people: ['Marco'],
            locations: ['Torino'],
        )->execute();

        $graphRes = $this->actingAs($user)
            ->get("/journals/{$journal->slug}/graph")
            ->assertOk();

        $graphRes->assertSee('x-data="knowledgeGraph"', false);
        $graphRes->assertSee('startNodeDrag($event,', false);
        $graphRes->assertSee('zoomBy(', false);
        $graphRes->assertSee('resetNodePositions()', false);
        $graphRes->assertSee('<circle', false);
        $graphRes->assertDontSee('<template x-for="node in nodes"', false);

        $pages = [
            "/journals/{$journal->slug}/decisions",
            "/journals/{$journal->slug}/finance",
            "/journals/{$journal->slug}/media",
            "/journals/{$journal->slug}/intelligence?scenario=habit_or_workout_frequency",
            "/journals/{$journal->slug}/search?q=Torino",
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
            'report_type' => 'decision_history',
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
    public function it_exports_and_restores_encrypted_portable_backups_with_strict_modules_provenance_and_mobile_evidence(): void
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
        // Regression guard for Model::shouldBeStrict() on ModuleHealth, ModuleWork, and ModuleMeals
        ModuleHealth::query()->create([
            'journal_entry_id' => $entry->id,
            'health' => 'good',
            'subjective_fatigue' => 'mild',
            'pain_discomfort' => 'none',
            'reported_symptoms' => ['muscle_soreness'],
        ]);
        ModuleWork::query()->create([
            'journal_entry_id' => $entry->id,
            'worked' => 'yes',
            'work_mode' => 'remote',
            'work_load' => 'medium',
            'focus_minutes' => '180',
            'tasks_completed' => '5',
        ]);
        ModuleMeals::query()->create([
            'journal_entry_id' => $entry->id,
            'meal_type' => 'home_cooked',
            'water_intake_ml' => '2500',
            'total_calories' => '2200',
        ]);

        $sr = new ResolveSourceRecord($sourceJournal, 'manual', 'export-test-src-1', now(), 'Manual test source')->execute();
        $entity = new ResolveEntity($sourceJournal, 'location', 'Monza Circuit', 'manual')->execute();
        new RecordDataAssertion(
            journal: $sourceJournal,
            domain: 'places',
            attributeKey: 'track_day_location',
            value: 'Monza',
            entry: $entry,
            subjectEntity: $entity,
            evidences: [['source' => $sr]],
        )->execute();

        new RecordLifeEvent(
            journal: $sourceJournal,
            eventType: 'motorsport',
            name: 'Monza Track Day',
            entry: $entry,
            eventDate: '2026-06-15',
            sourceRecord: $sr,
        )->execute();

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
        $this->assertSame(1, $restored['stats']['events_restored']);
        $this->assertGreaterThanOrEqual(1, $restored['stats']['source_records_restored']);
        $this->assertGreaterThanOrEqual(1, $restored['stats']['assertions_restored']);

        $restoredEntry = JournalEntry::query()
            ->where('journal_id', $targetJournal->id)
            ->where('year', 2026)
            ->where('month', 6)
            ->where('day', 15)
            ->with(['moduleHealth', 'moduleWork', 'moduleMeals'])
            ->firstOrFail();

        $this->assertSame('good', $restoredEntry->moduleHealth?->health);
        $this->assertSame('mild', $restoredEntry->moduleHealth?->subjective_fatigue);
        $this->assertSame('180', $restoredEntry->moduleWork?->focus_minutes);
        $this->assertSame('2500', $restoredEntry->moduleMeals?->water_intake_ml);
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

        // Verify daily journal page & mobile settings render the synced smartphone evidence visibly
        $this->followingRedirects()
            ->actingAs($user)
            ->get("/journals/{$journal->slug}/entries/2026/6/18")
            ->assertOk()
            ->assertSee('Marco Rossi', false);

        $this->actingAs($user)
            ->get("/journals/{$journal->slug}/settings/mobile-devices")
            ->assertOk()
            ->assertSee('whatsapp_communications', false);

        $this->app['auth']->forgetGuards();

        $this->withToken($tokenA)
            ->postJson('/api/mobile-agent/v1/sync/batches', $batchPayload)
            ->assertOk()
            ->assertJsonPath('data.idempotent_replay', true);

        $dupBatch = $this->withToken($tokenA)
            ->postJson('/api/mobile-agent/v1/sync/batches', [
                'batch_uid' => 'batch-20260618-002',
                'records' => [$batchPayload['records'][0]],
            ])->assertCreated();

        $this->assertSame(1, $dupBatch->json('data.duplicate_count'));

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

        $deviceModelA = MobileDevice::query()->findOrFail($deviceAId);
        $this->actingAs($user)
            ->post("/journals/{$journal->slug}/settings/mobile-devices/{$deviceModelA->id}/revoke")
            ->assertRedirect();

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

    #[Test]
    public function it_exposes_plis_mcp_tools_connectors_simulation_and_enforces_finance_ai_privacy(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'plis-mcp-test-key-123456',
            'local_llm_enabled' => true,
            'local_llm_provider' => 'openai',
            'local_llm_endpoint' => 'https://api.openai.com',
            'local_llm_model' => 'gpt-4o-mini',
            'allow_finance_in_external_ai' => false,
        ]);

        // 1. AiProviderManager must block cloud AI calls carrying financial data when opt-in is false
        $aiRes = new AiProviderManager()->generate(
            journal: $journal,
            systemPrompt: 'Analyze finances',
            userPrompt: 'Net worth breakdown',
            taskType: 'analytical_reasoning',
            containsFinancialData: true,
        );
        $this->assertFalse($aiRes['ok']);
        $this->assertStringContainsString('Blocked by privacy policy', (string) $aiRes['error']);

        // 2. LLM REST /finance endpoint returns 403 until allow_finance_in_external_ai is enabled
        $this->getJson('/llm/plis-mcp-test-key-123456/finance')->assertForbidden();

        // 3. MCP record_decision, record_media, run_life_simulation, and get_knowledge_graph
        $mcpCall = fn(string $tool, array $args = []) => $this->postJson('/llm/plis-mcp-test-key-123456/mcp', [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $args],
        ]);

        $mcpCall('record_decision', [
            'title' => 'Switch to Hybrid Work Schedule',
            'decided_at' => '2026-07-01',
            'domain' => 'career',
            'expected_outcomes' => 'More deep focus hours',
        ])->assertOk()->assertJsonPath('result.isError', false);

        $mcpCall('record_media', [
            'media_type' => 'book',
            'title' => 'Designing Data-Intensive Applications',
            'rating' => 10,
            'interests' => ['distributed-systems'],
        ])->assertOk()->assertJsonPath('result.isError', false);

        $simRes = $mcpCall('run_life_simulation', [
            'scenario_type' => 'habit_or_workout_frequency',
            'parameters' => ['target_days_per_week' => 4],
        ])->assertOk()->assertJsonPath('result.isError', false);
        $this->assertStringContainsString('estimated_outcomes', (string) $simRes->json('result.content.0.text'));

        $mcpCall('get_finance_summary')->assertOk()->assertJsonPath('result.isError', true);
        $journal->update(['allow_finance_in_external_ai' => true]);
        $mcpCall('get_finance_summary')->assertOk()->assertJsonPath('result.isError', false);

        // 4. Modular Connector deduplicated Calendar ICS ingestion
        $connector = JournalConnector::query()->create([
            'journal_id' => $journal->id,
            'provider_key' => 'calendar_ics',
            'name' => 'Calendar Export',
            'status' => 'configured',
        ]);

        $ics = "BEGIN:VCALENDAR\nBEGIN:VEVENT\nUID:evt-999@journalos\nDTSTART:20260705T100000Z\nSUMMARY:Architecture Review\nLOCATION:Torino\nEND:VEVENT\nEND:VCALENDAR";
        $manager = new ConnectorManager();
        $firstSync = $manager->ingestPayload($journal, $connector, $ics);
        $secondSync = $manager->ingestPayload($journal, $connector, $ics);

        $this->assertSame(1, $firstSync->items_created);
        $this->assertSame(0, $secondSync->items_created);
        $this->assertSame(1, $secondSync->items_skipped_duplicate);
    }
}
