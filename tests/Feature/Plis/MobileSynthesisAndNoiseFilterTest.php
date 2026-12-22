<?php

declare(strict_types=1);

namespace Tests\Feature\Plis;

use App\Actions\CreateOrRetrieveJournalEntry;
use App\Actions\LogNotes;
use App\Enums\LlmAccessMode;
use App\Models\HealthMetric;
use App\Models\Journal;
use App\Models\JournalDaySynthesis;
use App\Models\JournalEntity;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\LifeEvent;
use App\Models\MediaItem;
use App\Models\MobileDevice;
use App\Models\MobileEvidenceItem;
use App\Models\User;
use App\Services\MobileAgent\DailyLifeSynthesizer;
use App\Services\MobileAgent\EvidenceNoiseFilter;
use App\Services\MobileAgent\MobileCollectorRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MobileSynthesisAndNoiseFilterTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_discards_otp_carrier_spam_and_short_unknown_calls_on_ingest_and_retroactively_purges_noise(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $reg = $this->postJson('/api/mobile-agent/v1/devices/register', [
            'email' => $user->email,
            'password' => 'password',
            'journal_id' => $journal->id,
            'device_uid' => 'xiaomi-noise-test',
            'name' => 'Xiaomi Test',
        ])->assertCreated();

        $token = (string) $reg->json('data.auth.device_token');

        $batchRes = $this->withToken($token)->postJson('/api/mobile-agent/v1/sync/batches', [
            'batch_uid' => 'noise-batch-001',
            'schema_version' => '1.0',
            'records' => [
                [
                    'event_id' => 'sms-otp-1',
                    'collector_id' => 'sms_messages',
                    'occurred_at' => '2026-06-19T10:00:00+02:00',
                    'payload' => [
                        'contact_name' => 'Nexi',
                        'direction' => 'incoming',
                        'message_excerpt' => 'Il tuo codice OTP di verifica e 839201.',
                    ],
                ],
                [
                    'event_id' => 'sms-promo-1',
                    'collector_id' => 'sms_messages',
                    'occurred_at' => '2026-06-19T11:00:00+02:00',
                    'payload' => [
                        'contact_name' => 'Vodafone',
                        'direction' => 'incoming',
                        'message_excerpt' => 'Hai ancora 10 Giga residui prima del rinnovo della tua offerta.',
                    ],
                ],
                [
                    'event_id' => 'call-spam-1',
                    'collector_id' => 'call_logs',
                    'occurred_at' => '2026-06-19T12:00:00+02:00',
                    'payload' => [
                        'contact_name' => '+390299887766',
                        'direction' => 'missed',
                        'duration_seconds' => 2,
                    ],
                ],
                [
                    'event_id' => 'wa-real-1',
                    'collector_id' => 'whatsapp_communications',
                    'acquisition_method' => 'notification_listener',
                    'completeness_level' => 'partial_notification',
                    'occurred_at' => '2026-06-19T19:00:00+02:00',
                    'payload' => [
                        'sender' => 'Marco Rossi',
                        'direction' => 'incoming',
                        'message_excerpt' => 'Ci vediamo stasera per la cena a Torino!',
                    ],
                ],
            ],
        ])->assertCreated();

        $this->assertSame('processed', $batchRes->json('data.status'));
        $this->assertSame(1, MobileEvidenceItem::query()->where('journal_id', $journal->id)->count());
        $this->assertSame(['wa-real-1'], MobileEvidenceItem::query()->where('journal_id', $journal->id)->pluck('event_id')->all());
        $this->assertNull(JournalPerson::query()->where('journal_id', $journal->id)->where('name', '+390299887766')->first());
        $this->assertNull(JournalPerson::query()->where('journal_id', $journal->id)->where('name', 'Nexi')->first());
        $this->assertNotNull(JournalPerson::query()->where('journal_id', $journal->id)->where('name', 'Marco Rossi')->first());

        // Seed a legacy bogus raw-phone person & verify retroactive cleanup removes it
        JournalPerson::query()->create([
            'journal_id' => $journal->id,
            'name' => '+39348000000',
            'normalized_name' => '+39348000000',
        ]);
        JournalEntity::query()->create([
            'journal_id' => $journal->id,
            'entity_type' => 'person',
            'canonical_name' => '+39348000000',
            'normalized_name' => '+39348000000',
        ]);

        $purged = EvidenceNoiseFilter::purgeExistingNoise($journal);
        $this->assertSame(1, $purged['purged_people']);
        $this->assertNull(JournalPerson::query()->where('journal_id', $journal->id)->where('name', '+39348000000')->first());
    }

    #[Test]
    public function it_supports_mcp_pending_raw_evidence_and_review_inbox_approval_without_overwriting_manual_notes(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'synth-review-key-123456',
            'can_edit_past' => true,
            'mobile_synthesis_mode' => 'review_required',
        ]);

        $entry = new CreateOrRetrieveJournalEntry(
            user: $user,
            journal: $journal,
            day: 20,
            month: 6,
            year: 2026,
        )->execute();

        new LogNotes(
            user: $user,
            entry: $entry,
            notes: 'Nota scritta a mano da me.',
        )->execute();

        $reg = $this->postJson('/api/mobile-agent/v1/devices/register', [
            'email' => $user->email,
            'password' => 'password',
            'journal_id' => $journal->id,
            'device_uid' => 'xiaomi-synth-test',
            'name' => 'Xiaomi Synth',
        ])->assertCreated();

        $token = (string) $reg->json('data.auth.device_token');

        $this->withToken($token)->postJson('/api/mobile-agent/v1/sync/batches', [
            'batch_uid' => 'synth-batch-001',
            'schema_version' => '1.0',
            'records' => [
                [
                    'event_id' => 'cal-dinner-1',
                    'collector_id' => 'calendar_events',
                    'occurred_at' => '2026-06-20T20:30:00+02:00',
                    'payload' => [
                        'title' => 'Cena con Marco',
                        'location' => 'Torino Centro',
                        'duration_minutes' => 120,
                    ],
                ],
                [
                    'event_id' => 'wa-post-midnight-1',
                    'collector_id' => 'whatsapp_communications',
                    'occurred_at' => '2026-06-21T01:15:00+00:00',
                    'payload' => [
                        'sender' => 'Marco Rossi',
                        'direction' => 'incoming',
                        'message_excerpt' => 'Gran bella serata grazie!',
                    ],
                ],
            ],
        ])->assertCreated();

        $mcpCall = fn(string $tool, array $args = []) => $this->postJson('/llm/synth-review-key-123456/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $args],
        ]);

        // Post-midnight 01:15 belongs to logical day 2026-06-20
        $dossierRes = $mcpCall('get_pending_raw_evidence', ['date' => '2026-06-20'])
            ->assertOk()
            ->assertJsonPath('result.isError', false);
        $dossierJson = json_decode((string) $dossierRes->json('result.content.0.text'), true);
        $this->assertSame(2, $dossierJson['dossier']['total_signals']);

        // Submit synthesis in review_required mode -> must stay pending_review & NOT touch manual notes
        $submitRes = $mcpCall('submit_day_synthesis', [
            'date' => '2026-06-20',
            'notes' => 'Serata piacevole a Torino Centro a cena con Marco Rossi.',
            'modules' => [
                'people_tags' => [
                    'people' => ['Marco Rossi'],
                    'tags' => ['cena-amici', 'torino'],
                ],
            ],
            'events' => [
                [
                    'event_type' => 'dinner',
                    'name' => 'Cena con Marco Rossi',
                    'locations' => ['Torino Centro'],
                    'people' => ['Marco Rossi'],
                ],
            ],
            'confidence' => 0.91,
        ])->assertOk()->assertJsonPath('result.isError', false);

        $synthData = json_decode((string) $submitRes->json('result.content.0.text'), true);
        $synthesisId = (int) $synthData['synthesis']['id'];
        $synthesis = JournalDaySynthesis::query()->findOrFail($synthesisId);
        $this->assertSame(JournalDaySynthesis::STATUS_PENDING_REVIEW, $synthesis->status);

        $entry->refresh();
        $this->assertStringContainsString('Nota scritta a mano da me.', (string) $entry->richTextNotes?->body);
        $this->assertStringNotContainsString('Serata piacevole', (string) $entry->richTextNotes?->body);

        $this->app['auth']->forgetGuards();

        // Approve through Review Inbox web endpoint
        $this->actingAs($user)
            ->post("/journals/{$journal->slug}/syntheses/{$synthesis->id}/approve", [
                'notes' => 'Serata piacevole a Torino Centro a cena con Marco Rossi.',
            ])
            ->assertRedirect();

        $synthesis->refresh();
        $this->assertSame(JournalDaySynthesis::STATUS_APPROVED, $synthesis->status);

        $entry->refresh();
        $entryBody = (string) $entry->richTextNotes?->body;
        $this->assertStringContainsString('Nota scritta a mano da me.', $entryBody);
        $this->assertStringContainsString('Serata piacevole a Torino Centro a cena con Marco Rossi.', $entryBody);
        $this->assertTrue(LifeEvent::query()->where('journal_id', $journal->id)->where('name', 'Cena con Marco Rossi')->exists());
        $this->assertSame(0, MobileEvidenceItem::query()->where('journal_id', $journal->id)->whereNull('synthesized_at')->count());

        // Review Inbox page renders cleanly
        $this->actingAs($user)
            ->get("/journals/{$journal->slug}/syntheses")
            ->assertOk();
    }

    #[Test]
    public function it_auto_applies_external_synthesis_immediately_when_journal_mode_is_auto_apply(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'synth-auto-key-123456',
            'can_edit_past' => true,
            'mobile_synthesis_mode' => 'auto_apply',
        ]);

        $res = $this->postJson('/llm/synth-auto-key-123456/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'submit_day_synthesis',
                'arguments' => [
                    'date' => '2026-06-22',
                    'notes' => 'Giornata produttiva di lavoro da remoto.',
                    'modules' => [
                        'work' => ['worked' => 'yes', 'work_mode' => 'remote'],
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('result.isError', false);

        $data = json_decode((string) $res->json('result.content.0.text'), true);
        $this->assertSame(JournalDaySynthesis::STATUS_AUTO_APPLIED, $data['synthesis']['status']);

        $entry = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->where('year', 2026)
            ->where('month', 6)
            ->where('day', 22)
            ->first();

        $this->assertNotNull($entry);
        $this->assertStringContainsString('Giornata produttiva di lavoro da remoto.', (string) $entry->richTextNotes?->body);
        $this->assertSame('remote', $entry->moduleWork?->work_mode);
    }

    #[Test]
    public function it_registers_16_collectors_accepts_new_ones_on_legacy_devices_and_auto_projects_zero_touch_modules(): void
    {
        $this->assertCount(16, MobileCollectorRegistry::all());

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $reg = $this->postJson('/api/mobile-agent/v1/devices/register', [
            'email' => $user->email,
            'password' => 'password',
            'journal_id' => $journal->id,
            'device_uid' => 'xiaomi-16-collectors',
            'name' => 'Xiaomi 12T',
        ])->assertCreated();

        $token = (string) $reg->json('data.auth.device_token');
        $device = MobileDevice::query()->where('device_uid', 'xiaomi-16-collectors')->firstOrFail();

        // Simulate legacy paired device that only had the original 11 collectors in its JSON config
        $device->update([
            'configured_collectors' => [
                'sms_messages' => ['enabled' => true],
                'call_logs' => ['enabled' => true],
            ],
        ]);
        $this->assertTrue($device->fresh()->isCollectorEnabled('steps_and_pedometer'));
        $this->assertTrue($device->fresh()->isCollectorEnabled('device_routine'));
        $this->assertTrue($device->fresh()->isCollectorEnabled('weather_context'));

        $batchRes = $this->withToken($token)->postJson('/api/mobile-agent/v1/sync/batches', [
            'batch_uid' => 'zero-touch-batch-001',
            'schema_version' => '1.0',
            'records' => [
                [
                    'event_id' => 'steps-2026-12-20',
                    'collector_id' => 'steps_and_pedometer',
                    'occurred_at' => '2026-12-20T22:00:00+01:00',
                    'payload' => [
                        'logical_date' => '2026-12-20',
                        'steps' => 11250,
                        'distance_km' => 8.57,
                        'active_minutes' => 112,
                        'calories_kcal' => 450,
                        'source' => 'hardware_step_counter',
                    ],
                ],
                [
                    'event_id' => 'routine-2026-12-20',
                    'collector_id' => 'device_routine',
                    'occurred_at' => '2026-12-20T23:50:00+01:00',
                    'payload' => [
                        'logical_date' => '2026-12-20',
                        'wake_up_time' => '07:25',
                        'bedtime' => '23:40',
                        'unlock_count' => 48,
                        'day_type_hint' => 'weekend',
                    ],
                ],
                [
                    'event_id' => 'wx-2026-12-20',
                    'collector_id' => 'weather_context',
                    'occurred_at' => '2026-12-20T12:00:00+01:00',
                    'payload' => [
                        'logical_date' => '2026-12-20',
                        'city' => 'Torino',
                        'condition' => 'sunny',
                        'temperature_range' => 'cold',
                        'precipitation' => 'none',
                        'daylight' => 'very_short',
                    ],
                ],
                [
                    'event_id' => 'bt-2026-12-20',
                    'collector_id' => 'wifi_and_bluetooth_context',
                    'occurred_at' => '2026-12-20T18:10:00+01:00',
                    'payload' => [
                        'transport' => 'cellular',
                        'in_car_bluetooth' => true,
                        'connected_bt_names' => ['Android Auto'],
                    ],
                ],
                [
                    'event_id' => 'media-2026-12-20',
                    'collector_id' => 'media_playback_notifications',
                    'occurred_at' => '2026-12-20T18:15:00+01:00',
                    'payload' => [
                        'title' => 'Bohemian Rhapsody',
                        'creator' => 'Queen',
                        'media_type' => 'music',
                        'app_name' => 'com.spotify.music',
                    ],
                ],
            ],
        ])->assertCreated();

        $this->assertSame('processed', $batchRes->json('data.status'));
        $this->assertSame(5, $batchRes->json('data.accepted_count'));

        $entry = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->where('year', 2026)
            ->where('month', 12)
            ->where('day', 20)
            ->firstOrFail();

        $this->assertSame('yes', $entry->modulePhysicalActivity?->has_done_physical_activity);
        $this->assertContains('walking', $entry->modulePhysicalActivity?->resolvedActivityTypes() ?? []);
        $this->assertSame('07:25', $entry->moduleSleep?->wake_up_time);
        $this->assertSame('23:40', $entry->moduleSleep?->bedtime);
        $this->assertSame('weekend', $entry->moduleDayType?->day_type);
        $this->assertSame('sunny', $entry->moduleWeather?->condition);
        $this->assertSame('cold', $entry->moduleWeather?->temperature_range);
        $this->assertSame('yes', $entry->moduleTravel?->has_traveled_today);
        $this->assertContains('car', $entry->moduleTravel?->travel_mode ?? []);
        $this->assertTrue(HealthMetric::query()->where('journal_id', $journal->id)->where('metric_type', 'steps')->where('value', 11250)->exists());
        $this->assertTrue(MediaItem::query()->where('journal_id', $journal->id)->where('title', 'Bohemian Rhapsody')->exists());
    }

    #[Test]
    public function it_clears_unsynthesized_days_after_cross_source_synthesis_and_approval_even_on_past_locked_journals(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'can_edit_past' => false,
            'local_llm_enabled' => false,
            'mobile_synthesis_mode' => 'review_required',
        ]);

        $reg = $this->postJson('/api/mobile-agent/v1/devices/register', [
            'email' => $user->email,
            'password' => 'password',
            'journal_id' => $journal->id,
            'device_uid' => 'xiaomi-cross-source',
            'name' => 'Xiaomi Cross',
        ])->assertCreated();

        $token = (string) $reg->json('data.auth.device_token');

        $this->withToken($token)->postJson('/api/mobile-agent/v1/sync/batches', [
            'batch_uid' => 'cross-source-batch-001',
            'schema_version' => '1.0',
            'records' => [
                [
                    'event_id' => 'wa-past-1',
                    'collector_id' => 'whatsapp_communications',
                    'occurred_at' => '2026-11-10T10:15:00+01:00',
                    'payload' => [
                        'sender' => 'Marco Rossi',
                        'direction' => 'incoming',
                        'message_excerpt' => 'Oggi ho sistemato il server Docker in smart working e stasera pizza insieme!',
                    ],
                ],
                [
                    'event_id' => 'call-past-1',
                    'collector_id' => 'call_logs',
                    'occurred_at' => '2026-11-10T14:00:00+01:00',
                    'payload' => [
                        'contact_name' => 'Marco Rossi',
                        'direction' => 'outgoing',
                        'duration_seconds' => 420,
                    ],
                ],
                [
                    'event_id' => 'steps-past-1',
                    'collector_id' => 'steps_and_pedometer',
                    'occurred_at' => '2026-11-10T22:30:00+01:00',
                    'payload' => [
                        'logical_date' => '2026-11-10',
                        'steps' => 9800,
                        'distance_km' => 7.47,
                    ],
                ],
            ],
        ])->assertCreated();

        $synthesizer = app(DailyLifeSynthesizer::class);
        $this->assertCount(1, $synthesizer->pendingDates($journal));

        $draft = $synthesizer->synthesizeDate($journal, '2026-11-10');
        $this->assertSame('cross_source_intelligence', $draft->source_engine);
        $this->assertSame(JournalDaySynthesis::STATUS_PENDING_REVIEW, $draft->status);
        $this->assertStringContainsString('9.800 passi', (string) $draft->proposed_notes);
        $this->assertStringContainsString('Marco Rossi', (string) $draft->proposed_notes);
        $this->assertArrayHasKey('people_tags', $draft->proposed_modules ?? []);
        $this->assertContains('homelab', $draft->proposed_modules['people_tags']['tags'] ?? []);
        $this->assertContains('cena-fuori', $draft->proposed_modules['people_tags']['tags'] ?? []);

        // Date with active pending draft no longer clutters Unsynthesized list
        $this->assertCount(0, $synthesizer->pendingDates($journal));

        // Approve all via web endpoint (must succeed even though can_edit_past === false and date is >7d old!)
        $this->app['auth']->forgetGuards();
        $this->actingAs($user)
            ->post("/journals/{$journal->slug}/syntheses/approve-all")
            ->assertRedirect();

        $this->assertSame(0, MobileEvidenceItem::query()->where('journal_id', $journal->id)->whereNull('synthesized_at')->count());
        $this->assertSame([], $synthesizer->pendingDates($journal));

        $entry = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->where('year', 2026)
            ->where('month', 11)
            ->where('day', 10)
            ->firstOrFail();

        $this->assertStringContainsString('Marco Rossi', (string) $entry->richTextNotes?->body);
        $this->assertTrue($entry->tags()->where('name', 'homelab')->exists());
        $this->assertTrue($entry->people()->where('name', 'Marco Rossi')->exists());
    }

    #[Test]
    public function it_issues_single_use_mobile_sso_web_session_and_rejects_replay(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $reg = $this->postJson('/api/mobile-agent/v1/devices/register', [
            'email' => $user->email,
            'password' => 'password',
            'journal_id' => $journal->id,
            'device_uid' => 'xiaomi-sso-test',
            'name' => 'Xiaomi SSO',
        ])->assertCreated();

        $token = (string) $reg->json('data.auth.device_token');

        $ssoRes = $this->withToken($token)->postJson('/api/mobile-agent/v1/auth/web-session', [
            'section' => 'syntheses',
        ])->assertOk();

        $loginUrl = (string) $ssoRes->json('data.login_url');
        $this->assertNotEmpty($loginUrl);
        $this->assertStringContainsString('/mobile-agent/sso/', $loginUrl);
        $this->assertArrayHasKey('timeline', $ssoRes->json('data.sections'));

        $this->app['auth']->forgetGuards();

        // First use authenticates & redirects to requested section
        $this->get($loginUrl)
            ->assertRedirect(route('journal.syntheses.index', ['slug' => $journal->slug]));
        $this->assertAuthenticatedAs($user, 'web');

        // Second use (replay) must be rejected with 403
        $this->get($loginUrl)->assertForbidden();
    }
}
