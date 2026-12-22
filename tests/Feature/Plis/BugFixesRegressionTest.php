<?php

declare(strict_types=1);

namespace Tests\Feature\Plis;

use App\Actions\CreateOrRetrieveJournalEntry;
use App\Models\HealthMetric;
use App\Models\Journal;
use App\Models\JournalDaySynthesis;
use App\Models\JournalEntry;
use App\Models\MobileDevice;
use App\Models\MobileEvidenceItem;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSleep;
use App\Models\User;
use App\Services\MobileAgent\CrossSourceDayAnalyzer;
use App\Services\MobileAgent\EvidenceNoiseFilter;
use App\Services\MobileAgent\MobileEvidenceProcessor;
use App\Services\Tracking\GoalSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class BugFixesRegressionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function approve_all_works_without_lazy_loading_violation_and_discards_future_drafts(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'name' => 'Regression Journal',
        ]);

        $todayStr = now()->toDateString();
        $futureStr = now()->addDays(3)->toDateString();

        $todayDraft = JournalDaySynthesis::query()->create([
            'journal_id' => $journal->id,
            'synthesis_date' => $todayStr,
            'status' => JournalDaySynthesis::STATUS_PENDING_REVIEW,
            'source_engine' => 'cross_source_intelligence',
            'proposed_notes' => 'Giornata di test in ufficio.',
            'proposed_modules' => [
                'work' => ['worked' => 'yes', 'work_mode' => 'on-site'],
            ],
            'proposed_events' => [],
            'proposed_decisions' => [],
            'proposed_media' => [],
            'proposed_assertions' => [],
            'evidence_ids' => [],
            'confidence' => 0.85,
        ]);

        $futureDraft = JournalDaySynthesis::query()->create([
            'journal_id' => $journal->id,
            'synthesis_date' => $futureStr,
            'status' => JournalDaySynthesis::STATUS_PENDING_REVIEW,
            'source_engine' => 'cross_source_intelligence',
            'proposed_notes' => 'Futuro non vissuto.',
            'proposed_modules' => [],
            'proposed_events' => [],
            'proposed_decisions' => [],
            'proposed_media' => [],
            'proposed_assertions' => [],
            'evidence_ids' => [],
            'confidence' => 0.5,
        ]);

        $this->actingAs($user)
            ->post(route('journal.syntheses.approve-all', ['slug' => $journal->slug]))
            ->assertRedirect();

        $this->assertSame(JournalDaySynthesis::STATUS_APPROVED, $todayDraft->fresh()?->status);
        $this->assertSame(JournalDaySynthesis::STATUS_REJECTED, $futureDraft->fresh()?->status);

        $futureDate = now()->addDays(3);
        $this->assertNull(
            JournalEntry::query()
                ->where('journal_id', $journal->id)
                ->where('year', $futureDate->year)
                ->where('month', $futureDate->month)
                ->where('day', $futureDate->day)
                ->first(),
        );
    }

    #[Test]
    public function cross_source_analyzer_avoids_remoto_pista_false_positives_detects_onsite_gps_and_ignores_sparse_sleep(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        // Tuesday 2026-12-22
        $dossier = [
            'date' => '2026-12-22',
            'by_collector' => [
                'whatsapp_communications' => 2,
                'gps_location' => 1,
                'call_logs' => 1,
            ],
            'known_people_in_journal' => ['Emiliano Cosentino'],
            'signals' => [
                [
                    'collector_id' => 'gps_location',
                    'occurred_at' => '2026-12-22T09:37:56+01:00',
                    'payload' => [
                        'latitude' => 44.9635751,
                        'longitude' => 7.6682012,
                        'place_name' => 'La Loggia, Strada Nizza',
                        'distance_km' => 0.2,
                    ],
                ],
                [
                    'collector_id' => 'whatsapp_communications',
                    'occurred_at' => '2026-12-22T10:07:39+01:00',
                    'payload' => [
                        'sender' => 'Emiliano Cosentino',
                        'contact_name' => 'Emiliano Cosentino',
                        'message_excerpt' => 'Ciao Dennis mi mandi il link del programma di remote sul PC remoto?',
                    ],
                ],
                [
                    'collector_id' => 'whatsapp_communications',
                    'occurred_at' => '2026-12-22T10:08:27+01:00',
                    'payload' => [
                        'sender' => 'Tu',
                        'contact_name' => 'Tu',
                        'message_excerpt' => 'meshcentral.itfor.it',
                    ],
                ],
                [
                    'collector_id' => 'call_logs',
                    'occurred_at' => '2026-12-22T20:03:00+01:00',
                    'payload' => [
                        'contact_name' => 'Emiliano Cosentino',
                        'duration_seconds' => 60,
                    ],
                ],
            ],
        ];

        $result = new CrossSourceDayAnalyzer()->analyze($journal, $dossier);
        $mods = $result['modules'];
        $tags = $mods['people_tags']['tags'] ?? [];
        $people = $mods['people_tags']['people'] ?? [];

        $this->assertSame('on-site', $mods['work']['work_mode'] ?? null);
        $this->assertNotContains('pista', $tags);
        $this->assertNotContains('smart-working', $tags);
        $this->assertNotContains('motorsport', $mods['hobbies']['hobby_types'] ?? []);
        $this->assertNotContains('Tu', $people);
        $this->assertArrayNotHasKey('sleep', $mods);
        $this->assertTrue(EvidenceNoiseFilter::isUnresolvedPhoneOrGenericName('Tu'));
    }

    #[Test]
    public function mobile_evidence_processor_does_not_create_future_journal_entries(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);
        $device = MobileDevice::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'device_uid' => 'future-guard-dev',
            'name' => 'Test Phone',
            'status' => 'active',
            'registered_at' => now(),
        ]);

        $future = now()->addDays(2);
        $res = new MobileEvidenceProcessor()->ingestSingle($journal, $device, [
            'event_id' => 'cal:future:1',
            'collector_id' => 'calendar_events',
            'occurred_at' => $future->toIso8601String(),
            'payload' => [
                'title' => 'Future appointment',
                'duration_minutes' => 30,
            ],
        ]);

        $this->assertSame('accepted', $res['status']);
        $this->assertNull($res['evidence']?->journal_entry_id);
        $this->assertNull(
            JournalEntry::query()
                ->where('journal_id', $journal->id)
                ->where('year', $future->year)
                ->where('month', $future->month)
                ->where('day', $future->day)
                ->first(),
        );
    }

    #[Test]
    public function goal_sync_service_bootstraps_and_syncs_linked_goals_from_real_journal_data(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $entry = new CreateOrRetrieveJournalEntry(
            user: $user,
            journal: $journal,
            day: (int) now()->day,
            month: (int) now()->month,
            year: (int) now()->year,
        )->execute();

        $entry->update(['has_content' => true]);
        ModulePhysicalActivity::query()->create([
            'journal_entry_id' => $entry->id,
            'has_done_physical_activity' => 'yes',
            'activity_types' => ['weights'],
        ]);
        ModuleSleep::query()->create([
            'journal_entry_id' => $entry->id,
            'bedtime' => '23:30',
            'wake_up_time' => '07:00',
            'sleep_duration_in_minutes' => '450',
        ]);
        HealthMetric::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry->id,
            'metric_type' => 'walking_distance',
            'value' => 6.5,
            'unit' => 'km',
            'measured_at' => now(),
            'measurement_kind' => 'measured',
            'inference_level' => 'observed',
            'confidence' => 0.95,
        ]);

        $created = new GoalSyncService()->bootstrapSuggestedGoals($journal);
        $this->assertGreaterThanOrEqual(4, $created);

        $stepsGoal = $journal->goals()->where('linked_module', 'steps')->first();
        $this->assertNotNull($stepsGoal);
        $this->assertSame(6.5, $stepsGoal->current_value);

        $paGoal = $journal->goals()->where('linked_module', 'physical_activity')->first();
        $this->assertNotNull($paGoal);
        $this->assertSame(1.0, $paGoal->current_value);
    }
}
