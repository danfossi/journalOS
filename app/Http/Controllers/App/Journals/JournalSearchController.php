<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Journals;

use App\Actions\SearchJournalEntries;
use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalEntry;
use App\Models\JournalPerson;
use App\Models\JournalTag;
use App\Models\ModuleDayType;
use App\Models\ModuleEnergy;
use App\Models\ModuleHealth;
use App\Models\ModuleHobbies;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModuleSexualActivity;
use App\Models\ModuleWeather;
use App\Models\ModuleWork;
use App\Services\Intelligence\GlobalKnowledgeSearchService;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class JournalSearchController extends Controller
{
    public function index(Request $request, GlobalKnowledgeSearchService $globalSearch): View
    {
        /** @var Journal $journal */
        $journal = $request->attributes->get('journal');

        $peopleInput = $this->parseListParam($request->input('people'));
        $tagsInput = $this->parseListParam($request->input('tags'));

        $search = new SearchJournalEntries(
            journal: $journal,
            query: $this->nullableString($request->input('q')),
            from: $this->nullableString($request->input('from')),
            to: $this->nullableString($request->input('to')),
            mood: $this->nullableString($request->input('mood')),
            energy: $this->nullableString($request->input('energy')),
            health: $this->nullableString($request->input('health')),
            dayType: $this->nullableString($request->input('day_type')),
            workMode: $this->nullableString($request->input('work_mode')),
            workLoad: $this->nullableString($request->input('work_load')),
            workProcrastinated: $this->nullableString($request->input('work_procrastinated')),
            physicalActivity: $this->nullableString($request->input('physical_activity')),
            sexualActivity: $this->nullableString($request->input('sexual_activity')),
            hobbies: $this->nullableString($request->input('hobbies')),
            weather: $this->nullableString($request->input('weather')),
            people: $peopleInput,
            tags: $tagsInput,
            sort: $request->input('sort') === 'oldest' ? 'oldest' : 'newest',
            page: max(1, (int) $request->input('page', 1)),
            perPage: 25,
        )->execute();

        $availableYears = JournalEntry::query()
            ->where('journal_id', $journal->id)
            ->select('year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year')
            ->all();

        $availablePeople = JournalPerson::query()
            ->where('journal_id', $journal->id)
            ->withCount('entries')
            ->orderByDesc('entries_count')
            ->orderBy('name')
            ->limit(200)
            ->pluck('name')
            ->all();

        $availableTags = JournalTag::query()
            ->where('journal_id', $journal->id)
            ->withCount('entries')
            ->orderByDesc('entries_count')
            ->orderBy('name')
            ->limit(200)
            ->pluck('name')
            ->all();

        $crossDomainResults = $globalSearch->searchAllDomains(
            journal: $journal,
            query: $this->nullableString($request->input('q')),
            from: $this->nullableString($request->input('from')),
            to: $this->nullableString($request->input('to')),
        );

        return view('app.journal.search.index', [
            'journal' => $journal,
            'search' => $search,
            'crossDomain' => $crossDomainResults,
            'input' => [
                'q' => $this->nullableString($request->input('q')) ?? '',
                'from' => $this->nullableString($request->input('from')) ?? '',
                'to' => $this->nullableString($request->input('to')) ?? '',
                'mood' => $this->nullableString($request->input('mood')) ?? '',
                'energy' => $this->nullableString($request->input('energy')) ?? '',
                'health' => $this->nullableString($request->input('health')) ?? '',
                'day_type' => $this->nullableString($request->input('day_type')) ?? '',
                'work_mode' => $this->nullableString($request->input('work_mode')) ?? '',
                'work_load' => $this->nullableString($request->input('work_load')) ?? '',
                'work_procrastinated' => $this->nullableString($request->input('work_procrastinated')) ?? '',
                'physical_activity' => $this->nullableString($request->input('physical_activity')) ?? '',
                'sexual_activity' => $this->nullableString($request->input('sexual_activity')) ?? '',
                'hobbies' => $this->nullableString($request->input('hobbies')) ?? '',
                'weather' => $this->nullableString($request->input('weather')) ?? '',
                'people' => implode(', ', $peopleInput),
                'tags' => implode(', ', $tagsInput),
                'sort' => $search['sort'],
            ],
            'options' => [
                'years' => $availableYears,
                'moods' => ModuleMood::MOOD_VALUES,
                'energies' => ModuleEnergy::ENERGY_LEVELS,
                'healths' => ModuleHealth::HEALTH_VALUES,
                'day_types' => ModuleDayType::DAY_TYPES,
                'work_modes' => ModuleWork::WORK_MODES,
                'work_loads' => ModuleWork::WORK_LOADS,
                'physical_activities' => array_merge(['yes', 'no'], ModulePhysicalActivity::ACTIVITY_TYPES),
                'sexual_activities' => array_merge(['yes', 'no'], ModuleSexualActivity::SEXUAL_ACTIVITY_TYPES),
                'hobbies' => array_merge(['yes', 'no'], ModuleHobbies::HOBBY_TYPES),
                'weathers' => ModuleWeather::CONDITIONS,
                'people' => $availablePeople,
                'tags' => $availableTags,
            ],
        ]);
    }

    private function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = mb_trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @return array<int, string>
     */
    private function parseListParam(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(
                array_map(static fn(mixed $item): string => is_string($item) ? mb_trim($item) : '', $value),
                static fn(string $item): bool => $item !== '',
            ));
        }

        if (is_string($value) && mb_trim($value) !== '') {
            return array_values(array_filter(
                array_map(mb_trim(...), preg_split('/[,;\n]+/u', $value) ?: []),
                static fn(string $item): bool => $item !== '',
            ));
        }

        return [];
    }
}
