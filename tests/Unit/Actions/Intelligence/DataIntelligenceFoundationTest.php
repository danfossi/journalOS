<?php

declare(strict_types=1);

namespace Tests\Unit\Actions\Intelligence;

use App\Actions\Intelligence\CorrectDataAssertion;
use App\Actions\Intelligence\InvalidateSourceRecord;
use App\Actions\Intelligence\MergeEntities;
use App\Actions\Intelligence\MergeLifeEvents;
use App\Actions\Intelligence\RecordDataAssertion;
use App\Actions\Intelligence\RecordLifeEvent;
use App\Actions\Intelligence\ResolveEntity;
use App\Actions\Intelligence\ResolveSourceRecord;
use App\Actions\Intelligence\StoreJournalAttachment;
use App\Enums\EntityType;
use App\Enums\EventStatus;
use App\Enums\InferenceLevel;
use App\Enums\MissingDataState;
use App\Enums\TemporalPrecision;
use App\Enums\VerificationStatus;
use App\Models\Journal;
use App\Models\LifeEvent;
use App\Models\LifeEventRelation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DataIntelligenceFoundationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_tracks_provenance_conflicts_bitemporal_revisions_and_source_invalidation(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $src1 = new ResolveSourceRecord($journal, 'whatsapp', 'wa-msg-101', '2026-04-10 19:00:00', 'Chat', 'Peso 78.5 kg stamattina')->execute();
        $src2 = new ResolveSourceRecord($journal, 'wearable', 'scale-2026-04-10', '2026-04-10 08:00:00', 'Smart Scale', '78.2 kg')->execute();

        $a1 = new RecordDataAssertion(
            journal: $journal,
            domain: 'health',
            attributeKey: 'body_weight_kg',
            value: 78.5,
            unit: 'kg',
            missingState: MissingDataState::Present,
            inferenceLevel: InferenceLevel::Extracted,
            confidence: 0.85,
            evidences: [['source' => $src1]],
        )->execute();

        // Conflicting value from second source preserves BOTH assertions under conflict_group_key
        $a2 = new RecordDataAssertion(
            journal: $journal,
            domain: 'health',
            attributeKey: 'body_weight_kg',
            value: 78.2,
            unit: 'kg',
            missingState: MissingDataState::Present,
            inferenceLevel: InferenceLevel::Observed,
            confidence: 0.99,
            evidences: [['source' => $src2]],
        )->execute();

        $a1->refresh();
        $this->assertNotNull($a1->conflict_group_key);
        $this->assertSame($a1->conflict_group_key, $a2->conflict_group_key);

        // Bitemporal correction preserves revision snapshot
        $corrected = new CorrectDataAssertion(
            assertion: $a2,
            actor: $user,
            newValue: 78.1,
            updateValue: true,
            verificationStatus: VerificationStatus::Verified,
            reason: 'Calibrated scale reading',
        )->execute();

        $this->assertSame('78.1', $corrected->value_text);
        $this->assertSame(VerificationStatus::Verified, $corrected->verification_status);
        $this->assertSame(2, $corrected->version);
        $this->assertCount(1, $corrected->revisions);
        $this->assertSame('78.2', $corrected->revisions->first()?->previous_state['value_text']);

        // Source invalidation cascades to assertion whose ONLY source was src1, while leaving a2 intact
        $invalidation = new InvalidateSourceRecord($src1, $user, 'Deleted chat message')->execute();
        $this->assertSame(1, $invalidation['invalidated_assertions']);
        $a1->refresh();
        $a2->refresh();
        $this->assertNotNull($a1->invalidated_at);
        $this->assertNull($a2->invalidated_at);
    }

    #[Test]
    public function it_fuses_multi_source_events_flags_ambiguous_duplicates_preserves_conflicts_and_supports_reversible_merges(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $waSource = new ResolveSourceRecord($journal, 'whatsapp', 'wa-dinner-1', '2026-05-12 18:00:00', null, 'Ci vediamo alle 20 da Luigi con Marco')->execute();
        $calSource = new ResolveSourceRecord($journal, 'calendar', 'cal-dinner-1', '2026-05-12 10:00:00', null, 'Dinner with Marco at Da Luigi')->execute();
        $photoSource = new ResolveSourceRecord($journal, 'photo', 'IMG_20260512_2030.jpg', '2026-05-12 20:30:00', null, 'Dinner photo')->execute();

        // 1. WhatsApp mentions dinner (planned)
        $r1 = new RecordLifeEvent(
            journal: $journal,
            eventType: 'dinner',
            name: 'Dinner at Da Luigi with Marco',
            eventDate: '2026-05-12',
            temporalPrecision: TemporalPrecision::Hour,
            status: EventStatus::Planned,
            inferenceLevel: InferenceLevel::Extracted,
            confidence: 0.80,
            sourceRecord: $waSource,
            people: ['Marco'],
            locations: ['Da Luigi'],
        )->execute();
        $this->assertSame('created', $r1['resolution']);

        // 2. Calendar + Photo confirm same dinner → auto-fused into ONE canonical event with 3 sources!
        $r2 = new RecordLifeEvent(
            journal: $journal,
            eventType: 'dinner',
            name: 'Dinner at Da Luigi with Marco',
            eventDate: '2026-05-12',
            status: EventStatus::Actual,
            inferenceLevel: InferenceLevel::Observed,
            confidence: 0.95,
            sourceRecord: $calSource,
            people: ['Marco'],
            locations: ['Da Luigi'],
        )->execute();
        $this->assertSame('fused', $r2['resolution']);
        $this->assertSame($r1['event']->id, $r2['event']->id);

        $r3 = new RecordLifeEvent(
            journal: $journal,
            eventType: 'dinner',
            name: 'Dinner at Da Luigi with Marco',
            eventDate: '2026-05-12',
            status: EventStatus::Actual,
            inferenceLevel: InferenceLevel::Observed,
            confidence: 0.98,
            sourceRecord: $photoSource,
            people: ['Marco'],
            locations: ['Da Luigi'],
        )->execute();
        $this->assertSame('fused', $r3['resolution']);
        $this->assertCount(3, $r3['event']->eventSources);
        $this->assertSame(EventStatus::Actual, $r3['event']->status);

        // 3. Ambiguous dinner next day → NEVER irreversibly merged; flagged as duplicate_candidate!
        $r4 = new RecordLifeEvent(
            journal: $journal,
            eventType: 'dinner',
            name: 'Evening meal with Marco',
            eventDate: '2026-05-13',
            status: EventStatus::Reported,
            inferenceLevel: InferenceLevel::Inferred,
            confidence: 0.55,
            people: ['Marco'],
        )->execute();
        $this->assertSame('duplicate_flagged', $r4['resolution']);
        $this->assertNotSame($r1['event']->id, $r4['event']->id);
        $this->assertTrue(
            LifeEventRelation::query()
                ->where('source_event_id', $r4['event']->id)
                ->where('target_event_id', $r1['event']->id)
                ->where('relation_type', 'duplicate_candidate')
                ->exists(),
        );

        // 4. Manual reversible merge + unmerge
        $merged = new MergeLifeEvents($r4['event'], $r1['event'], $user, 'Confirmed same dinner')->execute();
        $r4['event']->refresh();
        $this->assertSame($merged->id, $r4['event']->merged_into_event_id);

        $unmerged = MergeLifeEvents::revert($r4['event'], $user);
        $this->assertNull($unmerged->merged_into_event_id);

        // 5. Conflicting status (actual vs cancelled) preserved with conflicts_with relation
        $cancelSrc = new ResolveSourceRecord($journal, 'sms', 'sms-cancel-1', '2026-05-12 19:30:00', null, 'Cena saltata')->execute();
        $r5 = new RecordLifeEvent(
            journal: $journal,
            eventType: 'dinner',
            name: 'Dinner at Da Luigi with Marco',
            eventDate: '2026-05-12',
            status: EventStatus::Cancelled,
            sourceRecord: $cancelSrc,
            people: ['Marco'],
            locations: ['Da Luigi'],
        )->execute();
        $this->assertSame('conflict_recorded', $r5['resolution']);
        $this->assertSame(2, LifeEvent::query()->where('journal_id', $journal->id)->whereNotNull('conflict_group_key')->count());
    }

    #[Test]
    public function it_resolves_canonical_entities_aliases_reversible_merges_and_private_attachments(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $e1 = new ResolveEntity($journal, EntityType::Person, 'Marco Rossi', 'whatsapp', '+39333111222', ['Marco R.'])->execute();
        $e2 = new ResolveEntity($journal, EntityType::Person, 'Marc', 'sms')->execute();

        // Resolving via alias returns e1
        $resolved = new ResolveEntity($journal, EntityType::Person, 'marco r.')->execute();
        $this->assertSame($e1->id, $resolved->id);

        // Reversible entity merge
        $merge = new MergeEntities($e2, $e1, $user, 'Same person')->execute();
        $afterMerge = new ResolveEntity($journal, EntityType::Person, 'Marc')->execute();
        $this->assertSame($e1->id, $afterMerge->id);

        MergeEntities::revert($merge);
        $e2->refresh();
        $this->assertNull($e2->merged_into_entity_id);
        $this->assertNotNull($merge->fresh()?->reverted_at);

        // Private attachment stored on local disk with SHA-256 checksum
        $att = new StoreJournalAttachment(
            journal: $journal,
            fileOrBinary: 'binary-jpeg-placeholder',
            filename: 'monza.jpg',
            mimeType: 'image/jpeg',
            caption: 'Monza track day',
        )->execute();

        $this->assertSame('local', $att->disk);
        $this->assertTrue(Storage::disk('local')->exists($att->storage_path));
        $this->assertSame(hash('sha256', 'binary-jpeg-placeholder'), $att->sha256);
    }
}
