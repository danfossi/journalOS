<?php

declare(strict_types=1);

namespace Tests\Unit\Actions\Intelligence;

use App\Actions\Intelligence\GetUnifiedLifeTimeline;
use App\Actions\Intelligence\RecordLifeEvent;
use App\Actions\Intelligence\ResolveSourceRecord;
use App\Enums\EventStatus;
use App\Enums\InferenceLevel;
use App\Enums\TemporalPrecision;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModulePhysicalActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class GetUnifiedLifeTimelineTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function multi_source_event_appears_once_with_all_sources_and_no_duplicate_module_item(): void
    {
        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
        ]);

        $entry = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 5,
            'day' => 12,
        ]);

        ModulePhysicalActivity::factory()->create([
            'journal_entry_id' => $entry->id,
            'has_done_physical_activity' => 'yes',
            'activity_type' => 'running',
            'activity_types' => ['running'],
            'duration_minutes' => 45,
        ]);

        $src1 = new ResolveSourceRecord($journal, 'wearable', 'act-901')->execute();
        $src2 = new ResolveSourceRecord($journal, 'photo', 'img-901')->execute();

        new RecordLifeEvent(
            journal: $journal,
            eventType: 'workout',
            name: 'Morning Run at Sempione Park',
            entry: $entry,
            eventDate: '2026-05-12',
            durationMinutes: 45,
            temporalPrecision: TemporalPrecision::Exact,
            status: EventStatus::Actual,
            inferenceLevel: InferenceLevel::Extracted,
            confidence: 0.95,
            sourceRecord: $src1,
            evidenceExcerpt: '7.5km in 45 min',
            people: ['Marco'],
            locations: ['Sempione Park'],
            relatedModules: ['physical_activity'],
        )->execute();

        // Second source describing same real-world workout with matching entity fuses automatically
        new RecordLifeEvent(
            journal: $journal,
            eventType: 'workout',
            name: 'Morning Run at Sempione Park',
            entry: $entry,
            eventDate: '2026-05-12',
            confidence: 0.9,
            sourceRecord: $src2,
            evidenceExcerpt: 'Photo at park gate',
            people: ['Marco'],
            locations: ['Sempione Park'],
            relatedModules: ['physical_activity'],
        )->execute();

        // Uncertain date event
        new RecordLifeEvent(
            journal: $journal,
            eventType: 'trip',
            name: 'Weekend near Lake Como',
            eventDate: '2026-05-20',
            temporalPrecision: TemporalPrecision::Approximate,
            dateUncertainty: 'sometime mid-May',
            inferenceLevel: InferenceLevel::Inferred,
            confidence: 0.65,
        )->execute();

        $timeline = new GetUnifiedLifeTimeline(
            journal: $journal,
            horizon: 'month',
            anchorDate: '2026-05-15',
            groupBy: 'day',
        )->execute();

        $this->assertSame(2, $timeline['structured_event_count']);
        $this->assertSame(0, $timeline['module_item_count']);
        $this->assertSame(1, $timeline['multi_source_event_count']);
        $this->assertSame(1, $timeline['uncertain_event_count']);

        $workoutItem = collect($timeline['items'])->firstWhere('title', 'Morning Run at Sempione Park');
        $this->assertNotNull($workoutItem);
        $this->assertSame(2, $workoutItem['source_count']);

        // Filter by confidence & source
        $filtered = new GetUnifiedLifeTimeline(
            journal: $journal,
            horizon: 'month',
            anchorDate: '2026-05-15',
            sourceType: 'photo',
            minConfidence: 0.85,
            person: 'Marco',
        )->execute();

        $this->assertSame(1, $filtered['total_items']);
        $this->assertSame('Morning Run at Sempione Park', $filtered['items'][0]['title']);
    }
}
