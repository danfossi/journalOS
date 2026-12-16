<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\LogHobbies;
use App\Actions\LogNotes;
use App\Actions\LogPeopleTags;
use App\Actions\LogPhysicalActivity;
use App\Actions\SearchJournalEntries;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleDayType;
use App\Models\ModuleEnergy;
use App\Models\ModuleHealth;
use App\Models\ModuleMood;
use App\Models\ModuleSexualActivity;
use App\Models\ModuleWeather;
use App\Models\ModuleWork;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SearchJournalEntriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    #[Test]
    public function it_searches_notes_via_fts5_with_highlighted_snippets_and_combinable_filters(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $entry1 = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2025,
            'month' => 5,
            'day' => 10,
        ]);
        new LogNotes($user, $entry1, 'Serata incredibile al concerto di Milano con Marco. Ho anche risolto una emergenza-server.')->execute();
        ModuleMood::factory()->create(['journal_entry_id' => $entry1->id, 'mood' => 'great']);
        ModuleEnergy::factory()->create(['journal_entry_id' => $entry1->id, 'energy' => 'high']);
        ModuleHealth::factory()->create(['journal_entry_id' => $entry1->id, 'health' => 'good']);
        ModuleDayType::factory()->create(['journal_entry_id' => $entry1->id, 'day_type' => 'weekend']);
        ModuleWork::factory()->create([
            'journal_entry_id' => $entry1->id,
            'worked' => 'yes',
            'work_mode' => 'remote',
            'work_load' => 'heavy',
            'work_procrastinated' => 'no',
        ]);
        ModuleWeather::factory()->create(['journal_entry_id' => $entry1->id, 'condition' => 'sunny']);
        ModuleSexualActivity::factory()->create([
            'journal_entry_id' => $entry1->id,
            'had_sexual_activity' => 'yes',
            'sexual_activity_type' => 'with-partner',
        ]);
        new LogPhysicalActivity($user, $entry1, 'yes', null, 'intense', ['weights', 'motorsport'], 75)->execute();
        new LogHobbies($user, $entry1, 'yes', ['concerts_live', 'tech_homelab'], 120, 'high')->execute();
        new LogPeopleTags($user, $entry1, people: ['Marco', 'Sara'], tags: ['concerto', 'emergenza-server'])->execute();

        $entry2 = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2024,
            'month' => 11,
            'day' => 2,
        ]);
        new LogNotes($user, $entry2, 'Giornata piovosa in ufficio, nessun concerto.')->execute();
        ModuleMood::factory()->create(['journal_entry_id' => $entry2->id, 'mood' => 'bad']);
        ModuleWork::factory()->create([
            'journal_entry_id' => $entry2->id,
            'worked' => 'yes',
            'work_mode' => 'on-site',
            'work_load' => 'medium',
            'work_procrastinated' => 'yes',
        ]);
        ModuleWeather::factory()->create(['journal_entry_id' => $entry2->id, 'condition' => 'rain']);

        // Full-text search matches both entries containing "concerto" sorted newest first
        $fullText = new SearchJournalEntries(
            journal: $journal,
            query: 'CONCERTO',
        )->execute();

        $this->assertSame(2, $fullText['total']);
        $this->assertSame('2025-05-10', $fullText['results'][0]['date']);
        $this->assertSame('2024-11-02', $fullText['results'][1]['date']);
        $this->assertStringContainsString('<mark', (string) $fullText['results'][0]['snippet_html']);

        // Sort oldest first
        $oldest = new SearchJournalEntries(
            journal: $journal,
            query: 'concerto',
            sort: 'oldest',
        )->execute();
        $this->assertSame('2024-11-02', $oldest['results'][0]['date']);

        // Combinable multi-filter search
        $combined = new SearchJournalEntries(
            journal: $journal,
            query: 'emergenza-server',
            from: '2025-01-01',
            to: '2025-12-31',
            mood: 'great',
            energy: 'high',
            health: 'good',
            dayType: 'weekend',
            workMode: 'remote',
            workLoad: 'heavy',
            workProcrastinated: 'no',
            physicalActivity: 'motorsport',
            sexualActivity: 'with-partner',
            hobbies: 'concerts_live',
            weather: 'sunny',
            people: ['marco'],
            tags: ['#emergenza-server'],
        )->execute();

        $this->assertSame(1, $combined['total']);
        $this->assertSame('2025-05-10', $combined['results'][0]['date']);
        $this->assertSame(['Marco', 'Sara'], $combined['results'][0]['badges']['people']);
        $this->assertSame(['concerto', 'emergenza-server'], $combined['results'][0]['badges']['tags']);
    }

    #[Test]
    public function it_rejects_invalid_date_range(): void
    {
        $this->expectException(ValidationException::class);

        $journal = Journal::factory()->create();

        new SearchJournalEntries(
            journal: $journal,
            from: '2026-05-10',
            to: '2026-05-01',
        )->execute();
    }
}
