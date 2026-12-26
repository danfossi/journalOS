<?php

declare(strict_types=1);

namespace Tests\Feature\Plis;

use App\Enums\EventStatus;
use App\Enums\InferenceLevel;
use App\Enums\LlmAccessMode;
use App\Enums\TemporalPrecision;
use App\Enums\VerificationStatus;
use App\Models\Journal;
use App\Models\JournalEntity;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\KnowledgeGraphEdge;
use App\Models\LifeEvent;
use App\Models\RawEvidence;
use App\Models\User;
use App\Services\Backup\JournalBackupService;
use App\Services\Intelligence\KnowledgeGraphService;
use App\Services\OwnerIntelligence\OwnerIntelligenceEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ZipArchive;

final class GraphEvidenceMediaLocalizationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function graph_builder_never_creates_person_edges_from_day_cooccurrence_only_from_events_dossiers_and_confirmed(): void
    {
        $user = User::factory()->create(['first_name' => 'Dennis']);
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $alice = JournalPerson::query()->create(['journal_id' => $journal->id, 'name' => 'Alice', 'normalized_name' => 'alice']);
        $bob = JournalPerson::query()->create(['journal_id' => $journal->id, 'name' => 'Bob', 'normalized_name' => 'bob']);
        $carol = JournalPerson::query()->create(['journal_id' => $journal->id, 'name' => 'Carol', 'normalized_name' => 'carol']);

        // Day-only co-occurrence in people_tags MUST NOT create person <-> person edges
        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 12,
            'day' => 19,
        ]);
        $entry->people()->sync([$alice->id, $bob->id, $carol->id]);

        // Confirmed manual edge MUST survive re-sync
        KnowledgeGraphEdge::query()->create([
            'journal_id' => $journal->id,
            'source_node_type' => 'person',
            'source_node_id' => 9991,
            'source_label' => 'Alice',
            'relation_type' => 'colleague_of',
            'target_node_type' => 'person',
            'target_node_id' => 9992,
            'target_label' => 'ManualFriend',
            'weight' => 1.0,
            'inference_level' => 'extracted',
            'verification_status' => 'verified',
            'confidence' => 1.0,
        ]);

        // Structural relationship from People Intelligence dossier
        JournalEntity::query()->create([
            'journal_id' => $journal->id,
            'entity_type' => 'person',
            'canonical_name' => 'Alice',
            'normalized_name' => 'alice',
            'journal_person_id' => $alice->id,
            'metadata' => [
                'dossier' => [
                    'biographical' => [
                        'spouse_or_partner' => 'Dave',
                        'parents' => ['Elena'],
                    ],
                ],
            ],
        ]);

        $graph = new KnowledgeGraphService();
        $graph->syncGraphFromJournal($journal);

        // No shared_experiences_with from day-level people_tags!
        $this->assertSame(
            0,
            KnowledgeGraphEdge::query()
                ->where('journal_id', $journal->id)
                ->where('relation_type', 'shared_experiences_with')
                ->count(),
        );
        // Dossier edges created!
        $this->assertTrue(
            KnowledgeGraphEdge::query()
                ->where('journal_id', $journal->id)
                ->where('relation_type', 'partner_of')
                ->exists(),
        );
        $this->assertTrue(
            KnowledgeGraphEdge::query()
                ->where('journal_id', $journal->id)
                ->where('relation_type', 'parent_of')
                ->exists(),
        );
        // Confirmed edge preserved!
        $this->assertTrue(
            KnowledgeGraphEdge::query()
                ->where('journal_id', $journal->id)
                ->where('relation_type', 'colleague_of')
                ->where('verification_status', 'verified')
                ->exists(),
        );

        // Single LifeEvent with Bob + Carol DOES create shared_experiences_with
        $entBob = JournalEntity::query()->create(['journal_id' => $journal->id, 'entity_type' => 'person', 'canonical_name' => 'Bob', 'normalized_name' => 'bob']);
        $entCarol = JournalEntity::query()->create(['journal_id' => $journal->id, 'entity_type' => 'person', 'canonical_name' => 'Carol', 'normalized_name' => 'carol']);
        $ev = LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'journal_entry_id' => $entry->id,
            'event_type' => 'dinner',
            'name' => 'Cena insieme',
            'event_date' => '2026-12-19',
            'temporal_precision' => TemporalPrecision::Day,
            'status' => EventStatus::Actual,
            'inference_level' => InferenceLevel::Observed,
            'verification_status' => VerificationStatus::Verified,
            'confidence' => 0.95,
        ]);
        $ev->entities()->sync([$entBob->id, $entCarol->id]);

        $graph->syncGraphFromJournal($journal);
        $this->assertSame(
            1,
            KnowledgeGraphEdge::query()
                ->where('journal_id', $journal->id)
                ->where('relation_type', 'shared_experiences_with')
                ->count(),
        );
    }

    #[Test]
    public function raw_evidence_rest_mcp_daily_markdown_and_live_docs_contract_work(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'ev-test-key-' . $user->id,
        ]);
        JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 12,
            'day' => 19,
        ]);

        // POST single + idempotent retry
        $payload = [
            'date' => '2026-12-19',
            'source_type' => 'whatsapp',
            'source_identifier' => 'whatsapp:+393481234567:2026-12-19',
            'raw_excerpt_or_transcript' => '[21:14] Marco: Ci vediamo alle 21:30 al Tablo.',
            'metadata_json' => ['chat' => 'Marco'],
        ];
        $this->postJson("/llm/{$journal->llm_access_key}/evidence", $payload)
            ->assertCreated()
            ->assertJsonPath('created', 1)
            ->assertJsonPath('deduplicated', 0);

        $this->postJson("/llm/{$journal->llm_access_key}/evidence", $payload)
            ->assertCreated()
            ->assertJsonPath('created', 0)
            ->assertJsonPath('deduplicated', 1);

        // GET filter
        $this->getJson("/llm/{$journal->llm_access_key}/evidence?date=2026-12-19&source_type=whatsapp")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        // Daily entry Markdown includes Raw Evidence reference
        $md = $this->get("/llm/{$journal->llm_access_key}/2026/12/19")->assertOk()->getContent();
        $this->assertStringContainsString('## Raw Evidence (1 records)', (string) $md);
        $this->assertStringContainsString('GET /evidence?date=2026-12-19', (string) $md);

        // MCP read + write tools
        $this->postJson("/llm/{$journal->llm_access_key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => [
                'name' => 'record_raw_evidence',
                'arguments' => [
                    'date' => '2026-12-19',
                    'source_type' => 'audio_transcript',
                    'source_identifier' => 'voice-note-001',
                    'raw_excerpt_or_transcript' => 'Trascrizione vocale integrale di prova.',
                ],
            ],
        ])->assertOk()->assertJsonPath('result.isError', false);

        $this->postJson("/llm/{$journal->llm_access_key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/call',
            'params' => [
                'name' => 'get_raw_evidence',
                'arguments' => ['date' => '2026-12-19'],
            ],
        ])->assertOk()->assertJsonPath('result.isError', false);

        // Live guide includes Evidence & Provenance Contract + write schemas
        $guide = $this->get("/llm/{$journal->llm_access_key}")->assertOk()->getContent();
        $this->assertStringContainsString('Evidence & Provenance Contract', (string) $guide);
        $this->assertStringContainsString('evidence_excerpt', (string) $guide);
        $this->assertStringContainsString('POST /evidence', (string) $guide);
        $this->assertStringContainsString('POST /events', (string) $guide);
        $this->assertStringContainsString('POST /decisions', (string) $guide);
        $this->assertStringContainsString('POST /media', (string) $guide);
        $this->assertStringContainsString('POST /graph/edges', (string) $guide);
    }

    #[Test]
    public function backup_export_and_import_restores_raw_evidence_dossiers_events_edges_and_owner_intelligence_idempotently(): void
    {
        $user = User::factory()->create();
        $src = Journal::factory()->create(['user_id' => $user->id]);
        $dst = Journal::factory()->create(['user_id' => $user->id]);

        RawEvidence::query()->create([
            'journal_id' => $src->id,
            'entry_date' => '2026-12-19',
            'source_type' => 'whatsapp',
            'source_identifier' => 'wa:test',
            'sha256' => RawEvidence::computeSha256('whatsapp', 'wa:test', '2026-12-19', 'Ciao test'),
            'raw_excerpt_or_transcript' => 'Ciao test',
        ]);
        JournalEntity::query()->create([
            'journal_id' => $src->id,
            'entity_type' => 'person',
            'canonical_name' => 'Marco Rossi',
            'normalized_name' => 'marco rossi',
            'metadata' => ['dossier' => ['biographical' => ['occupation' => 'Engineer']]],
        ]);
        app(OwnerIntelligenceEngine::class)->runAnalysis($src, $user, 'full', null, null, true);

        $svc = new JournalBackupService();
        $exported = $svc->exportJournal($src, $user, false);
        $rawJson = (string) file_get_contents(\Illuminate\Support\Facades\Storage::disk('local')->path($exported['backup']->file_path));

        $res1 = $svc->importJournal($dst, $user, $rawJson, null, false);
        $res2 = $svc->importJournal($dst, $user, $rawJson, null, false);

        $this->assertSame(1, $res1['stats']['raw_evidence_restored']);
        $this->assertSame(1, RawEvidence::query()->where('journal_id', $dst->id)->count());
        $this->assertSame(1, $res2['stats']['raw_evidence_restored']);
        $this->assertSame('Engineer', JournalEntity::query()->where('journal_id', $dst->id)->where('normalized_name', 'marco rossi')->firstOrFail()->metadata['dossier']['biographical']['occupation']);
        $this->assertGreaterThan(0, $res1['stats']['owner_intelligence_restored']);
    }

    #[Test]
    public function media_filters_accept_type_and_media_type_keep_unfiltered_by_type_and_support_tech_and_movie(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'media-test-key-' . $user->id,
        ]);

        // POST movie & tech & series
        $this->postJson("/llm/{$journal->llm_access_key}/media", ['media_type' => 'movie', 'title' => 'Heat'])->assertCreated();
        $this->postJson("/llm/{$journal->llm_access_key}/media", ['media_type' => 'series', 'title' => 'Severance'])->assertCreated();
        $this->postJson("/llm/{$journal->llm_access_key}/media", ['media_type' => 'tech', 'title' => 'Proxmox VE 9', 'topics' => ['homelab']])->assertCreated();

        // Both ?type=series and ?media_type=series filter items AND keep FULL unfiltered by_type counts!
        $r1 = $this->getJson("/llm/{$journal->llm_access_key}/media?type=series")->assertOk();
        $r1->assertJsonPath('total_items', 3)
            ->assertJsonPath('filtered_total', 1)
            ->assertJsonPath('by_type.movie', 1)
            ->assertJsonPath('by_type.series', 1)
            ->assertJsonPath('by_type.tech', 1)
            ->assertJsonCount(1, 'items');

        $r2 = $this->getJson("/llm/{$journal->llm_access_key}/media?media_type=tech")->assertOk();
        $r2->assertJsonPath('total_items', 3)
            ->assertJsonPath('filtered_total', 1)
            ->assertJsonPath('by_type.movie', 1)
            ->assertJsonPath('by_type.series', 1)
            ->assertJsonPath('by_type.tech', 1);

        // Web view renders stable pill counts & movie/tech labels
        $this->actingAs($user)
            ->get(route('journal.media.index', ['slug' => $journal->slug, 'type' => 'series']))
            ->assertOk()
            ->assertSee('Severance')
            ->assertSee('Movie (1)')
            ->assertSee('Tech (1)');
    }

    #[Test]
    public function italian_locale_translates_owner_intelligence_media_and_places_owner_intelligence_under_life_os(): void
    {
        $user = User::factory()->create(['locale' => 'it']);
        $journal = Journal::factory()->create(['user_id' => $user->id]);
        app()->setLocale('it');

        $oiHtml = $this->actingAs($user)
            ->get(route('journal.owner-intelligence.index', ['slug' => $journal->slug]))
            ->assertOk()
            ->assertSee('12 Domini Funzionali')
            ->assertSee('Allora vs. Oggi')
            ->getContent();

        // Owner Intelligence MUST be inside the Life OS dropdown (not duplicated outside before it)
        $lifeOsPos = mb_strpos((string) $oiHtml, 'lifeOsOpen');
        $desktopOiPos = mb_strpos((string) $oiHtml, route('journal.owner-intelligence.index', ['slug' => $journal->slug]));
        $this->assertNotFalse($lifeOsPos);
        $this->assertNotFalse($desktopOiPos);
        $this->assertGreaterThan($lifeOsPos, $desktopOiPos);

        $this->actingAs($user)
            ->get(route('journal.media.index', ['slug' => $journal->slug]))
            ->assertOk()
            ->assertSee('Film (0)')
            ->assertSee('Serie TV (0)');

        // AI Assistant & Insights MUST be inside the Life OS dropdown
        $desktopAiPos = mb_strpos((string) $oiHtml, route('journal.intelligence.index', ['slug' => $journal->slug]));
        $this->assertNotFalse($desktopAiPos);
        $this->assertGreaterThan($lifeOsPos, $desktopAiPos);
        $this->assertStringContainsString('Assistente AI &amp; Insights', (string) $oiHtml);

        // Seed tags + entries + modules + goal to verify Italian Owner Intelligence, The Mirror, LifeInsights, Simulation & Query
        $tag = \App\Models\JournalTag::query()->create([
            'journal_id' => $journal->id,
            'name' => 'omelab',
            'normalized_name' => 'omelab',
        ]);
        \App\Models\Goal::query()->create([
            'journal_id' => $journal->id,
            'title' => 'Allenamento costante',
            'category' => 'fitness',
            'status' => 'active',
            'start_date' => now()->subDays(30)->toDateString(),
            'target_value' => 20,
            'current_value' => 8,
            'unit' => 'sessioni',
        ]);
        for ($i = 0; $i < 25; $i++) {
            $dt = now()->subDays($i);
            $e = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $dt->year,
                'month' => $dt->month,
                'day' => $dt->day,
            ]);
            $e->tags()->sync([$tag->id]);
            \App\Models\ModuleMood::query()->create(['journal_entry_id' => $e->id, 'mood' => $i === 0 ? 'terrible' : 'good']);
            \App\Models\ModuleEnergy::query()->create(['journal_entry_id' => $e->id, 'energy' => $i === 0 ? 'very low' : 'high']);
            \App\Models\ModuleSleep::query()->create(['journal_entry_id' => $e->id, 'sleep_duration_in_minutes' => 450]);
            \App\Models\ModulePhysicalActivity::query()->create(['journal_entry_id' => $e->id, 'has_done_physical_activity' => $i % 2 === 0 ? 'yes' : 'no']);
            \App\Models\ModuleSocialDensity::query()->create(['journal_entry_id' => $e->id, 'social_density' => $i % 3 === 0 ? 'alone' : 'few people']);
            \App\Models\ModuleWork::query()->create([
                'journal_entry_id' => $e->id,
                'worked' => 'yes',
                'work_mode' => $i % 4 === 0 ? null : ($i % 2 === 0 ? 'on-site' : 'remote'),
                'work_procrastinated' => $i % 5 === 0 ? 'yes' : 'no',
            ]);
            \App\Models\ModuleHobbies::query()->create([
                'journal_entry_id' => $e->id,
                'did_hobbies' => 'yes',
                'hobby_types' => ['tech_homelab'],
            ]);
        }

        app()->setLocale('en'); // Simulate CLI/worker default locale: engines MUST honor $owner->locale ('it')!
        app(OwnerIntelligenceEngine::class)->runAnalysis($journal, $user, 'full', null, null, true);

        $oiItems = \App\Models\OwnerIntelligenceItem::query()
            ->where('journal_id', $journal->id)
            ->where('is_current', true)
            ->pluck('summary', 'attribute_key')
            ->all();

        $oiDomainSummaries = \App\Models\OwnerIntelligenceDomain::query()
            ->where('journal_id', $journal->id)
            ->pluck('summary_text', 'domain_key')
            ->all();

        $this->assertArrayHasKey('observed_life_themes', $oiItems);
        $this->assertStringContainsString('#omelab', (string) $oiItems['observed_life_themes']);
        $this->assertStringNotContainsString('#, #', (string) $oiItems['observed_life_themes']);
        $this->assertStringNotContainsString('spanning n/d', (string) ($oiItems['archive_depth'] ?? ''));

        $allOiText = implode("\n", array_merge(array_values($oiItems), array_values($oiDomainSummaries)));
        foreach (['Avg sleep:', 'goals tracked:', 'few people', 'unspecified:', 'on-site:', 'remote:', 'Across ', 'Mood moved from', 'reading days logged'] as $enLeak) {
            $this->assertStringNotContainsString($enLeak, $allOiText, "Found untranslated English string: {$enLeak}");
        }
        $this->assertStringContainsString('Sonno medio:', (string) ($oiItems['sleep_energy_baseline'] ?? ''));
        $this->assertStringContainsString('obiettivi tracciati:', (string) ($oiItems['goals_portfolio_summary'] ?? ''));
        $this->assertStringContainsString('Poche persone', (string) ($oiItems['social_energy_profile'] ?? ''));
        $this->assertStringContainsString('In sede', (string) ($oiItems['peak_performance_conditions'] ?? ''));
        $this->assertStringContainsString('Da remoto', (string) ($oiItems['peak_performance_conditions'] ?? ''));
        $this->assertStringContainsString('Non specificata', (string) ($oiItems['peak_performance_conditions'] ?? ''));
        $this->assertStringContainsString('energia', (string) ($oiItems['social_energy_profile'] ?? ''));
        $this->assertStringContainsString('umore', (string) ($oiItems['social_energy_profile'] ?? ''));
        $this->assertStringContainsString('Tech e homelab', (string) ($oiItems['observed_hobbies'] ?? ''));

        $mirror = app(\App\Services\OwnerIntelligence\TheMirrorService::class)->generate($journal, $user, false);
        $this->assertStringContainsString('Report di Auto-Analisi', $mirror->title);
        $this->assertStringContainsString('Identità e profilo attuale', $mirror->sections[0]['question']);
        $this->assertCount(20, $mirror->sections);
        $this->assertStringContainsString('Punti di forza', $mirror->sections[3]['question']);

        app()->setLocale('it');
        $insights = app(\App\Services\Intelligence\LifeInsightsEngine::class)->generateAndPersist($journal);
        $this->assertNotEmpty($insights);
        $anomalyInsight = collect($insights)->firstWhere('category', 'anomaly');
        if ($anomalyInsight !== null) {
            $this->assertStringContainsString('Anomalia comportamentale', $anomalyInsight->title);
            $this->assertStringNotContainsString('0.00', $anomalyInsight->description);
        }

        $sim = app(\App\Services\Intelligence\LifeSimulationService::class)->simulate($journal, 'habit_or_workout_frequency');
        $this->assertStringContainsString('E se la frequenza di attività fisica', $sim['title']);
        $this->assertStringContainsString('Proiezione esplorativa', $sim['uncertainty']['disclaimer']);

        $ans = (new \App\Actions\Intelligence\AnswerLifeIntelligenceQuery($journal, 'Chi ero cinque anni fa?'))->execute();
        $this->assertNotEmpty($ans['qualitative_sections']);
        $this->assertStringContainsString('Ritratto di Te', $ans['qualitative_sections'][0]['title']);
    }

    #[Test]
    public function graph_type_filter_returns_only_matching_node_types_and_translates_options(): void
    {
        $user = User::factory()->create(['locale' => 'it']);
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        KnowledgeGraphEdge::query()->create([
            'journal_id' => $journal->id,
            'source_node_type' => 'event',
            'source_node_id' => 101,
            'source_label' => 'Cena al Tablo',
            'relation_type' => 'occurred_at',
            'target_node_type' => 'place',
            'target_node_id' => 202,
            'target_label' => 'Torino',
            'weight' => 1.0,
            'inference_level' => 'observed',
            'verification_status' => 'verified',
            'confidence' => 1.0,
        ]);

        $snap = (new KnowledgeGraphService())->getGraphSnapshot($journal, 'place');
        $this->assertCount(1, $snap['nodes']);
        $this->assertSame('place', $snap['nodes'][0]['type']);
        $this->assertSame('Torino', $snap['nodes'][0]['label']);
        $this->assertCount(1, $snap['edges']);

        $this->actingAs($user)
            ->get(route('journal.graph.index', ['slug' => $journal->slug, 'type' => 'place']))
            ->assertOk()
            ->assertSee('Torino')
            ->assertSee('Organizzazione')
            ->assertSee('Luogo')
            ->assertSee('Evento');
    }

    #[Test]
    public function self_analysis_report_can_be_deleted_and_shows_clickable_evidence_dates(): void
    {
        $user = User::factory()->create(['locale' => 'it']);
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 12,
            'day' => 15,
        ]);
        \App\Models\ModuleMood::query()->create(['journal_entry_id' => $entry->id, 'mood' => 'bad']);

        $report = \App\Models\OwnerIntelligenceReport::query()->create([
            'journal_id' => $journal->id,
            'user_id' => $user->id,
            'report_type' => 'the_mirror',
            'title' => 'Report di Auto-Analisi v1',
            'version' => 1,
            'generation_mode' => 'deterministic',
            'model_identifier' => 'deterministic-owner-intelligence',
            'sections' => [],
            'evidence_references' => ['2026-12-15'],
            'narrative_summary' => 'Test summary',
            'metadata' => ['overall_coverage_pct' => 50.0],
            'generated_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('journal.owner-intelligence.mirror', ['slug' => $journal->slug]))
            ->assertOk()
            ->assertSee('Report di Auto-Analisi')
            ->assertSee('Elimina Report')
            ->assertSee('2026-12-15')
            ->assertSee(route('journal.entry.show', ['slug' => $journal->slug, 'year' => 2026, 'month' => 12, 'day' => 15]));

        $this->actingAs($user)
            ->delete(route('journal.owner-intelligence.mirror.destroy', ['slug' => $journal->slug, 'report' => $report->id]))
            ->assertRedirect(route('journal.owner-intelligence.mirror', ['slug' => $journal->slug]));

        $this->assertDatabaseMissing('owner_intelligence_reports', ['id' => $report->id]);
    }

    #[Test]
    public function whatsapp_zip_connector_imports_deduplicates_and_queues_ai_evidence(): void
    {
        $user = User::factory()->create(['first_name' => 'Dennis', 'locale' => 'it']);
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $connector = \App\Models\JournalConnector::query()->create([
            'journal_id' => $journal->id,
            'provider_key' => 'whatsapp_zip',
            'name' => 'Archivio WhatsApp',
            'status' => 'configured',
            'sync_schedule' => 'manual',
        ]);

        $chatText = implode("\n", [
            "\u{200E}[19/12/26, 20:10:00] Marco Rossi: Ci vediamo al Tablo alle 21:30?",
            '[19/12/26, 20:12:30] Dennis: Perfetto, arrivo puntuale!',
            '20/12/2026, 09:05 - Marco Rossi: Bella serata ieri!',
        ]);

        $tmpZip = tempnam(sys_get_temp_dir(), 'wa_test_');
        $zip = new ZipArchive();
        $zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('WhatsApp Chat con Marco Rossi.txt', $chatText);
        $zip->close();
        $zipBytes = (string) file_get_contents($tmpZip);
        @unlink($tmpZip);

        $manager = new \App\Services\Intelligence\ConnectorManager();
        $log1 = $manager->ingestPayload($journal, $connector, $zipBytes, 'manual_upload', 'marco.zip', ['queue_ai_synthesis' => true]);
        $log2 = $manager->ingestPayload($journal, $connector, $zipBytes, 'manual_upload', 'marco.zip', ['queue_ai_synthesis' => false]);

        $this->assertSame(2, $log1->items_created);
        $this->assertSame(0, $log1->items_failed);
        $this->assertSame(2, $log2->items_skipped_duplicate);
        $this->assertSame(2, RawEvidence::query()->where('journal_id', $journal->id)->where('source_type', 'whatsapp')->count());
        $this->assertSame(2, \App\Models\MobileEvidenceItem::query()->where('journal_id', $journal->id)->where('collector_id', 'whatsapp_messages')->count());
        $this->assertTrue(JournalPerson::query()->where('journal_id', $journal->id)->where('normalized_name', 'marco rossi')->exists());
    }

    #[Test]
    public function finance_treats_confirmed_as_verified_disables_sparse_projections_and_deletes_transactions(): void
    {
        $user = User::factory()->create(['locale' => 'it']);
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $txExpense = \App\Models\FinancialTransaction::query()->create([
            'journal_id' => $journal->id,
            'transaction_type' => 'expense',
            'amount' => 1500.0,
            'currency' => 'EUR',
            'category' => 'taxes',
            'transaction_status' => 'confirmed',
            'transacted_at' => '2026-06-18',
        ]);
        \App\Models\FinancialTransaction::query()->create([
            'journal_id' => $journal->id,
            'transaction_type' => 'transfer',
            'amount' => 10000.0,
            'currency' => 'EUR',
            'category' => 'investments',
            'transaction_status' => 'confirmed',
            'transacted_at' => '2025-11-25',
        ]);

        $res = (new \App\Services\Intelligence\FinanceIntelligenceService())->analyze($journal);
        $this->assertSame(0.0, $res['cash_flow']['unverified_expenses']);
        $this->assertSame(1500.0, $res['cash_flow']['verified_expenses']);
        $this->assertSame(10000.0, $res['cash_flow']['total_transfers']);
        $this->assertNull($res['net_worth']['projected_12m_net_worth']);
        $this->assertFalse($res['net_worth']['projection_available']);

        $this->actingAs($user)
            ->get(route('journal.finance.index', ['slug' => $journal->slug]))
            ->assertOk()
            ->assertSee('dati insufficienti')
            ->assertSee('Dati finanziari incompleti')
            ->assertSee('Transazioni Recenti (2)');

        $this->actingAs($user)
            ->delete(route('journal.finance.transactions.destroy', ['slug' => $journal->slug, 'transaction' => $txExpense->id]))
            ->assertRedirect();

        $this->assertDatabaseMissing('financial_transactions', ['id' => $txExpense->id]);
    }

    #[Test]
    public function decisions_and_analytics_render_clean_italian_labels(): void
    {
        $user = User::factory()->create(['locale' => 'it']);
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        \App\Models\Decision::query()->create([
            'journal_id' => $journal->id,
            'title' => 'Passare al server Linux',
            'decided_at' => '2026-12-16',
            'next_review_date' => '2027-01-15',
            'domain' => 'personal',
            'status' => 'decided',
            'reasoning' => 'Più stabilità',
            'expected_outcomes' => 'Zero downtime',
        ]);

        $this->actingAs($user)
            ->get(route('journal.decisions.index', ['slug' => $journal->slug]))
            ->assertOk()
            ->assertSee('Deciso:')
            ->assertSee('Prossima revisione:')
            ->assertSee('Ragionamento:')
            ->assertSee('Atteso:')
            ->assertDontSee('Decided:')
            ->assertDontSee('Next review:')
            ->assertDontSee('Reasoning:');
    }

    #[Test]
    public function contact_noise_filter_blocks_brands_delete_contact_works_and_registration_skips_email_verification(): void
    {
        $filter = \App\Services\Intelligence\ContactNoiseFilter::class;
        foreach (['Uber', 'TINDER', 'Meetic', 'PayPal', 'UniCredit', 'SinchVerify', 'Just Eat', 'Alfa Motori S. r. l', 'Apriporta', 'Pizzeria IL CHIACCHIERONE', 'VittoriaSpA'] as $bad) {
            $this->assertTrue($filter::isNonHumanContact($bad), "Expected non-human contact blocked: {$bad}");
        }
        foreach (['Daniela Di Lauro', 'Nuria Candian', 'Alessandro Gaza', 'Maurizio Anfossi'] as $good) {
            $this->assertFalse($filter::isNonHumanContact($good), "Expected real human contact allowed: {$good}");
        }

        // Registration works immediately without email verification (offline-ready)
        $resp = $this->post('/register', [
            'first_name' => 'Offline',
            'last_name' => 'Tester',
            'email' => 'offline-tester@example.com',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ]);
        $resp->assertRedirect(route('journal.index', absolute: false));
        $newUser = User::query()->where('email', 'offline-tester@example.com')->firstOrFail();
        $this->assertNotNull($newUser->email_verified_at);
        $this->actingAs($newUser)->get(route('journal.index'))->assertOk();

        // Delete contact cleans JournalPerson, JournalEntity, and edges
        $journal = $newUser->journals()->firstOrFail();
        $badPerson = JournalPerson::query()->create(['journal_id' => $journal->id, 'name' => 'TINDER', 'normalized_name' => 'tinder']);
        $badEntity = JournalEntity::query()->create(['journal_id' => $journal->id, 'entity_type' => 'person', 'canonical_name' => 'TINDER', 'normalized_name' => 'tinder', 'journal_person_id' => $badPerson->id]);
        KnowledgeGraphEdge::query()->create([
            'journal_id' => $journal->id,
            'source_node_type' => 'person',
            'source_node_id' => $badEntity->id,
            'source_label' => 'TINDER',
            'relation_type' => 'shared_experiences_with',
            'target_node_type' => 'person',
            'target_node_id' => 99999,
            'target_label' => 'Someone',
            'weight' => 1.0,
            'inference_level' => 'observed',
            'verification_status' => 'unverified',
            'confidence' => 0.5,
        ]);

        $this->actingAs($newUser)
            ->delete(route('journal.people.destroy', ['slug' => $journal->slug, 'person' => $badPerson->id]))
            ->assertRedirect(route('journal.people.index', ['slug' => $journal->slug]));

        $this->assertDatabaseMissing('journal_people', ['id' => $badPerson->id]);
        $this->assertDatabaseMissing('journal_entities', ['id' => $badEntity->id]);
        $this->assertSame(0, KnowledgeGraphEdge::query()->where('journal_id', $journal->id)->where('source_label', 'TINDER')->count());
    }

    #[Test]
    public function knowledge_graph_excludes_unmentioned_bystanders_from_events_and_filters_by_relation(): void
    {
        $user = User::factory()->create(['first_name' => 'Dennis', 'locale' => 'it']);
        $journal = Journal::factory()->create(['user_id' => $user->id]);

        $mom = JournalEntity::query()->create([
            'journal_id' => $journal->id,
            'entity_type' => 'person',
            'canonical_name' => 'Daniela Di Lauro',
            'normalized_name' => 'daniela di lauro',
            'metadata' => ['relationship_role' => 'Madre'],
        ]);
        $friend = JournalEntity::query()->create([
            'journal_id' => $journal->id,
            'entity_type' => 'person',
            'canonical_name' => 'Alessandro Gaza',
            'normalized_name' => 'alessandro gaza',
        ]);

        $ev = LifeEvent::query()->create([
            'journal_id' => $journal->id,
            'event_type' => 'hobby',
            'name' => 'Sessione di chitarra da Alessandro Gaza',
            'description' => 'Pomeriggio a suonare con Alessandro.',
            'event_date' => '2026-12-10',
            'temporal_precision' => TemporalPrecision::Day,
            'status' => EventStatus::Actual,
            'inference_level' => InferenceLevel::Observed,
            'verification_status' => VerificationStatus::Verified,
            'confidence' => 0.9,
        ]);
        $ev->entities()->sync([$mom->id, $friend->id]);

        $svc = new KnowledgeGraphService();
        $svc->syncGraphFromJournal($journal);

        // Mom was NOT mentioned in the guitar event while Alessandro WAS — so NO edge for Daniela!
        $this->assertSame(0, KnowledgeGraphEdge::query()->where('journal_id', $journal->id)->where('source_label', 'Daniela Di Lauro')->count());
        $this->assertSame(1, KnowledgeGraphEdge::query()->where('journal_id', $journal->id)->where('source_label', 'Alessandro Gaza')->where('relation_type', 'participated_in')->count());

        $snap = $svc->getGraphSnapshot($journal, null, null, null, 100, 'participated_in');
        $this->assertCount(1, $snap['edges']);
        $this->assertSame('participated_in', $snap['edges'][0]['relation_type']);
    }

    #[Test]
    public function llm_and_mcp_attachments_support_multipart_base64_dedup_listing_and_download(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'att-test-key-' . $user->id,
            'can_edit_past' => true,
        ]);

        $rawContent = 'FAKE_PNG_BINARY_CONTENT_FOR_TEST_12345';
        $sha = hash('sha256', $rawContent);
        $uploadedFile = \Illuminate\Http\UploadedFile::fake()->createWithContent('dinner.png', $rawContent);

        // 1. Multipart upload -> 201 created
        $r1 = $this->post("/llm/{$journal->llm_access_key}/attachments", [
            'file' => $uploadedFile,
            'date' => '2024-06-15',
            'source_reference' => 'whatsapp:marco:dinner.png',
        ])->assertCreated()
            ->assertJsonPath('created', 1)
            ->assertJsonPath('deduplicated', 0)
            ->assertJsonPath('data.sha256', $sha)
            ->assertJsonPath('data.date', '2024-06-15')
            ->assertJsonPath('data.size_bytes', mb_strlen($rawContent, '8bit'));

        $attId = (int) $r1->json('data.id');

        // 2. Duplicate upload via JSON base64 -> 200 deduplicated + backfills caption
        $this->postJson("/llm/{$journal->llm_access_key}/attachments", [
            'filename' => 'dinner_copy.png',
            'content_base64' => base64_encode($rawContent),
            'date' => '2024-06-15',
            'caption' => 'Cena al Tablo',
        ])->assertOk()
            ->assertJsonPath('created', 0)
            ->assertJsonPath('deduplicated', 1)
            ->assertJsonPath('data.id', $attId)
            ->assertJsonPath('data.caption', 'Cena al Tablo');

        // 3. List with sha256 and date filters
        $this->getJson("/llm/{$journal->llm_access_key}/attachments?sha256={$sha}&date=2024-06-15")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $attId);

        // 4. Download streams exact bytes
        $dl = $this->get("/llm/{$journal->llm_access_key}/attachments/{$attId}")->assertOk();
        $this->assertSame($rawContent, $dl->streamedContent());

        // 5. MCP upload_attachment (new file) & list_attachments
        $audioBytes = 'FAKE_AUDIO_BYTES_999';
        $this->postJson("/llm/{$journal->llm_access_key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 10,
            'method' => 'tools/call',
            'params' => [
                'name' => 'upload_attachment',
                'arguments' => [
                    'filename' => 'voice.m4a',
                    'content_base64' => base64_encode($audioBytes),
                    'date' => '2024-06-16',
                    'caption' => 'Nota vocale',
                ],
            ],
        ])->assertOk()->assertJsonPath('result.isError', false);

        $mcpList = $this->postJson("/llm/{$journal->llm_access_key}/mcp", [
            'jsonrpc' => '2.0',
            'id' => 11,
            'method' => 'tools/call',
            'params' => [
                'name' => 'list_attachments',
                'arguments' => ['from' => '2024-06-01', 'to' => '2024-06-30'],
            ],
        ])->assertOk()->assertJsonPath('result.isError', false);

        $this->assertStringContainsString('voice.m4a', (string) $mcpList->json('result.content.0.text'));
        $this->assertStringContainsString('dinner.png', (string) $mcpList->json('result.content.0.text'));

        // 6. Live guide documents POST /attachments and upload_attachment
        $guide = $this->get("/llm/{$journal->llm_access_key}")->assertOk()->getContent();
        $this->assertStringContainsString('POST /attachments', (string) $guide);
        $this->assertStringContainsString('upload_attachment', (string) $guide);
        $this->assertStringContainsString('list_attachments', (string) $guide);
    }
}
