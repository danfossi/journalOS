<?php

declare(strict_types=1);

namespace App\Actions;

use App\Helpers\TextSanitizer;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class SearchJournalEntries
{
    private const array YES_NO = ['yes', 'no'];

    /**
     * @param  array<int, string>  $people
     * @param  array<int, string>  $tags
     */
    public function __construct(
        private Journal $journal,
        private ?string $query = null,
        private ?string $from = null,
        private ?string $to = null,
        private ?string $mood = null,
        private ?string $energy = null,
        private ?string $health = null,
        private ?string $dayType = null,
        private ?string $workMode = null,
        private ?string $workLoad = null,
        private ?string $workProcrastinated = null,
        private ?string $physicalActivity = null,
        private ?string $sexualActivity = null,
        private ?string $hobbies = null,
        private ?string $weather = null,
        private array $people = [],
        private array $tags = [],
        private string $sort = 'newest',
        private int $page = 1,
        private int $perPage = 25,
    ) {}

    /**
     * @return array{
     *   total: int,
     *   page: int,
     *   per_page: int,
     *   last_page: int,
     *   sort: string,
     *   filters: array<string, mixed>,
     *   results: array<int, array<string, mixed>>
     * }
     */
    public function execute(): array
    {
        $normalized = $this->validateAndNormalize();
        $page = max(1, $this->page);
        $perPage = max(1, min(100, $this->perPage));
        $direction = $normalized['sort'] === 'oldest' ? 'asc' : 'desc';

        $builder = JournalEntry::query()
            ->where('journal_id', $this->journal->id);

        if ($normalized['from_int'] !== null) {
            $builder->whereRaw('(year * 10000 + month * 100 + day) >= ?', [$normalized['from_int']]);
        }

        if ($normalized['to_int'] !== null) {
            $builder->whereRaw('(year * 10000 + month * 100 + day) <= ?', [$normalized['to_int']]);
        }

        foreach ($normalized['people'] as $personNorm) {
            $builder->whereHas('people', static function (Builder $q) use ($personNorm): void {
                $q->where('normalized_name', $personNorm);
            });
        }

        foreach ($normalized['tags'] as $tagNorm) {
            $builder->whereHas('tags', static function (Builder $q) use ($tagNorm): void {
                $q->where('normalized_name', $tagNorm);
            });
        }

        if ($normalized['query'] !== null) {
            $this->applyNotesFullTextPreFilter($builder, $normalized['query']);
        }

        $this->applyModuleExistencePreFilters($builder, $normalized);

        $builder
            ->orderBy('year', $direction)
            ->orderBy('month', $direction)
            ->orderBy('day', $direction);

        $relations = [
            'richTextNotes',
            'moduleMood',
            'moduleEnergy',
            'moduleHealth',
            'moduleDayType',
            'moduleWork',
            'modulePhysicalActivity',
            'moduleSexualActivity',
            'moduleHobbies',
            'moduleWeather',
            'people',
            'tags',
        ];

        $needsPhpFiltering = $this->needsPhpFiltering($normalized);

        if (!$needsPhpFiltering) {
            $total = (clone $builder)->count();
            $lastPage = max(1, (int) ceil($total / $perPage));
            $entries = $builder
                ->with($relations)
                ->forPage($page, $perPage)
                ->get();

            $items = $entries->map(
                fn(JournalEntry $entry): array => $this->formatEntry($entry, $normalized['query_tokens']),
            )->all();

            return [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => $lastPage,
                'sort' => $normalized['sort'],
                'filters' => $normalized['active_filters'],
                'results' => $items,
            ];
        }

        $candidates = $builder->with($relations)->get();
        $matched = [];

        foreach ($candidates as $entry) {
            if ($this->matchesEntry($entry, $normalized)) {
                $matched[] = $entry;
            }
        }

        $total = count($matched);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;
        $pageEntries = array_slice($matched, $offset, $perPage);

        $items = array_map(
            fn(JournalEntry $entry): array => $this->formatEntry($entry, $normalized['query_tokens']),
            $pageEntries,
        );

        return [
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'sort' => $normalized['sort'],
            'filters' => $normalized['active_filters'],
            'results' => $items,
        ];
    }

    /**
     * Format search results into clean Markdown for LLM HTTP & MCP responses.
     *
     * @param  array{
     *   total: int,
     *   page: int,
     *   per_page: int,
     *   last_page: int,
     *   sort: string,
     *   filters: array<string, mixed>,
     *   results: array<int, array<string, mixed>>
     * }  $payload
     */
    public static function toMarkdown(Journal $journal, array $payload): string
    {
        $lines = [];
        $lines[] = sprintf('# Search Results — %s', $journal->name);
        $lines[] = sprintf(
            'Total matches: %d (page %d of %d, sorted %s)',
            $payload['total'],
            $payload['page'],
            $payload['last_page'],
            $payload['sort'],
        );

        if ($payload['filters'] !== []) {
            $filterParts = [];
            foreach ($payload['filters'] as $key => $val) {
                $rendered = is_array($val) ? implode(', ', $val) : (string) $val;
                $filterParts[] = sprintf('%s=`%s`', $key, $rendered);
            }
            $lines[] = 'Active filters: ' . implode(' · ', $filterParts);
        }

        $lines[] = '';

        if ($payload['results'] === []) {
            $lines[] = '_No matching entries found._';

            return implode("\n", $lines) . "\n";
        }

        foreach ($payload['results'] as $item) {
            $lines[] = sprintf('## %s (%s)', $item['date'], $item['formatted_date']);

            $badgeParts = [];
            $badges = $item['badges'];
            foreach (['mood', 'energy', 'health', 'day_type', 'work_mode', 'work_load', 'weather'] as $key) {
                if (!empty($badges[$key])) {
                    $badgeParts[] = sprintf('%s: %s', str_replace('_', ' ', $key), $badges[$key]);
                }
            }
            if (!empty($badges['physical_activity'])) {
                $badgeParts[] = 'activity: ' . implode(', ', $badges['physical_activity']);
            }
            if (!empty($badges['hobbies'])) {
                $badgeParts[] = 'hobbies: ' . implode(', ', $badges['hobbies']);
            }
            if (!empty($badges['people'])) {
                $badgeParts[] = 'people: ' . implode(', ', $badges['people']);
            }
            if (!empty($badges['tags'])) {
                $badgeParts[] = 'tags: ' . implode(', ', array_map(static fn(string $t): string => '#' . $t, $badges['tags']));
            }

            if ($badgeParts !== []) {
                $lines[] = '- ' . implode(' | ', $badgeParts);
            }

            if (!empty($item['snippet'])) {
                $lines[] = '> ' . $item['snippet'];
            }

            $lines[] = '';
        }

        return mb_rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * @return array{
     *   query: string|null,
     *   query_tokens: array<int, string>,
     *   from_int: int|null,
     *   to_int: int|null,
     *   mood: string|null,
     *   energy: string|null,
     *   health: string|null,
     *   day_type: string|null,
     *   work_mode: string|null,
     *   work_load: string|null,
     *   work_procrastinated: string|null,
     *   physical_activity: string|null,
     *   sexual_activity: string|null,
     *   hobbies: string|null,
     *   weather: string|null,
     *   people: array<int, string>,
     *   tags: array<int, string>,
     *   sort: string,
     *   active_filters: array<string, mixed>
     * }
     */
    private function validateAndNormalize(): array
    {
        $errors = [];
        $activeFilters = [];

        $query = $this->query !== null ? TextSanitizer::nullablePlainText($this->query) : null;
        $queryTokens = [];
        if ($query !== null) {
            if (mb_strlen($query) > 200) {
                $errors['q'][] = 'Search query may not exceed 200 characters.';
            } else {
                $queryTokens = $this->tokenizeQuery($query);
                $activeFilters['q'] = $query;
            }
        }

        $fromInt = $this->parseDateFilter($this->from, 'from', $errors, $activeFilters);
        $toInt = $this->parseDateFilter($this->to, 'to', $errors, $activeFilters);

        if ($fromInt !== null && $toInt !== null && $fromInt > $toInt) {
            $errors['to'][] = 'End date must be on or after start date.';
        }

        $mood = $this->validateEnumFilter($this->mood, 'mood', ModuleMood::MOOD_VALUES, $errors, $activeFilters);
        $energy = $this->validateEnumFilter($this->energy, 'energy', ModuleEnergy::ENERGY_LEVELS, $errors, $activeFilters);
        $health = $this->validateEnumFilter($this->health, 'health', ModuleHealth::HEALTH_VALUES, $errors, $activeFilters);
        $dayType = $this->validateEnumFilter($this->dayType, 'day_type', ModuleDayType::DAY_TYPES, $errors, $activeFilters);
        $workMode = $this->validateEnumFilter($this->workMode, 'work_mode', ModuleWork::WORK_MODES, $errors, $activeFilters);
        $workLoad = $this->validateEnumFilter($this->workLoad, 'work_load', ModuleWork::WORK_LOADS, $errors, $activeFilters);
        $workProcrastinated = $this->validateEnumFilter($this->workProcrastinated, 'work_procrastinated', self::YES_NO, $errors, $activeFilters);

        $physicalActivityAllowed = array_merge(self::YES_NO, ModulePhysicalActivity::ACTIVITY_TYPES);
        $physicalActivity = $this->validateEnumFilter($this->physicalActivity, 'physical_activity', $physicalActivityAllowed, $errors, $activeFilters);

        $sexualActivityAllowed = array_merge(self::YES_NO, ModuleSexualActivity::SEXUAL_ACTIVITY_TYPES);
        $sexualActivity = $this->validateEnumFilter($this->sexualActivity, 'sexual_activity', $sexualActivityAllowed, $errors, $activeFilters);

        $hobbiesAllowed = array_merge(self::YES_NO, ModuleHobbies::HOBBY_TYPES);
        $hobbies = $this->validateEnumFilter($this->hobbies, 'hobbies', $hobbiesAllowed, $errors, $activeFilters);

        $weather = $this->validateEnumFilter($this->weather, 'weather', ModuleWeather::CONDITIONS, $errors, $activeFilters);

        $peopleNorm = [];
        $peopleDisplay = [];
        foreach ($this->people as $rawPerson) {
            $clean = TextSanitizer::nullablePlainText($rawPerson);
            if ($clean === null) {
                continue;
            }
            $norm = JournalPerson::normalizeName($clean);
            if ($norm !== '' && !in_array($norm, $peopleNorm, true)) {
                $peopleNorm[] = $norm;
                $peopleDisplay[] = $clean;
            }
        }
        if ($peopleDisplay !== []) {
            $activeFilters['people'] = $peopleDisplay;
        }

        $tagsNorm = [];
        $tagsDisplay = [];
        foreach ($this->tags as $rawTag) {
            $clean = TextSanitizer::nullablePlainText(JournalTag::cleanName($rawTag));
            if ($clean === null) {
                continue;
            }
            $norm = JournalTag::normalizeName($clean);
            if ($norm !== '' && !in_array($norm, $tagsNorm, true)) {
                $tagsNorm[] = $norm;
                $tagsDisplay[] = $clean;
            }
        }
        if ($tagsDisplay !== []) {
            $activeFilters['tags'] = $tagsDisplay;
        }

        $sort = in_array($this->sort, ['newest', 'oldest'], true) ? $this->sort : 'newest';

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'query' => $query,
            'query_tokens' => $queryTokens,
            'from_int' => $fromInt,
            'to_int' => $toInt,
            'mood' => $mood,
            'energy' => $energy,
            'health' => $health,
            'day_type' => $dayType,
            'work_mode' => $workMode,
            'work_load' => $workLoad,
            'work_procrastinated' => $workProcrastinated,
            'physical_activity' => $physicalActivity,
            'sexual_activity' => $sexualActivity,
            'hobbies' => $hobbies,
            'weather' => $weather,
            'people' => $peopleNorm,
            'tags' => $tagsNorm,
            'sort' => $sort,
            'active_filters' => $activeFilters,
        ];
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     * @param  array<string, mixed>  $activeFilters
     */
    private function parseDateFilter(?string $raw, string $field, array &$errors, array &$activeFilters): ?int
    {
        if ($raw === null || mb_trim($raw) === '') {
            return null;
        }

        $clean = mb_trim($raw);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $clean, $matches) !== 1) {
            $errors[$field][] = sprintf('The %s date must use YYYY-MM-DD format.', $field);

            return null;
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if (!checkdate($month, $day, $year)) {
            $errors[$field][] = sprintf('The %s date is not a valid calendar date.', $field);

            return null;
        }

        $activeFilters[$field] = $clean;

        return ($year * 10000) + ($month * 100) + $day;
    }

    /**
     * @param  array<int, string>  $allowed
     * @param  array<string, array<int, string>>  $errors
     * @param  array<string, mixed>  $activeFilters
     */
    private function validateEnumFilter(?string $raw, string $field, array $allowed, array &$errors, array &$activeFilters): ?string
    {
        if ($raw === null || mb_trim($raw) === '') {
            return null;
        }

        $clean = TextSanitizer::plainText($raw);
        if (!in_array($clean, $allowed, true)) {
            $errors[$field][] = sprintf('Invalid %s filter. Allowed values: %s.', $field, implode(', ', $allowed));

            return null;
        }

        $activeFilters[$field] = $clean;

        return $clean;
    }

    /**
     * @param  Builder<JournalEntry>  $builder
     */
    private function applyNotesFullTextPreFilter(Builder $builder, string $query): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $ftsMatch = $this->buildFtsMatchExpression($query);

            if ($ftsMatch !== null) {
                $journalId = $this->journal->id;
                $builder->whereIn('id', static function ($sub) use ($journalId, $ftsMatch): void {
                    $sub->select('entry_id')
                        ->from('journal_entry_notes_fts')
                        ->where('journal_id', $journalId)
                        ->whereRaw('journal_entry_notes_fts MATCH ?', [$ftsMatch]);
                });

                return;
            }
        }

        $tokens = $this->tokenizeQuery($query);
        $builder->whereHas('richTextNotes', static function (Builder $q) use ($tokens): void {
            foreach ($tokens as $token) {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($token));
                $q->whereRaw('LOWER(body) LIKE ?', ['%' . $escaped . '%']);
            }
        });
    }

    /**
     * @param  Builder<JournalEntry>  $builder
     * @param  array<string, mixed>  $normalized
     */
    private function applyModuleExistencePreFilters(Builder $builder, array $normalized): void
    {
        if ($normalized['mood'] !== null) {
            $builder->whereHas('moduleMood');
        }
        if ($normalized['energy'] !== null) {
            $builder->whereHas('moduleEnergy');
        }
        if ($normalized['health'] !== null) {
            $builder->whereHas('moduleHealth');
        }
        if ($normalized['day_type'] !== null) {
            $builder->whereHas('moduleDayType');
        }
        if ($normalized['work_mode'] !== null || $normalized['work_load'] !== null || $normalized['work_procrastinated'] !== null) {
            $builder->whereHas('moduleWork');
        }
        if ($normalized['physical_activity'] !== null) {
            $builder->whereHas('modulePhysicalActivity');
        }
        if ($normalized['sexual_activity'] !== null) {
            $builder->whereHas('moduleSexualActivity');
        }
        if ($normalized['hobbies'] !== null) {
            $builder->whereHas('moduleHobbies');
        }
        if ($normalized['weather'] !== null) {
            $builder->whereHas('moduleWeather');
        }
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private function needsPhpFiltering(array $normalized): bool
    {
        return $normalized['query'] !== null
            || $normalized['mood'] !== null
            || $normalized['energy'] !== null
            || $normalized['health'] !== null
            || $normalized['day_type'] !== null
            || $normalized['work_mode'] !== null
            || $normalized['work_load'] !== null
            || $normalized['work_procrastinated'] !== null
            || $normalized['physical_activity'] !== null
            || $normalized['sexual_activity'] !== null
            || $normalized['hobbies'] !== null
            || $normalized['weather'] !== null;
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private function matchesEntry(JournalEntry $entry, array $normalized): bool
    {
        if ($normalized['mood'] !== null && $entry->moduleMood?->mood !== $normalized['mood']) {
            return false;
        }

        if ($normalized['energy'] !== null && $entry->moduleEnergy?->energy !== $normalized['energy']) {
            return false;
        }

        if ($normalized['health'] !== null && $entry->moduleHealth?->health !== $normalized['health']) {
            return false;
        }

        if ($normalized['day_type'] !== null && $entry->moduleDayType?->day_type !== $normalized['day_type']) {
            return false;
        }

        if ($normalized['work_mode'] !== null && $entry->moduleWork?->work_mode !== $normalized['work_mode']) {
            return false;
        }

        if ($normalized['work_load'] !== null && $entry->moduleWork?->work_load !== $normalized['work_load']) {
            return false;
        }

        if ($normalized['work_procrastinated'] !== null && $entry->moduleWork?->work_procrastinated !== $normalized['work_procrastinated']) {
            return false;
        }

        if ($normalized['physical_activity'] !== null) {
            $pa = $entry->modulePhysicalActivity;
            $filter = $normalized['physical_activity'];
            if (in_array($filter, self::YES_NO, true)) {
                if ($pa?->has_done_physical_activity !== $filter) {
                    return false;
                }
            } elseif ($pa === null || !in_array($filter, $pa->resolvedActivityTypes(), true)) {
                return false;
            }
        }

        if ($normalized['sexual_activity'] !== null) {
            $sa = $entry->moduleSexualActivity;
            $filter = $normalized['sexual_activity'];
            if (in_array($filter, self::YES_NO, true)) {
                if ($sa?->had_sexual_activity !== $filter) {
                    return false;
                }
            } elseif ($sa?->sexual_activity_type !== $filter) {
                return false;
            }
        }

        if ($normalized['hobbies'] !== null) {
            $hb = $entry->moduleHobbies;
            $filter = $normalized['hobbies'];
            if (in_array($filter, self::YES_NO, true)) {
                if ($hb?->did_hobbies !== $filter) {
                    return false;
                }
            } elseif ($hb === null || !is_array($hb->hobby_types) || !in_array($filter, $hb->hobby_types, true)) {
                return false;
            }
        }

        if ($normalized['weather'] !== null && $entry->moduleWeather?->condition !== $normalized['weather']) {
            return false;
        }

        if ($normalized['query_tokens'] !== []) {
            $plainText = $this->extractPlainTextNotes($entry);
            if ($plainText === '') {
                return false;
            }

            $searchable = Str::ascii(mb_strtolower($plainText));
            foreach ($normalized['query_tokens'] as $token) {
                $needle = Str::ascii(mb_strtolower($token));
                if ($needle !== '' && !str_contains($searchable, $needle)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<int, string>  $queryTokens
     * @return array<string, mixed>
     */
    private function formatEntry(JournalEntry $entry, array $queryTokens): array
    {
        $plainNotes = $this->extractPlainTextNotes($entry);
        [$snippet, $snippetHtml] = $this->buildSnippet($plainNotes, $queryTokens);

        $dateStr = sprintf('%04d-%02d-%02d', $entry->year, $entry->month, $entry->day);
        $formattedDate = Date::create($entry->year, $entry->month, $entry->day)->format('D, M j, Y');

        return [
            'id' => $entry->id,
            'date' => $dateStr,
            'formatted_date' => $formattedDate,
            'year' => $entry->year,
            'month' => $entry->month,
            'day' => $entry->day,
            'url' => route('journal.entry.show', [
                'slug' => $this->journal->slug,
                'year' => $entry->year,
                'month' => $entry->month,
                'day' => $entry->day,
            ]),
            'snippet' => $snippet,
            'snippet_html' => $snippetHtml,
            'badges' => [
                'mood' => $entry->moduleMood?->mood,
                'energy' => $entry->moduleEnergy?->energy,
                'health' => $entry->moduleHealth?->health,
                'day_type' => $entry->moduleDayType?->day_type,
                'work_mode' => $entry->moduleWork?->work_mode,
                'work_load' => $entry->moduleWork?->work_load,
                'work_procrastinated' => $entry->moduleWork?->work_procrastinated,
                'physical_activity' => $entry->modulePhysicalActivity?->resolvedActivityTypes() ?? [],
                'has_done_physical_activity' => $entry->modulePhysicalActivity?->has_done_physical_activity,
                'sexual_activity' => $entry->moduleSexualActivity?->had_sexual_activity,
                'hobbies' => is_array($entry->moduleHobbies?->hobby_types) ? $entry->moduleHobbies->hobby_types : [],
                'did_hobbies' => $entry->moduleHobbies?->did_hobbies,
                'weather' => $entry->moduleWeather?->condition,
                'people' => $entry->people->pluck('name')->sort()->values()->all(),
                'tags' => $entry->tags->pluck('name')->sort()->values()->all(),
            ],
        ];
    }

    private function extractPlainTextNotes(JournalEntry $entry): string
    {
        $rawBody = $entry->richTextNotes?->getRawOriginal('body');
        if (!is_string($rawBody) || mb_trim($rawBody) === '') {
            return '';
        }

        $stripped = html_entity_decode(strip_tags($rawBody), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = preg_replace('/\s+/u', ' ', $stripped) ?? $stripped;

        return mb_trim($collapsed);
    }

    /**
     * @param  array<int, string>  $tokens
     * @return array{0: string|null, 1: string|null}
     */
    private function buildSnippet(string $plainText, array $tokens): array
    {
        if ($plainText === '') {
            return [null, null];
        }

        $maxLength = 240;
        $snippet = $plainText;

        if ($tokens !== [] && mb_strlen($plainText) > $maxLength) {
            $bestPos = null;
            $lowerText = mb_strtolower($plainText);

            foreach ($tokens as $token) {
                $pos = mb_stripos($lowerText, mb_strtolower($token));
                if ($pos !== false && ($bestPos === null || $pos < $bestPos)) {
                    $bestPos = $pos;
                }
            }

            if ($bestPos !== null) {
                $start = max(0, $bestPos - 75);
                $slice = mb_substr($plainText, $start, $maxLength);
                $prefix = $start > 0 ? '…' : '';
                $suffix = ($start + $maxLength) < mb_strlen($plainText) ? '…' : '';
                $snippet = $prefix . mb_trim($slice) . $suffix;
            } else {
                $snippet = mb_trim(mb_substr($plainText, 0, $maxLength)) . '…';
            }
        } elseif (mb_strlen($plainText) > $maxLength) {
            $snippet = mb_trim(mb_substr($plainText, 0, $maxLength)) . '…';
        }

        $escaped = e($snippet);

        if ($tokens === []) {
            return [$snippet, $escaped];
        }

        $patterns = array_values(array_filter(array_map(
            static fn(string $t): string => preg_quote(e($t), '/'),
            $tokens,
        )));

        if ($patterns === []) {
            return [$snippet, $escaped];
        }

        $regex = '/(' . implode('|', $patterns) . ')/iu';
        $highlighted = preg_replace(
            $regex,
            '<mark class="rounded bg-amber-200 px-0.5 font-medium text-gray-900 dark:bg-amber-500/40 dark:text-amber-100">$1</mark>',
            $escaped,
        ) ?? $escaped;

        return [$snippet, $highlighted];
    }

    /**
     * @return array<int, string>
     */
    private function tokenizeQuery(string $query): array
    {
        $tokens = [];

        if (preg_match_all('/"([^"]+)"|(\S+)/u', $query, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL) !== false) {
            foreach ($matches as $match) {
                $raw = $match[1] ?? $match[2] ?? '';
                $token = mb_trim($raw);
                if ($token !== '' && !in_array($token, $tokens, true)) {
                    $tokens[] = $token;
                }
            }
        }

        return array_slice($tokens, 0, 10);
    }

    private function buildFtsMatchExpression(string $query): ?string
    {
        $tokens = $this->tokenizeQuery($query);
        if ($tokens === []) {
            return null;
        }

        $parts = [];
        foreach ($tokens as $token) {
            $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $token);
            $clean = mb_trim((string) $clean);
            if ($clean === '') {
                continue;
            }

            $escaped = str_replace('"', '""', $clean);
            $parts[] = '"' . $escaped . '"*';
        }

        return $parts !== [] ? implode(' AND ', $parts) : null;
    }
}
