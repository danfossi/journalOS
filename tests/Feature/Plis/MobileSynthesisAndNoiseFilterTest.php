<?php

declare(strict_types=1);

namespace Tests\Feature\Plis;

use App\Actions\CreateOrRetrieveJournalEntry;
use App\Actions\LogNotes;
use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\JournalDaySynthesis;
use App\Models\JournalEntity;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\LifeEvent;
use App\Models\MobileEvidenceItem;
use App\Models\User;
use App\Services\MobileAgent\EvidenceNoiseFilter;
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
}
