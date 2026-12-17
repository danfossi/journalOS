<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Actions\Intelligence\RecordLifeEvent;
use App\Actions\Intelligence\ResolveSourceRecord;
use App\Actions\Intelligence\StoreJournalAttachment;
use App\Actions\Reports\GenerateHistoricalReport;
use App\Actions\Tracking\LogHealthMetric;
use App\Actions\Tracking\LogNutritionItem;
use App\Actions\Tracking\LogSocialInteraction;
use App\Actions\Tracking\ManageGoal;
use App\Enums\EventStatus;
use App\Enums\InferenceLevel;
use App\Enums\LlmAccessMode;
use App\Enums\TemporalPrecision;
use App\Models\HistoricalReport;
use App\Models\HistoricalReportVersion;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSleep;
use App\Models\ModuleWork;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Covers ALL 14 Phase 10 Acceptance Tests (A through N) plus authorization and MCP/HTTP APIs.
 */
final class HistoricalLifeReportAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function acceptance_tests_a_through_j_and_n_complete_year_reproducibility_immutability_and_provenance(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $other = User::factory()->create();

        $journal = Journal::factory()->create([
            'user_id' => $owner->id,
            'name' => 'Master Life Archive',
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'reports-llm-key',
        ]);

        // Populate realistic multi-source day on 2026-04-14 (Acceptance B, C, D, F, N)
        $entryDay = JournalEntry::factory()->create([
            'journal_id' => $journal->id,
            'year' => 2026,
            'month' => 4,
            'day' => 14,
        ]);
        ModuleMood::factory()->create(['journal_entry_id' => $entryDay->id, 'mood' => 'great']);
        ModuleSleep::factory()->create(['journal_entry_id' => $entryDay->id, 'sleep_duration_in_minutes' => '480', 'sleep_quality' => 'great']);
        ModulePhysicalActivity::factory()->create([
            'journal_entry_id' => $entryDay->id,
            'has_done_physical_activity' => 'yes',
            'activity_type' => 'running',
            'activity_types' => ['running'],
            'duration_minutes' => '55',
        ]);
        ModuleWork::factory()->create([
            'journal_entry_id' => $entryDay->id,
            'worked' => 'yes',
            'work_mode' => 'remote',
            'work_load' => 'medium',
            'focus_minutes' => '180',
            'tasks_completed' => '5',
        ]);

        // Additional days in May 2026 (leaves Jan-Mar & Jun-Dec missing -> Acceptance E!)
        for ($day = 1; $day <= 6; $day++) {
            $e = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => 2026,
                'month' => 5,
                'day' => $day,
            ]);
            ModuleMood::factory()->create(['journal_entry_id' => $e->id, 'mood' => $day % 2 === 0 ? 'good' : 'okay']);
            ModuleSleep::factory()->create(['journal_entry_id' => $e->id, 'sleep_duration_in_minutes' => '420']);
            ModulePhysicalActivity::factory()->create([
                'journal_entry_id' => $e->id,
                'has_done_physical_activity' => $day <= 3 ? 'yes' : 'no',
                'activity_type' => $day <= 3 ? 'running' : null,
                'activity_types' => $day <= 3 ? ['running'] : null,
                'duration_minutes' => $day <= 3 ? '40' : '0',
            ]);
        }

        // Two distinct sources describing the SAME real-world dinner on 2026-04-14 (must fuse -> 1 event!)
        // Source timestamp intentionally differs from event_date (Acceptance N!)
        $srcWa = new ResolveSourceRecord($journal, 'whatsapp', 'wa-dinner-414', '2026-04-15 09:30:00', 'WhatsApp recap')->execute();
        $srcCal = new ResolveSourceRecord($journal, 'calendar', 'cal-dinner-414', '2026-04-12 10:00:00', 'Calendar invite')->execute();

        $evRes = new RecordLifeEvent(
            journal: $journal,
            eventType: 'dinner',
            name: 'Birthday Dinner at Osteria',
            description: 'Celebrated with friends',
            entry: $entryDay,
            eventDate: '2026-04-14',
            temporalPrecision: TemporalPrecision::Day,
            status: EventStatus::Actual,
            inferenceLevel: InferenceLevel::Extracted,
            confidence: 0.95,
            sourceRecord: $srcWa,
            evidenceExcerpt: 'Amazing pasta last night!',
            people: ['Marco', 'Sara'],
            locations: ['Osteria Brera'],
        )->execute();

        new RecordLifeEvent(
            journal: $journal,
            eventType: 'dinner',
            name: 'Birthday Dinner at Osteria',
            entry: $entryDay,
            eventDate: '2026-04-14',
            status: EventStatus::Actual,
            inferenceLevel: InferenceLevel::Extracted,
            confidence: 0.92,
            sourceRecord: $srcCal,
            evidenceExcerpt: 'Reservation 20:30',
            people: ['Marco', 'Sara'],
            locations: ['Osteria Brera'],
        )->execute();

        $dinnerEvent = $evRes['event'];

        // Retrospective event recorded in 2026 about an event that happened in 2024 (Acceptance N!)
        new RecordLifeEvent(
            journal: $journal,
            eventType: 'trip',
            name: 'Retrospective Memory of 2024 Trip',
            eventDate: '2024-08-10',
            temporalPrecision: TemporalPrecision::Approximate,
            dateUncertainty: 'mid-August 2024',
            status: EventStatus::Reported,
            inferenceLevel: InferenceLevel::Extracted,
            confidence: 0.8,
        )->execute();

        // Measured vs Estimated records (Acceptance D!)
        new LogHealthMetric($journal, 'hrv', 66.0, 'ms', $entryDay, '2026-04-14 07:00:00', 'Garmin', 'rmssd', 'measured')->execute();
        new LogNutritionItem($journal, 'Pasta Carbonara', 'dinner', $entryDay, '2026-04-14 21:00:00', 820.0, 28.0, 90.0, 34.0, 4.0, null, 'measured', 'photo')->execute();
        new LogSocialInteraction($journal, 'Marco', 'meal', 'in_person', $entryDay, 120, 'mutual', 'Birthday', 'Dinner', '2026-04-14 20:30:00', $srcWa)->execute();
        ManageGoal::create($journal, ['title' => 'Run Half Marathon', 'category' => 'fitness', 'target_value' => 21.1, 'current_value' => 15.0, 'unit' => 'km']);

        // Real 2x2 valid 8-bit RGB PNG binary attached to dinner event (Acceptance F!)
        $pngBinary = $this->makeTinyPngBinary();
        new StoreJournalAttachment(
            journal: $journal,
            fileOrBinary: $pngBinary,
            filename: 'dinner-photo.png',
            mimeType: 'image/png',
            entry: $entryDay,
            lifeEvent: $dinnerEvent,
            sourceRecord: $srcWa,
            caption: 'Table toast at Osteria Brera',
            takenAt: Date::parse('2026-04-14 21:15:00'),
            sourceReference: 'camera:img-414',
        )->execute();

        // Generate Complete 2026 Report (Acceptance A) via Web Controller
        $this->actingAs($owner)
            ->post(route('journal.reports.store', ['slug' => $journal->slug]), [
                'title' => 'Complete 2026 Life Archive',
                'period_type' => 'custom',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'timezone' => 'Europe/Rome',
                'output_format' => 'both',
                'detail_level' => 'complete',
                'include_evidence' => '1',
                'include_statistics' => '1',
                'include_charts' => '1',
                'include_photos' => '1',
                'include_sources' => '1',
                'enabled_sections' => HistoricalReport::ALL_SECTIONS,
            ])
            ->assertRedirect();

        $report = HistoricalReport::query()->where('journal_id', $journal->id)->firstOrFail();
        $v1 = HistoricalReportVersion::query()->where('historical_report_id', $report->id)->where('version_number', 1)->firstOrFail();

        $this->assertSame(HistoricalReportVersion::STATUS_COMPLETED, $v1->status);
        $this->assertSame(100, $v1->progress_pct);
        $this->assertNotNull($v1->pdf_path);
        $this->assertNotNull($v1->json_path);
        Storage::disk('local')->assertExists($v1->pdf_path);
        Storage::disk('local')->assertExists($v1->json_path);

        // Acceptance H: Validate PDF structure (A4 MediaBox, %PDF-1.4, %%EOF, embedded XObject image)
        $v1Pdf = (string) Storage::disk('local')->get($v1->pdf_path);
        $this->assertStringStartsWith('%PDF-1.4', $v1Pdf);
        $this->assertStringContainsString('%%EOF', $v1Pdf);
        $this->assertStringContainsString('/MediaBox [0 0 595.28 841.89]', $v1Pdf);
        $this->assertStringContainsString('/Subtype /Image', $v1Pdf);

        // Load JSON dataset for exact deterministic assertions
        /** @var array<string, mixed> $datasetV1 */
        $datasetV1 = json_decode((string) Storage::disk('local')->get($v1->json_path), true);

        // Acceptance A: All 13 sections present
        $this->assertSame(HistoricalReport::ALL_SECTIONS, array_keys($datasetV1['sections']));

        // Acceptance B: Reconstruct 2026-04-14 — 1 fused event (NOT 2!), both sources, people, photo linked!
        $eventsInReport = $datasetV1['sections']['historical_events']['records'];
        $this->assertCount(1, $eventsInReport);
        $this->assertSame('Birthday Dinner at Osteria', $eventsInReport[0]['name']);
        $this->assertCount(2, $eventsInReport[0]['sources']);
        $this->assertEqualsCanonicalizing(['Marco', 'Sara'], $eventsInReport[0]['people']);

        // Acceptance N: event_date != source_timestamp and retrospective 2024 event kept separate!
        $this->assertSame('2026-04-14', $eventsInReport[0]['event_date']);
        $this->assertStringStartsWith('2026-04-15', (string) $eventsInReport[0]['sources'][0]['source_timestamp']);
        $retro = $datasetV1['chronology']['retrospective_records_outside_period'];
        $this->assertCount(1, $retro);
        $this->assertSame('2024-08-10', $retro[0]['event_date']);

        // Acceptance C: Independent DB verification of annual totals
        $expectedEntries = JournalEntry::query()->where('journal_id', $journal->id)->where('year', 2026)->count();
        $this->assertSame($expectedEntries, $datasetV1['executive_summary']['key_totals']['entries_count']);
        $this->assertSame(4, $datasetV1['executive_summary']['key_totals']['workout_days']);
        $this->assertSame(175, $datasetV1['executive_summary']['key_totals']['total_workout_minutes']);

        // Acceptance D: Estimated vs observed/measured explicitly distinguishable
        $this->assertSame('measured', $datasetV1['sections']['health_fitness']['records']['metrics'][0]['measurement_kind']);
        $this->assertSame('estimated', $datasetV1['sections']['sleep_nutrition']['records']['nutrition_items'][0]['measurement_kind']);

        // Acceptance E: Missing months & incomplete days disclosed
        $this->assertContains('2026-01', $datasetV1['data_completeness']['missing_months']);
        $this->assertContains('2026-04', $datasetV1['data_completeness']['incomplete_months']);
        $this->assertSame(7, $datasetV1['data_completeness']['observed_days']);
        $this->assertSame(358, $datasetV1['data_completeness']['missing_days']);

        // Acceptance F: Photographs associated with events
        $photos = $datasetV1['sections']['photos_attachments']['records'];
        $this->assertCount(1, $photos);
        $this->assertSame($dinnerEvent->id, $photos[0]['life_event_id']);
        $this->assertSame('Birthday Dinner at Osteria', $photos[0]['life_event_name']);

        // Acceptance G: Every narrative statement across executive summary & all 13 sections has supporting evidence
        foreach ($datasetV1['executive_summary']['claims'] as $claim) {
            $this->assertTrue($claim['validated']);
            $this->assertNotEmpty($claim['supporting_refs']);
        }
        foreach ($datasetV1['sections'] as $sec) {
            foreach ($sec['narratives'] as $nar) {
                $this->assertTrue($nar['validated']);
                $this->assertNotEmpty($nar['supporting_refs']);
            }
        }

        // Acceptance J & I: Mutate underlying journal AFTER v1, then regenerate -> v1 remains immutable & accessible!
        $entryDay->moduleMood?->update(['mood' => 'terrible']);
        $newEntry = JournalEntry::factory()->create(['journal_id' => $journal->id, 'year' => 2026, 'month' => 7, 'day' => 1]);
        ModuleMood::factory()->create(['journal_entry_id' => $newEntry->id, 'mood' => 'great']);

        $this->actingAs($owner)
            ->post(route('journal.reports.regenerate', ['slug' => $journal->slug, 'report' => $report->id]))
            ->assertRedirect();

        $v1Fresh = $v1->fresh();
        $v2 = HistoricalReportVersion::query()->where('historical_report_id', $report->id)->where('version_number', 2)->firstOrFail();

        $this->assertSame(HistoricalReportVersion::STATUS_COMPLETED, $v2->status);
        $this->assertNotSame($v1Fresh?->pdf_path, $v2->pdf_path);
        $this->assertNotSame($v1Fresh?->dataset_snapshot_hash, $v2->dataset_snapshot_hash);

        // v1 JSON still has original 7 entries; v2 JSON has 8 entries!
        $v1AfterJson = json_decode((string) Storage::disk('local')->get((string) $v1Fresh?->json_path), true);
        $v2AfterJson = json_decode((string) Storage::disk('local')->get((string) $v2->json_path), true);
        $this->assertSame(7, $v1AfterJson['executive_summary']['key_totals']['entries_count']);
        $this->assertSame(8, $v2AfterJson['executive_summary']['key_totals']['entries_count']);

        // Owner can preview/download v1 and v2; other user gets 404!
        $this->actingAs($owner)
            ->get(route('journal.reports.pdf', ['slug' => $journal->slug, 'report' => $report->id, 'version' => 1]))
            ->assertOk();
        $this->actingAs($owner)
            ->get(route('journal.reports.json', ['slug' => $journal->slug, 'report' => $report->id, 'version' => 1]))
            ->assertOk();
        $this->actingAs($other)
            ->get(route('journal.reports.pdf', ['slug' => $journal->slug, 'report' => $report->id, 'version' => 1]))
            ->assertNotFound();
        $this->actingAs($other)
            ->get(route('journal.reports.index', ['slug' => $journal->slug]))
            ->assertNotFound();
    }

    #[Test]
    public function acceptance_tests_k_l_and_m_empty_sections_custom_non_2026_range_and_large_dataset(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $journal = Journal::factory()->create([
            'user_id' => $user->id,
            'has_llm_access' => true,
            'llm_access_mode' => LlmAccessMode::READ_WRITE,
            'llm_access_key' => 'reports-bulk-key',
        ]);

        // Acceptance M: Completely empty journal STILL produces all 13 sections with explicit unavailable notices!
        $emptyReport = GenerateHistoricalReport::createConfiguration($journal, [
            'start_date' => '2022-01-01',
            'end_date' => '2022-03-31',
            'output_format' => 'both',
        ], $user);
        $emptyVer = GenerateHistoricalReport::generateNewVersion($emptyReport);

        $emptyJson = json_decode((string) Storage::disk('local')->get((string) $emptyVer->json_path), true);
        $this->assertCount(13, $emptyJson['sections']);
        foreach ($emptyJson['sections'] as $sec) {
            $this->assertFalse($sec['has_data']);
            $this->assertNotNull($sec['empty_notice']);
        }

        // Acceptance K & L: Large non-2026 dataset (250 entries across 2023) generates cleanly within memory budget
        $start = Date::create(2023, 1, 1);
        for ($i = 0; $i < 250; $i++) {
            $d = $start->copy()->addDays($i);
            $e = JournalEntry::factory()->create([
                'journal_id' => $journal->id,
                'year' => $d->year,
                'month' => $d->month,
                'day' => $d->day,
            ]);
            ModuleMood::factory()->create(['journal_entry_id' => $e->id, 'mood' => 'good']);
        }

        $memBefore = memory_get_usage(true);
        $largeReport = GenerateHistoricalReport::createConfiguration($journal, [
            'title' => '2023 Multi-Month Archive',
            'period_type' => 'custom',
            'start_date' => '2023-01-01',
            'end_date' => '2023-12-31',
            'output_format' => 'both',
        ], $user);
        $largeVer = GenerateHistoricalReport::generateNewVersion($largeReport);
        $memDeltaMb = (memory_get_usage(true) - $memBefore) / (1024 * 1024);

        $this->assertSame(HistoricalReportVersion::STATUS_COMPLETED, $largeVer->status);
        $this->assertLessThan(64.0, $memDeltaMb);

        $largeJson = json_decode((string) Storage::disk('local')->get((string) $largeVer->json_path), true);
        $this->assertSame('2023-01-01', $largeJson['metadata']['start_date']);
        $this->assertSame(250, $largeJson['executive_summary']['key_totals']['entries_count']);

        // LLM HTTP & MCP report endpoints work seamlessly
        $this->getJson('/llm/reports-bulk-key/reports')
            ->assertOk()
            ->assertJsonCount(2, 'reports');

        $mcp = $this->postJson('/llm/reports-bulk-key/mcp', [
            'jsonrpc' => '2.0',
            'id' => 21,
            'method' => 'tools/call',
            'params' => [
                'name' => 'list_reports',
                'arguments' => [],
            ],
        ]);
        $mcp->assertOk()->assertJsonPath('result.isError', false);
        $this->assertStringContainsString('2023 Multi-Month Archive', (string) $mcp->json('result.content.0.text'));
    }

    /**
     * Builds a valid 2x2 8-bit RGB PNG binary in pure PHP (zero GD dependency).
     */
    private function makeTinyPngBinary(): string
    {
        $chunk = static function (string $type, string $data): string {
            return pack('N', mb_strlen($data, '8bit')) . $type . $data . pack('N', crc32($type . $data));
        };

        $ihdr = pack('NNCCCCC', 2, 2, 8, 2, 0, 0, 0);
        // 2 rows, each prefixed with filter byte 0 + 2 RGB pixels (6 bytes)
        $rawScanlines = "\x00\xFF\x00\x00\x00\xFF\x00" . "\x00\x00\x00\xFF\xFF\xFF\x00";
        $idat = (string) gzcompress($rawScanlines, 6);

        return "\x89PNG\r\n\x1A\n" . $chunk('IHDR', $ihdr) . $chunk('IDAT', $idat) . $chunk('IEND', '');
    }
}
