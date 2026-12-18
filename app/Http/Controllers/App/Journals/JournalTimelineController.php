<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Actions\Intelligence\GetUnifiedLifeTimeline;
use App\Actions\Intelligence\MergeLifeEvents;
use App\Actions\Intelligence\RecordLifeEvent;
use App\Actions\Intelligence\ResolveSourceRecord;
use App\Enums\EventStatus;
use App\Enums\InferenceLevel;
use App\Enums\TemporalPrecision;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\JournalTag;
use App\Models\LifeEvent;
use App\Models\SourceRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\View\View;

final class JournalTimelineController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $horizon = is_string($request->input('horizon')) ? $request->input('horizon') : 'month';
        $groupBy = is_string($request->input('group_by')) ? $request->input('group_by') : 'day';
        $sort = $request->input('sort') === 'oldest' ? 'oldest' : 'newest';
        $minConfidenceRaw = $request->input('min_confidence');
        $minConfidence = is_numeric($minConfidenceRaw) ? (float) $minConfidenceRaw : null;
        $includeModuleItems = $request->input('include_modules', '1') !== '0';
        $page = max(1, (int) $request->input('page', 1));

        $timeline = new GetUnifiedLifeTimeline(
            journal: $journal,
            horizon: $horizon,
            anchorDate: $this->nullableString($request->input('anchor')),
            from: $this->nullableString($request->input('from')),
            to: $this->nullableString($request->input('to')),
            eventType: $this->nullableString($request->input('event_type')),
            module: $this->nullableString($request->input('module')),
            person: $this->nullableString($request->input('person')),
            tag: $this->nullableString($request->input('tag')),
            sourceType: $this->nullableString($request->input('source_type')),
            minConfidence: $minConfidence,
            inferenceLevel: $this->nullableString($request->input('inference_level')),
            status: $this->nullableString($request->input('status')),
            query: $this->nullableString($request->input('q')),
            groupBy: $groupBy,
            sort: $sort,
            includeModuleItems: $includeModuleItems,
            limit: 100,
            page: $page,
        )->execute();

        $people = JournalPerson::query()
            ->where('journal_id', $journal->id)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        $tags = JournalTag::query()
            ->where('journal_id', $journal->id)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        $sourceTypes = SourceRecord::query()
            ->where('journal_id', $journal->id)
            ->distinct()
            ->orderBy('source_type')
            ->pluck('source_type')
            ->all();

        if (!in_array('journal_entry', $sourceTypes, true)) {
            $sourceTypes[] = 'journal_entry';
            sort($sourceTypes);
        }

        return view('app.journal.timeline.index', [
            'journal' => $journal,
            'timeline' => $timeline,
            'input' => [
                'horizon' => $timeline['horizon'],
                'anchor' => $timeline['anchor_date'],
                'from' => $timeline['from'],
                'to' => $timeline['to'],
                'event_type' => $this->nullableString($request->input('event_type')) ?? '',
                'module' => $this->nullableString($request->input('module')) ?? '',
                'person' => $this->nullableString($request->input('person')) ?? '',
                'tag' => $this->nullableString($request->input('tag')) ?? '',
                'source_type' => $this->nullableString($request->input('source_type')) ?? '',
                'min_confidence' => $minConfidence !== null ? (string) $minConfidence : '',
                'inference_level' => $this->nullableString($request->input('inference_level')) ?? '',
                'status' => $this->nullableString($request->input('status')) ?? '',
                'q' => $this->nullableString($request->input('q')) ?? '',
                'group_by' => $timeline['group_by'],
                'sort' => $timeline['sort'],
                'include_modules' => $includeModuleItems ? '1' : '0',
            ],
            'options' => [
                'event_types' => LifeEvent::EVENT_TYPES,
                'modules' => ['notes', 'physical_activity', 'travel', 'hobbies', 'work', 'social_events', 'shopping', 'health', 'sleep', 'meals'],
                'people' => $people,
                'tags' => $tags,
                'source_types' => $sourceTypes,
                'inference_levels' => array_map(static fn(InferenceLevel $l): string => $l->value, InferenceLevel::cases()),
                'statuses' => array_map(static fn(EventStatus $s): string => $s->value, EventStatus::cases()),
                'precisions' => array_map(static fn(TemporalPrecision $p): string => $p->value, TemporalPrecision::cases()),
            ],
        ]);
    }

    public function storeEvent(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'event_type' => ['required', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:5000'],
            'event_date' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'temporal_precision' => ['nullable', 'string', 'in:exact,hour,day,approximate,month,year,unknown'],
            'date_uncertainty' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'in:planned,actual,reported,inferred,cancelled'],
            'people_csv' => ['nullable', 'string', 'max:1000'],
            'location' => ['nullable', 'string', 'max:255'],
            'source_type' => ['nullable', 'string', 'max:64'],
            'source_identifier' => ['nullable', 'string', 'max:255'],
            'evidence_excerpt' => ['nullable', 'string', 'max:2000'],
        ]);

        $date = Date::parse($validated['event_date']);
        $entry = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->where('year', $date->year)
            ->where('month', $date->month)
            ->where('day', $date->day)
            ->first();

        $people = [];
        if (isset($validated['people_csv']) && mb_trim($validated['people_csv']) !== '') {
            $names = preg_split('/[,;\n]+/u', $validated['people_csv']) ?: [];
            foreach ($names as $name) {
                $clean = mb_trim($name);
                if ($clean !== '') {
                    $people[] = $clean;
                }
            }
        }
        $locations = [];
        if (isset($validated['location']) && mb_trim($validated['location']) !== '') {
            $locations[] = mb_trim($validated['location']);
        }

        $sourceRecord = null;
        if (isset($validated['source_type']) && mb_trim($validated['source_type']) !== '') {
            $rawSourceType = mb_strtolower(mb_trim($validated['source_type']));
            $resolvedType = in_array($rawSourceType, SourceRecord::SOURCE_TYPES, true) ? $rawSourceType : 'other';
            $identifier = isset($validated['source_identifier']) && mb_trim($validated['source_identifier']) !== ''
                ? mb_trim($validated['source_identifier'])
                : sprintf('ui:%s:%s', $date->format('Y-m-d'), uniqid('', true));

            $sourceRecord = new ResolveSourceRecord(
                journal: $journal,
                sourceType: $resolvedType,
                sourceIdentifier: $identifier,
                sourceTimestamp: $date,
                title: $validated['name'],
                excerpt: $validated['evidence_excerpt'] ?? null,
            )->execute();
        }

        new RecordLifeEvent(
            journal: $journal,
            eventType: $validated['event_type'],
            name: $validated['name'],
            description: $validated['description'] ?? null,
            entry: $entry,
            eventDate: $validated['event_date'],
            durationMinutes: isset($validated['duration_minutes']) ? (int) $validated['duration_minutes'] : null,
            temporalPrecision: $validated['temporal_precision'] ?? TemporalPrecision::Day,
            dateUncertainty: $validated['date_uncertainty'] ?? null,
            status: $validated['status'] ?? EventStatus::Actual,
            inferenceLevel: InferenceLevel::Observed,
            confidence: 1.0,
            extractionMethod: 'manual_ui',
            sourceRecord: $sourceRecord,
            evidenceExcerpt: $validated['evidence_excerpt'] ?? null,
            people: $people,
            locations: $locations,
        )->execute();

        return back()->with('status', __('Life event recorded'));
    }

    public function mergeEvents(Request $request): RedirectResponse
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $validated = $request->validate([
            'target_event_id' => ['required', 'integer'],
            'duplicate_event_id' => ['required', 'integer', 'different:target_event_id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $target = LifeEvent::query()->where('journal_id', $journal->id)->findOrFail((int) $validated['target_event_id']);
        $duplicate = LifeEvent::query()->where('journal_id', $journal->id)->findOrFail((int) $validated['duplicate_event_id']);

        new MergeLifeEvents(
            sourceEvent: $duplicate,
            targetEvent: $target,
            actor: $request->user(),
            reason: $validated['reason'] ?? 'Merged from unified timeline',
        )->execute();

        return back()->with('status', __('Events fused (reversible merge preserved)'));
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = mb_trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
