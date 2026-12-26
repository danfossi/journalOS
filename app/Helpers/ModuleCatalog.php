<?php

declare(strict_types=1);

namespace App\Helpers;

final class ModuleCatalog
{
    /**
     * @var array<string, array{name: string, emoji: string, represents: string, brings: string}>
     */
    public const array CATEGORIES = [
        'body_health' => [
            'name' => 'Body & Health',
            'emoji' => '💪',
            'represents' => 'The physical state of the user and the biological constraints that shape the day.',
            'brings' => 'Captures signals that strongly influence everything else but are often invisible in hindsight: sleep, recovery, fatigue, illness, nutrition, habits, and physical strain.',
        ],
        'mind_emotions' => [
            'name' => 'Mind & Emotions',
            'emoji' => '🧠',
            'represents' => 'The internal, subjective experience of the day: mood, energy, attention, mental bandwidth, and leisure.',
            'brings' => 'Explains how the day was lived, not just what happened. Capturing mental, emotional, and creative state clarifies limits, triggers, and recovery needs over time.',
        ],
        'work' => [
            'name' => 'Work',
            'emoji' => '💼',
            'represents' => 'Structured effort and obligations: what you had to do, what you chose to do, and what you produced.',
            'brings' => 'Separates progress from noise. Focuses on leverage, deep work, friction, control, and trajectory so you can see whether your time compounds or gets consumed by busywork.',
        ],
        'social' => [
            'name' => 'Social',
            'emoji' => '👥',
            'represents' => 'Human interactions, relationships, tags, and relational dynamics: who you were around and how those interactions affected you.',
            'brings' => 'Makes relationship patterns and social context visible across years, powering People Intelligence, Knowledge Graph provenance, and multi-criteria search.',
        ],
        'places' => [
            'name' => 'Places',
            'emoji' => '📍',
            'represents' => 'Environmental, spatial, and logistical context: where you were, weather conditions, movement, and purchases.',
            'brings' => 'Acts as a silent modifier of behavior and wellbeing, providing explanatory context when reviewing routines, travel, spending, and seasonal effects.',
        ],
    ];

    /**
     * @var array<string, array{table: string, label: string, title: string, emoji: string, category: string, summary: string, encrypted: bool}>
     */
    private const array MODULES = [
        'sleep' => [
            'table' => 'module_sleep',
            'label' => 'Sleep module',
            'title' => 'Sleep tracking',
            'emoji' => '🌖',
            'category' => 'body_health',
            'summary' => 'Bedtime, wake-up time, automatic duration calculation, perceived quality, awakenings, and daytime naps.',
            'encrypted' => true,
        ],
        'work' => [
            'table' => 'module_work',
            'label' => 'Work module',
            'title' => 'Work',
            'emoji' => '💼',
            'category' => 'work',
            'summary' => 'Work mode, workload, procrastination, focus sessions, meetings, tasks, deadlines, overtime, and work travel.',
            'encrypted' => true,
        ],
        'travel' => [
            'table' => 'module_travel',
            'label' => 'Travel module',
            'title' => 'Travel',
            'emoji' => '✈️',
            'category' => 'places',
            'summary' => 'Tracks whether you traveled and the transportation modes used during the day.',
            'encrypted' => true,
        ],
        'weather' => [
            'table' => 'module_weather',
            'label' => 'Weather module',
            'title' => 'Weather',
            'emoji' => '🌦️',
            'category' => 'places',
            'summary' => 'Weather conditions, temperature range, precipitation level, and daylight duration.',
            'encrypted' => true,
        ],
        'weather_influence' => [
            'table' => 'module_weather_influence',
            'label' => 'Weather influence module',
            'title' => 'Weather influence',
            'emoji' => '🌬️',
            'category' => 'places',
            'summary' => 'How the weather affected mood, energy, daily plans, and time spent outdoors.',
            'encrypted' => true,
        ],
        'shopping' => [
            'table' => 'module_shopping',
            'label' => 'Shopping module',
            'title' => 'Shopping',
            'emoji' => '🛍️',
            'category' => 'places',
            'summary' => 'Tracks purchases, categories, intent (planned vs impulse), context, and recipient.',
            'encrypted' => true,
        ],
        'meals' => [
            'table' => 'module_meals',
            'label' => 'Meals module',
            'title' => 'Meals',
            'emoji' => '🍽️',
            'category' => 'body_health',
            'summary' => 'Meals eaten, meal types, social context, hydration, supplements, and optional estimated/measured macros.',
            'encrypted' => true,
        ],
        'kids' => [
            'table' => 'module_kids',
            'label' => 'Kids module',
            'title' => 'Kids today',
            'emoji' => '🧒',
            'category' => 'social',
            'summary' => 'Tracks whether you spent the day with kids for parenting and schedule context.',
            'encrypted' => true,
        ],
        'day_type' => [
            'table' => 'module_day_type',
            'label' => 'Day type module',
            'title' => 'Day type',
            'emoji' => '📅',
            'category' => 'work',
            'summary' => 'Classifies the day as a workday, weekend, day off, vacation, or sick day.',
            'encrypted' => true,
        ],
        'primary_obligation' => [
            'table' => 'module_primary_obligation',
            'label' => 'Primary obligation module',
            'title' => 'Primary obligation',
            'emoji' => '🎯',
            'category' => 'work',
            'summary' => 'Captures the primary life area that demanded most of your attention today.',
            'encrypted' => true,
        ],
        'physical_activity' => [
            'table' => 'module_physical_activity',
            'label' => 'Physical activity module',
            'title' => 'Physical Activity',
            'emoji' => '🏃‍♂️',
            'category' => 'body_health',
            'summary' => 'Supports multiple workouts per day (weights, running, motorsport, martial arts, etc.), intensity, and duration.',
            'encrypted' => true,
        ],
        'health' => [
            'table' => 'module_health',
            'label' => 'Health module',
            'title' => 'Health',
            'emoji' => '❤️',
            'category' => 'body_health',
            'summary' => 'Overall health status, subjective fatigue, pain or discomfort, reported symptoms, and illness events.',
            'encrypted' => true,
        ],
        'hygiene' => [
            'table' => 'module_hygiene',
            'label' => 'Hygiene module',
            'title' => 'Hygiene',
            'emoji' => '🧼',
            'category' => 'body_health',
            'summary' => 'Daily personal care routine: showering, brushing teeth (am/pm/both), and skincare.',
            'encrypted' => true,
        ],
        'mood' => [
            'table' => 'module_mood',
            'label' => 'Mood module',
            'title' => 'Mood',
            'emoji' => '🙂',
            'category' => 'mind_emotions',
            'summary' => 'Overall subjective mood rating on a five-point scale from terrible to great.',
            'encrypted' => true,
        ],
        'reading' => [
            'table' => 'module_reading',
            'label' => 'Reading module',
            'title' => 'Reading',
            'emoji' => '📚',
            'category' => 'mind_emotions',
            'summary' => 'Reading sessions, mental state, feel, reading limits, and linked book logs (started, reading, finished).',
            'encrypted' => true,
        ],
        'sexual_activity' => [
            'table' => 'module_sexual_activity',
            'label' => 'Sexual activity module',
            'title' => 'Sexual activity',
            'emoji' => '❤️',
            'category' => 'social',
            'summary' => 'Private tracking of sexual activity and intimacy type.',
            'encrypted' => true,
        ],
        'energy' => [
            'table' => 'module_energy',
            'label' => 'Energy module',
            'title' => 'Energy',
            'emoji' => '⚡️',
            'category' => 'mind_emotions',
            'summary' => 'Perceived daily energy level from very low to very high.',
            'encrypted' => true,
        ],
        'cognitive_load' => [
            'table' => 'module_cognitive_load',
            'label' => 'Cognitive load module',
            'title' => 'Cognitive load',
            'emoji' => '🧠',
            'category' => 'mind_emotions',
            'summary' => 'Estimated mental strain, primary source, and perceived quality (productive, mixed, wasteful).',
            'encrypted' => true,
        ],
        'social_density' => [
            'table' => 'module_social_density',
            'label' => 'Social density module',
            'title' => 'Social density',
            'emoji' => '👥',
            'category' => 'social',
            'summary' => 'How crowded or solitary your day felt (alone, few people, crowd, too much).',
            'encrypted' => true,
        ],
        'social_events' => [
            'table' => 'module_social_events',
            'label' => 'Social events module',
            'title' => 'Social events',
            'emoji' => '🤝',
            'category' => 'social',
            'summary' => 'Type, emotional tone, and duration of meaningful social gatherings and encounters.',
            'encrypted' => true,
        ],
        'hobbies' => [
            'table' => 'module_hobbies',
            'label' => 'Hobbies module',
            'title' => 'Hobbies & Leisure',
            'emoji' => '🎮',
            'category' => 'mind_emotions',
            'summary' => 'Tracks leisure activities (music, gaming, concerts, motorsport, homelab, movies, art), duration, and enjoyment.',
            'encrypted' => true,
        ],
        'substances_habits' => [
            'table' => 'module_substances_habits',
            'label' => 'Substances & habits module',
            'title' => 'Substances & Habits',
            'emoji' => '☕',
            'category' => 'body_health',
            'summary' => 'Tracks alcohol, caffeine cups, nicotine, recreational substances, medications, and supplements.',
            'encrypted' => true,
        ],
        'people_tags' => [
            'table' => 'journal_entry_person',
            'label' => 'People & tags module',
            'title' => 'People & Tags',
            'emoji' => '🏷️',
            'category' => 'social',
            'summary' => 'Relational index of people interacted with and free-form tags for instant search, analytics, and People Intelligence.',
            'encrypted' => false,
        ],
    ];

    /**
     * @return array<int, string>
     */
    public static function moduleKeys(): array
    {
        return array_keys(self::MODULES);
    }

    /**
     * @return array<string, string>
     */
    public static function entryModuleTables(): array
    {
        $tables = [];

        foreach (self::MODULES as $module) {
            $tables[$module['table']] = 'journal_entry_id';
        }

        return $tables;
    }

    /**
     * @return array<string, string>
     */
    public static function moduleLabels(): array
    {
        $labels = [];

        foreach (self::MODULES as $key => $module) {
            $labels[$key] = __($module['label']);
        }

        return $labels;
    }

    public static function labelFor(string $moduleKey): string
    {
        $labels = self::moduleLabels();

        return $labels[$moduleKey] ?? $moduleKey;
    }

    /**
     * @return array<string, string>
     */
    public static function moduleEmojis(): array
    {
        $emojis = [];

        foreach (self::MODULES as $key => $module) {
            $emojis[$key] = $module['emoji'];
        }

        return $emojis;
    }

    public static function emojiFor(string $moduleKey): string
    {
        $emojis = self::moduleEmojis();

        return $emojis[$moduleKey] ?? '';
    }

    /**
     * @return array<string, string>
     */
    public static function moduleTitles(): array
    {
        $titles = [];

        foreach (self::MODULES as $key => $module) {
            $titles[$key] = __($module['title']);
        }

        return $titles;
    }

    public static function titleFor(string $moduleKey): string
    {
        $titles = self::moduleTitles();

        return $titles[$moduleKey] ?? $moduleKey;
    }

    /**
     * @return array<int, array{key: string, name: string, emoji: string, represents: string, brings: string, count: int}>
     */
    public static function categories(): array
    {
        $counts = [];
        foreach (self::MODULES as $module) {
            $categoryKey = $module['category'];
            $counts[$categoryKey] = ($counts[$categoryKey] ?? 0) + 1;
        }

        $result = [];
        foreach (self::CATEGORIES as $key => $category) {
            $result[] = [
                'key' => $key,
                'name' => __($category['name']),
                'emoji' => $category['emoji'],
                'represents' => __($category['represents']),
                'brings' => __($category['brings']),
                'count' => $counts[$key] ?? 0,
            ];
        }

        return $result;
    }

    /**
     * @return array<int, array{
     *   key: string,
     *   title: string,
     *   label: string,
     *   emoji: string,
     *   category_key: string,
     *   category_name: string,
     *   category_emoji: string,
     *   summary: string,
     *   encrypted: bool,
     *   fields: array<string, array{
     *     type: 'enum'|'array_enum'|'time'|'string'|'integer'|'array_string'|'string_or_array',
     *     values?: array<int, string>,
     *     min?: int,
     *     max?: int,
     *     description: string
     *   }>
     * }>
     */
    public static function catalogWithSchema(): array
    {
        $definitions = LlmModuleSchema::definitions();
        $result = [];

        foreach (self::MODULES as $key => $module) {
            $categoryKey = $module['category'];
            $category = self::CATEGORIES[$categoryKey];

            $result[] = [
                'key' => $key,
                'title' => __($module['title']),
                'label' => __($module['label']),
                'emoji' => $module['emoji'],
                'category_key' => $categoryKey,
                'category_name' => __($category['name']),
                'category_emoji' => $category['emoji'],
                'summary' => __($module['summary']),
                'encrypted' => $module['encrypted'],
                'fields' => $definitions[$key]['fields'] ?? [],
            ];
        }

        return $result;
    }
}
