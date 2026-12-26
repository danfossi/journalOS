<?php

declare(strict_types=1);

namespace Tests\Feature\Plis;

use App\Enums\EventStatus;
use App\Enums\InferenceLevel;
use App\Enums\LlmAccessMode;
use App\Enums\TemporalPrecision;
use App\Enums\VerificationStatus;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\LifeEvent;
use App\Models\ModuleMood;
use App\Models\SocialInteraction;
use App\Models\User;
use App\Services\Intelligence\PeopleIntelligenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PeopleIntelligenceDeepDossierTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function dossier_counts_multi_source_records_recovers_unlinked_mentions_and_paginates_across_years(): void
    {
        $user = User::factory()->create(['first_name' => 'Dennis']);
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $nuria = JournalPerson::query()->create([
            'journal_id' => $journal->id,
            'name' => 'Nuria Candian',
            'normalized_name' => 'nuria candian',
        ]);
        $silvia = JournalPerson::query()->create([
            'journal_id' => $journal->id,
            'name' => 'Silvia Lo Cascio',
            'normalized_name' => 'silvia lo cascio',
        ]);

        // 15 entries across 2023 and 2024 linked via pivot
        for ($i = 1; $i <= 8; $i++) {
            $e = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => 2023,
                'month' => 5,
                'day' => $i,
            ]);
            $e->notes = "Giornata con Nuria Candian nel 2023 giorno {$i}.";
            $e->save();
            $e->people()->sync($i <= 4 ? [$nuria->id, $silvia->id] : [$nuria->id]);
            ModuleMood::query()->create(['journal_entry_id' => $e->id, 'mood' => $i <= 4 ? 'bad' : 'great']);
        }
        for ($i = 1; $i <= 7; $i++) {
            $e = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => 2024,
                'month' => 8,
                'day' => $i,
            ]);
            $e->notes = "Vacanza con Nuria Candian nel 2024 giorno {$i}.";
            $e->save();
            $e->people()->sync([$nuria->id]);
            ModuleMood::query()->create(['journal_entry_id' => $e->id, 'mood' => 'good']);
        }

        // 1 unlinked note mentioning Nuria Candian (no pivot row!)
        $unlinked = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2022,
            'month' => 11,
            'day' => 20,
        ]);
        $unlinked->notes = 'Prima uscita ricordata con Nuria Candian, suo cane Luna e sua madre.';
        $unlinked->save();

        LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $unlinked->id,
            'event_type' => 'milestone',
            'name' => 'Incontro con Nuria Candian',
            'event_date' => '2022-11-20',
            'temporal_precision' => TemporalPrecision::Day,
            'status' => EventStatus::Actual,
            'inference_level' => InferenceLevel::Observed,
            'verification_status' => VerificationStatus::Verified,
        ]);

        SocialInteraction::query()->create([
            'journal_id' => $journal->id,
            'journal_person_id' => $nuria->id,
            'person_name' => 'Nuria Candian',
            'interaction_type' => 'message',
            'channel' => 'whatsapp',
            'is_in_person' => false,
            'interacted_at' => '2024-08-05 18:00:00',
            'inference_level' => InferenceLevel::Observed,
        ]);

        $service = new PeopleIntelligenceService();

        $page1 = $service->getPersonDossier($journal, $nuria, ['page' => 1, 'per_page' => 10, 'sort' => 'newest']);
        $this->assertSame(16, $page1['summary']['documented_days_count']);
        $this->assertSame(1, $page1['summary']['unlinked_mentions_recovered']);
        $this->assertSame(1, $page1['summary']['life_events_count']);
        $this->assertSame(1, $page1['summary']['direct_comms_count']);
        $this->assertSame(18, $page1['summary']['total_interactions']);
        $this->assertSame(18, $page1['pagination']['total_unfiltered']);
        $this->assertSame(2, $page1['pagination']['last_page']);
        $this->assertCount(10, $page1['chronology']);

        $page2 = $service->getPersonDossier($journal, $nuria, ['page' => 2, 'per_page' => 10, 'sort' => 'newest']);
        $this->assertCount(8, $page2['chronology']);

        $only2022 = $service->getPersonDossier($journal, $nuria, ['year' => 2022]);
        $this->assertSame(2, $only2022['pagination']['total_filtered']);
        $this->assertNotEmpty($only2022['mined_signals']['family_and_pets_clues']);

        // Co-presence matrix detects Silvia Lo Cascio impact (bad mood vs good/great alone)
        $this->assertNotEmpty($page1['external_influence_matrix']);
        $this->assertSame('Silvia Lo Cascio', $page1['external_influence_matrix'][0]['name']);
        $this->assertLessThan(0.0, (float) $page1['external_influence_matrix'][0]['mood_shift_vs_person_baseline']);

        // Web view renders pagination & year filter
        $this->actingAs($user)
            ->get(route('journal.people.show', ['slug' => $journal->slug, 'person' => $nuria->id, 'page' => 2]))
            ->assertOk()
            ->assertSee('Complete Historical Feed')
            ->assertSee('Silvia Lo Cascio');
    }

    #[Test]
    public function llm_rest_bulk_mcp_and_schema_expose_people_intelligence_dossier_and_instructions(): void
    {
        $user = User::factory()->create(['first_name' => 'Dennis']);
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => LlmAccessMode::READ_WRITE->value,
            'llm_access_key' => str_repeat('a', 64),
            'can_edit_past' => true,
        ]);

        // 1. Live LLM guide includes People Intelligence profiling instructions & endpoints
        $guide = $this->get('/llm/' . $journal->llm_access_key)
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('People Intelligence & Psychological Profiling Instructions', (string) $guide);
        $this->assertStringContainsString('words_vs_actions', (string) $guide);
        $this->assertStringContainsString('upsert_person_dossier', (string) $guide);

        // 2. REST POST /llm/{key}/people upserts full biographical & psychological dossier
        $this->postJson('/llm/' . $journal->llm_access_key . '/people', [
            'name' => 'Nuria Candian',
            'aliases' => ['Amore', 'Valchiria'],
            'merge' => true,
            'biographical' => [
                'relationship_role' => 'Ex-Partner',
                'relationship_status' => 'ex_partner',
                'relationship_duration_summary' => '2022–2026 (4 anni)',
                'children' => ['figlio'],
                'pets' => ['Luna (cane)'],
            ],
            'psychological' => [
                'writing_and_communication_style' => ['Alterna messaggi affettuosi e chiusure brusche sotto stress.'],
                'behavioral_patterns' => ['Tendenza al ritiro/blocco dopo confronti diretti.'],
                'words_vs_actions' => [
                    ['date' => '2026-11-13', 'stated' => 'Chiusura serena', 'action' => 'Tono polemico in serata', 'alignment' => 'mismatch'],
                ],
                'external_influences' => [
                    ['person' => 'Silvia Lo Cascio', 'relation' => 'madre', 'effect' => 'Aumenta tensione nei preparativi', 'dates' => ['2026-12-24']],
                ],
                'values_needs_fears' => ['Forte sensibilità al giudizio'],
                'interaction_playbook' => [
                    'optimal_approach' => ['Comunicazione calma, breve e fattuale'],
                    'healthy_boundaries' => ['Mantenere distanza netta se il tono sale'],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.name', 'Nuria Candian');

        // 3. GET /llm/{key}/people/{alias} resolves by alias!
        $this->getJson('/llm/' . $journal->llm_access_key . '/people/Valchiria')
            ->assertOk()
            ->assertJsonPath('data.biographical.relationship_role', 'Ex-Partner')
            ->assertJsonPath('data.biographical.pets.0', 'Luna (cane)');

        // 4. Bulk API also accepts people_profiles
        $this->postJson('/llm/' . $journal->llm_access_key . '/bulk', [
            'entries' => [
                ['date' => '2026-12-20', 'notes' => 'Test note.'],
            ],
            'people_profiles' => [
                ['name' => 'Nuria Candian', 'biographical' => ['city_or_residence' => 'Torino']],
            ],
        ])->assertOk()
            ->assertJsonPath('people_profiles_updated.0.name', 'Nuria Candian');

        // 5. MCP tools/list includes get_people_intelligence & upsert_person_dossier
        $toolsRes = $this->postJson('/llm/' . $journal->llm_access_key . '/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ])->assertOk()->json('result.tools');

        $toolNames = array_column($toolsRes, 'name');
        $this->assertContains('get_people_intelligence', $toolNames);
        $this->assertContains('upsert_person_dossier', $toolNames);

        // 6. MCP upsert_person_dossier merges cleanly
        $this->postJson('/llm/' . $journal->llm_access_key . '/mcp', [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'upsert_person_dossier',
                'arguments' => [
                    'name' => 'Nuria Candian',
                    'biographical' => ['occupation' => 'Designer'],
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('result.isError', false);

        // Verify previous data preserved alongside merged occupation & city
        $final = $this->getJson('/llm/' . $journal->llm_access_key . '/people/Nuria%20Candian')
            ->assertOk()
            ->json('data.biographical');
        $this->assertSame('Ex-Partner', $final['relationship_role']);
        $this->assertSame('Torino', $final['city_or_residence']);
        $this->assertSame('Designer', $final['occupation']);
        $this->assertSame(['Luna (cane)'], $final['pets']);
    }
}
