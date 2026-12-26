<?php

declare(strict_types=1);

namespace Tests\Feature\Plis;

use App\Actions\Intelligence\GetUnifiedLifeTimeline;
use App\Enums\EventStatus;
use App\Enums\InferenceLevel;
use App\Enums\TemporalPrecision;
use App\Enums\VerificationStatus;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\LifeEvent;
use App\Models\ModuleDigitalActivity;
use App\Models\ModuleMood;
use App\Models\ModuleWork;
use App\Models\SocialInteraction;
use App\Models\User;
use App\Services\Intelligence\KnowledgeGraphService;
use App\Services\Intelligence\TimelineHeadlineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PeopleGraphTimelineEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function timeline_hides_screen_time_and_note_boilerplate_and_extracts_event_headline(): void
    {
        $user = User::factory()->create(['first_name' => 'Dennis']);
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'name' => 'Test Journal',
        ]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 12,
            'day' => 19,
        ]);

        $entry->notes = 'Giornata di fine settimana (sabato 19 dicembre 2026). Al mattino prima attività sullo smartphone intorno alle 07:33. Fuori a La Loggia pioggia (4°–8°C). Cena Tablo in zona Corso Spezia con Giovanni e Ilaria. Tempo schermo smartphone: 5h 53m.';
        $entry->save();

        ModuleMood::query()->create([
            'journal_entry_id' => $entry->id,
            'mood' => 'bad',
        ]);

        ModuleDigitalActivity::query()->create([
            'journal_entry_id' => $entry->id,
            'screen_time_minutes' => 353,
        ]);

        LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry->id,
            'event_type' => 'dinner',
            'name' => 'Cena',
            'event_date' => '2026-12-19',
            'extraction_method' => 'daily_life_synthesizer',
            'temporal_precision' => TemporalPrecision::Day,
            'status' => EventStatus::Actual,
            'inference_level' => InferenceLevel::Extracted,
            'verification_status' => VerificationStatus::Unverified,
        ]);

        $result = (new GetUnifiedLifeTimeline(
            journal: $journal,
            horizon: 'custom',
            from: '2026-12-18',
            to: '2026-12-20',
        ))->execute();

        $titles = array_column($result['items'], 'title');

        $this->assertNotContains('Cena', $titles);
        $this->assertEmpty(array_filter($titles, static fn(string $t): bool => str_starts_with($t, 'Screen Time:')));
        $this->assertEmpty(array_filter($titles, static fn(string $t): bool => str_starts_with($t, 'Journal Note (')));
        $this->assertContains('Cena Tablo in zona Corso Spezia con Giovanni e Ilaria', $titles);
    }

    #[Test]
    public function cleanup_removes_noisy_auto_events_and_owner_self_person(): void
    {
        $user = User::factory()->create(['first_name' => 'Dennis']);
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 12,
            'day' => 19,
        ]);

        $selfPerson = JournalPerson::query()->create([
            'journal_id' => $journal->id,
            'name' => 'Dennis',
            'normalized_name' => 'dennis',
        ]);
        $friend = JournalPerson::query()->create([
            'journal_id' => $journal->id,
            'name' => 'Giovanni',
            'normalized_name' => 'giovanni',
        ]);
        $entry->people()->sync([$selfPerson->id, $friend->id]);

        LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry->id,
            'event_type' => 'dinner',
            'name' => 'Cena',
            'event_date' => '2026-12-19',
            'extraction_method' => 'daily_life_synthesizer',
            'temporal_precision' => TemporalPrecision::Day,
            'status' => EventStatus::Actual,
            'inference_level' => InferenceLevel::Extracted,
            'verification_status' => VerificationStatus::Unverified,
        ]);

        LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry->id,
            'event_type' => 'workout',
            'name' => 'Camminata giornaliera (8.200 passi / 6.2 km)',
            'event_date' => '2026-12-19',
            'extraction_method' => 'daily_life_synthesizer',
            'temporal_precision' => TemporalPrecision::Day,
            'status' => EventStatus::Actual,
            'inference_level' => InferenceLevel::Extracted,
            'verification_status' => VerificationStatus::Unverified,
        ]);

        $stats = (new TimelineHeadlineService())->cleanupNoisyJournalData($journal);

        $this->assertSame(2, $stats['deleted_events']);
        $this->assertSame(1, $stats['detached_self_people']);
        $this->assertDatabaseMissing('journal_people', ['journal_id' => $journal->id, 'normalized_name' => 'dennis']);
        $this->assertDatabaseHas('journal_people', ['journal_id' => $journal->id, 'normalized_name' => 'giovanni']);
    }

    #[Test]
    public function knowledge_graph_hydrates_shared_experiences_and_provenance_for_person_edges(): void
    {
        $user = User::factory()->create(['first_name' => 'Dennis']);
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $p1 = JournalPerson::query()->create([
            'journal_id' => $journal->id,
            'name' => 'Giovanni',
            'normalized_name' => 'giovanni',
        ]);
        $p2 = JournalPerson::query()->create([
            'journal_id' => $journal->id,
            'name' => 'Ilaria',
            'normalized_name' => 'ilaria',
        ]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 12,
            'day' => 18,
        ]);
        $entry->notes = 'Cena Tablo in zona Corso Spezia con Giovanni e Ilaria.';
        $entry->save();
        $entry->people()->sync([$p1->id, $p2->id]);

        $ent1 = \App\Models\JournalEntity::query()->create([
            'journal_id' => $journal->id,
            'entity_type' => 'person',
            'canonical_name' => 'Giovanni',
            'normalized_name' => 'giovanni',
            'journal_person_id' => $p1->id,
        ]);
        $ent2 = \App\Models\JournalEntity::query()->create([
            'journal_id' => $journal->id,
            'entity_type' => 'person',
            'canonical_name' => 'Ilaria',
            'normalized_name' => 'ilaria',
            'journal_person_id' => $p2->id,
        ]);
        $ev = LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry->id,
            'event_type' => 'dinner',
            'name' => 'Cena Tablo in zona Corso Spezia',
            'description' => 'Cena al Tablo con Giovanni e Ilaria.',
            'event_date' => '2026-12-18',
            'temporal_precision' => TemporalPrecision::Day,
            'status' => EventStatus::Actual,
            'inference_level' => InferenceLevel::Observed,
            'verification_status' => VerificationStatus::Verified,
            'confidence' => 1.0,
            'extraction_method' => 'life_event',
        ]);
        $ev->entities()->sync([$ent1->id, $ent2->id]);

        $service = new KnowledgeGraphService();
        $service->syncGraphFromJournal($journal);
        $snapshot = $service->getGraphSnapshot($journal, 'person');

        $sharedEdges = array_values(array_filter(
            $snapshot['edges'],
            static fn(array $e): bool => $e['relation_type'] === 'shared_experiences_with',
        ));

        $this->assertNotEmpty($sharedEdges);
        $edge = $sharedEdges[0];
        $this->assertSame(1, $edge['total_occurrences']);
        $this->assertNotEmpty($edge['occurrences']);
        $this->assertSame('2026-12-18', $edge['occurrences'][0]['date']);
        $this->assertStringContainsString('Cena Tablo', $edge['occurrences'][0]['title']);
        $this->assertContains('Life Event', $edge['provenance_sources']);

        $this->actingAs($user)
            ->get(route('journal.graph.index', ['slug' => $journal->slug]))
            ->assertOk()
            ->assertSee('People Intelligence Profile', false);
    }

    #[Test]
    public function people_intelligence_directory_dossier_notes_and_ai_profile_work(): void
    {
        Http::fake([
            'http://localhost:11434/api/chat' => Http::response([
                'message' => ['content' => '1. **Ritratto Psicologico**: Profilo basato sulle evidenze del 2026-12-18.'],
                'prompt_eval_count' => 120,
                'eval_count' => 60,
            ], 200),
        ]);

        $user = User::factory()->create(['first_name' => 'Dennis']);
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'local_llm_enabled' => true,
            'local_llm_provider' => 'ollama',
            'local_llm_endpoint' => 'http://localhost:11434',
            'local_llm_model' => 'llama3.2',
        ]);

        $giovanni = JournalPerson::query()->create([
            'journal_id' => $journal->id,
            'name' => 'Giovanni',
            'normalized_name' => 'giovanni',
        ]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 12,
            'day' => 18,
        ]);
        $entry->notes = 'Bella serata con Giovanni a cena, grande supporto e risate.';
        $entry->save();
        $entry->people()->sync([$giovanni->id]);

        ModuleMood::query()->create(['journal_entry_id' => $entry->id, 'mood' => 'great']);
        ModuleWork::query()->create(['journal_entry_id' => $entry->id, 'worked' => 'yes', 'work_mode' => 'on-site']);

        SocialInteraction::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry->id,
            'journal_person_id' => $giovanni->id,
            'person_name' => 'Giovanni',
            'interaction_type' => 'call',
            'channel' => 'phone',
            'is_in_person' => false,
            'duration_minutes' => 18,
            'initiator' => 'other',
            'interacted_at' => '2026-12-18 19:30:00',
            'inference_level' => InferenceLevel::Observed,
        ]);

        $this->actingAs($user)
            ->get(route('journal.people.index', ['slug' => $journal->slug]))
            ->assertOk()
            ->assertSee('Giovanni');

        $this->actingAs($user)
            ->get(route('journal.people.show', ['slug' => $journal->slug, 'person' => $giovanni->id]))
            ->assertOk()
            ->assertSee('Giovanni')
            ->assertSee('18');

        $this->actingAs($user)
            ->put(route('journal.people.profile.update', ['slug' => $journal->slug, 'person' => $giovanni->id]), [
                'relationship_role' => 'Migliore amico',
                'psychological_notes' => 'Diretto, affidabile, ironico.',
                'interaction_playbook_notes' => 'Meglio chiamarlo dopo cena.',
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('journal.people.analyze', ['slug' => $journal->slug, 'person' => $giovanni->id]))
            ->assertRedirect();

        $this->actingAs($user)
            ->get(route('journal.people.show', ['slug' => $journal->slug, 'person' => $giovanni->id]))
            ->assertOk()
            ->assertSee('Migliore amico')
            ->assertSee('Ritratto Psicologico');
    }
}
