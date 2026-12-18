<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Actions\Intelligence\AnswerLifeIntelligenceQuery;
use App\Actions\Intelligence\GetUnifiedLifeTimeline;
use App\Actions\LogNotes;
use App\Actions\LogPeopleTags;
use App\Actions\UpdateJournalEntryForLLM;
use App\Enums\LlmAccessMode;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleMood;
use App\Models\ModuleWork;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AutobiographicalIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_answers_all_ten_autobiographical_questions_and_qualitative_lenses_with_dated_evidence(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        // Historical era (2021 — 5 years ago)
        $e2021 = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2021,
            'month' => 4,
            'day' => 10,
        ]);
        ModuleMood::factory()->create(['journal_entry_id' => $e2021->id, 'mood' => 'good']);
        ModuleWork::factory()->create(['journal_entry_id' => $e2021->id, 'worked' => 'yes', 'work_load' => 'heavy', 'work_procrastinated' => 'yes']);
        new LogNotes($user, $e2021, 'Giornata piena di ansia e stress per il lavoro, sono frustrato e di nuovo ho rimandato la decisione importante. Vorrei avere più tempo per il mio sogno di viaggiare.')->execute();
        new LogPeopleTags($user, $e2021, people: ['Marco', 'Giulia'], tags: ['lavoro', 'svolta'])->execute();

        // Recent era (2026 — present)
        $e2026 = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 5,
            'day' => 18,
        ]);
        ModuleMood::factory()->create(['journal_entry_id' => $e2026->id, 'mood' => 'great']);
        ModuleWork::factory()->create(['journal_entry_id' => $e2026->id, 'worked' => 'yes', 'work_load' => 'light', 'work_procrastinated' => 'no']);
        new LogNotes($user, $e2026, 'Finalmente sereno e orgoglioso! Ho deciso di voltare pagina, sono cambiato molto rispetto ad anni fa. Grazie a Marco che mi ha aiutato e ascoltato.')->execute();
        new LogPeopleTags($user, $e2026, people: ['Marco', 'Sara'], tags: ['svolta', 'crescita'])->execute();

        $cases = [
            'Chi ero cinque anni fa?' => 'who_was_i_five_years_ago',
            'Come sono cambiato?' => 'how_have_i_changed',
            'Quali esperienze mi hanno maggiormente influenzato?' => 'most_influential_experiences',
            'Quali errori continuo a ripetere?' => 'repeating_mistakes',
            'Quali persone hanno avuto un ruolo importante nella mia vita?' => 'important_people_life',
            'Quali sogni ho abbandonato?' => 'abandoned_dreams',
            'Cosa mi rende realmente soddisfatto?' => 'true_satisfaction',
            'Quali periodi della mia vita sono stati più significativi?' => 'most_significant_periods',
            'Quali cambiamenti non ho ancora riconosciuto?' => 'unrecognized_changes',
            'Qual è la storia della mia vita, sulla base di tutto ciò che ho scritto?' => 'life_story',
            'Analizza le mie emozioni ricorrenti e le differenze tra stato dichiarato e racconti' => 'emotions_inner_world',
            'Analizza valori dichiarati e percezione di sé' => 'values_identity',
            'Come è distribuito il tempo e quali sono i periodi di sovraccarico?' => 'time_routines_balance',
            'Quali temi autobiografici, nostalgia e rimpianti ricorrono?' => 'memory_meaning_arc',
        ];

        foreach ($cases as $question => $expectedIntent) {
            $result = new AnswerLifeIntelligenceQuery($journal, $question)->execute();
            $this->assertSame($expectedIntent, $result['intent'], "Mismatch for question: {$question}");
            $this->assertNotEmpty($result['answer_summary']);
            $this->assertNotEmpty($result['qualitative_sections']);
        }

        // Verify declared-vs-narrative gap was captured (logged 'good' mood on 2021-04-10 with anxiety + frustration narrative)
        $emotions = new AnswerLifeIntelligenceQuery($journal, 'Analizza le mie emozioni ricorrenti')->execute();
        $this->assertGreaterThanOrEqual(1, $emotions['deterministic_metrics']['narrative_gaps']);

        // Verify UI renders the 10 autobiographical questions and 8 qualitative lenses
        $response = $this->actingAs($user)->get(route('journal.intelligence.index', [
            'slug' => $journal->slug,
            'q' => 'Qual è la storia della mia vita, sulla base di tutto ciò che ho scritto?',
        ]));
        $response->assertOk();
        $response->assertSee('Autobiographical Arc');
        $response->assertSee('2021');
        $response->assertSee('2026');
    }

    #[Test]
    public function it_paginates_unified_timeline_all_horizon_across_multiple_years(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        // Create entries across 2022, 2024, 2026
        foreach ([2022, 2024, 2026] as $year) {
            for ($day = 1; $day <= 4; $day++) {
                $entry = JournalEntry::factory()->create([
                    'journal_id' => $journal->id,
                    'year' => $year,
                    'month' => 6,
                    'day' => $day,
                ]);
                new LogNotes($user, $entry, "Note from {$year}-06-0{$day}")->execute();
            }
        }

        $page1 = new GetUnifiedLifeTimeline(
            journal: $journal,
            horizon: 'all',
            limit: 5,
            page: 1,
        )->execute();

        $page3 = new GetUnifiedLifeTimeline(
            journal: $journal,
            horizon: 'all',
            limit: 5,
            page: 3,
        )->execute();

        $this->assertSame(12, $page1['total_items']);
        $this->assertSame(3, $page1['last_page']);
        $this->assertSame([2026, 2024, 2022], $page1['available_years']);
        $this->assertCount(5, $page1['items']);
        $this->assertCount(2, $page3['items']);
        $this->assertStringStartsWith('2026-', $page1['items'][0]['date']);
        $this->assertStringStartsWith('2022-', $page3['items'][count($page3['items']) - 1]['date']);
    }

    #[Test]
    public function it_synchronously_updates_has_content_for_llm_writes_and_web_module_updates(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'can_edit_past' => true,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
        ]);

        // 1. LLM write sets has_content synchronously even with Queue::fake()
        $entry = new UpdateJournalEntryForLLM(
            journal: $journal,
            year: 2025,
            month: 3,
            day: 14,
            notes: 'Imported entry via LLM',
            modules: ['mood' => ['mood' => 'good']],
        )->execute();

        $this->assertTrue($entry->fresh()->has_content);

        // 2. Web UI module update via CheckJournalEntry middleware sets has_content synchronously
        $this->actingAs($user)
            ->put(route('journal.entry.mood.update', [
                'slug' => $journal->slug,
                'year' => 2025,
                'month' => 3,
                'day' => 15,
            ]), ['mood' => 'great'])
            ->assertRedirect();

        $uiEntry = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->where('year', 2025)
            ->where('month', 3)
            ->where('day', 15)
            ->firstOrFail();

        $this->assertTrue($uiEntry->has_content);
    }
}
