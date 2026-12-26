<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Actions\GetJournalEntryMarkdownForLLM;
use App\Enums\BookStatus;
use App\Models\Journal;
use App\Models\ModuleCognitiveLoad;
use App\Models\ModuleDayType;
use App\Models\ModuleEnergy;
use App\Models\ModuleHealth;
use App\Models\ModuleHobbies;
use App\Models\ModuleHygiene;
use App\Models\ModuleMeals;
use App\Models\ModuleMood;
use App\Models\ModulePhysicalActivity;
use App\Models\ModulePrimaryObligation;
use App\Models\ModuleReading;
use App\Models\ModuleSexualActivity;
use App\Models\ModuleShopping;
use App\Models\ModuleSleep;
use App\Models\ModuleSocialDensity;
use App\Models\ModuleSocialEvents;
use App\Models\ModuleSubstancesHabits;
use App\Models\ModuleTravel;
use App\Models\ModuleWeather;
use App\Models\ModuleWeatherInfluence;
use App\Models\ModuleWork;

final class LlmModuleSchema
{
    private const array YES_NO = ['yes', 'no'];

    /**
     * @return array<int, string>
     */
    public static function moduleKeys(): array
    {
        return array_keys(self::definitions());
    }

    public static function normalizeModuleKey(string $moduleKey): string
    {
        return str_replace('-', '_', mb_strtolower(mb_trim($moduleKey)));
    }

    public static function isValidModuleKey(string $moduleKey): bool
    {
        return array_key_exists(self::normalizeModuleKey($moduleKey), self::definitions());
    }

    /**
     * @return array<string, array{
     *   aliases: array<string, string>,
     *   required: array<int, string>,
     *   fields: array<string, array{
     *     type: 'enum'|'array_enum'|'time'|'string'|'integer'|'array_string'|'string_or_array',
     *     values?: array<int, string>,
     *     min?: int,
     *     max?: int,
     *     description: string
     *   }>
     * }>
     */
    public static function definitions(): array
    {
        return [
            'sleep' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'bedtime' => [
                        'type' => 'time',
                        'description' => 'Bedtime in 24-hour HH:MM format (e.g. 23:00).',
                    ],
                    'wake_up_time' => [
                        'type' => 'time',
                        'description' => 'Wake up time in 24-hour HH:MM format (e.g. 07:15).',
                    ],
                    'sleep_quality' => [
                        'type' => 'enum',
                        'values' => ModuleSleep::SLEEP_QUALITIES,
                        'description' => 'Perceived sleep quality.',
                    ],
                    'awakenings' => [
                        'type' => 'enum',
                        'values' => ModuleSleep::AWAKENINGS_VALUES,
                        'description' => 'Number of awakenings during the night.',
                    ],
                    'nap_minutes' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 1440,
                        'description' => 'Optional daytime nap duration in minutes (0-1440).',
                    ],
                ],
            ],
            'work' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'worked' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether the user worked today.',
                    ],
                    'work_mode' => [
                        'type' => 'enum',
                        'values' => ModuleWork::WORK_MODES,
                        'description' => 'Work location mode.',
                    ],
                    'work_load' => [
                        'type' => 'enum',
                        'values' => ModuleWork::WORK_LOADS,
                        'description' => 'Perceived workload.',
                    ],
                    'work_procrastinated' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether the user procrastinated at work.',
                    ],
                    'work_sessions_count' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 50,
                        'description' => 'Number of work sessions.',
                    ],
                    'focus_minutes' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 1440,
                        'description' => 'Focused deep-work minutes.',
                    ],
                    'meetings_count' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 50,
                        'description' => 'Number of meetings attended.',
                    ],
                    'context_switches' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 500,
                        'description' => 'Estimated context switches.',
                    ],
                    'tasks_completed' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 500,
                        'description' => 'Tasks completed.',
                    ],
                    'tasks_postponed' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 500,
                        'description' => 'Tasks postponed.',
                    ],
                    'deadlines_met' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 100,
                        'description' => 'Deadlines met.',
                    ],
                    'overtime_minutes' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 1440,
                        'description' => 'Overtime minutes worked.',
                    ],
                    'interruptions_count' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 500,
                        'description' => 'Interruptions count.',
                    ],
                    'breaks_count' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 100,
                        'description' => 'Breaks taken.',
                    ],
                    'project_progress' => [
                        'type' => 'string',
                        'max' => 500,
                        'description' => 'Summary of project progress.',
                    ],
                    'work_travel' => [
                        'type' => 'string',
                        'max' => 500,
                        'description' => 'Work-related travel note.',
                    ],
                ],
            ],
            'travel' => [
                'aliases' => [
                    'has_traveled_today' => 'has_traveled',
                    'travel_mode' => 'travel_modes',
                ],
                'required' => [],
                'fields' => [
                    'has_traveled' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether the user traveled today.',
                    ],
                    'travel_modes' => [
                        'type' => 'array_enum',
                        'values' => ModuleTravel::TRAVEL_MODES,
                        'description' => 'One or more modes of travel used today.',
                    ],
                ],
            ],
            'weather' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'condition' => [
                        'type' => 'enum',
                        'values' => ModuleWeather::CONDITIONS,
                        'description' => 'General weather condition.',
                    ],
                    'temperature_range' => [
                        'type' => 'enum',
                        'values' => ModuleWeather::TEMPERATURE_RANGES,
                        'description' => 'Temperature range.',
                    ],
                    'precipitation' => [
                        'type' => 'enum',
                        'values' => ModuleWeather::PRECIPITATION_LEVELS,
                        'description' => 'Precipitation intensity.',
                    ],
                    'daylight' => [
                        'type' => 'enum',
                        'values' => ModuleWeather::DAYLIGHT_VALUES,
                        'description' => 'Amount of daylight.',
                    ],
                ],
            ],
            'weather_influence' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'mood_effect' => [
                        'type' => 'enum',
                        'values' => ModuleWeatherInfluence::MOOD_EFFECTS,
                        'description' => 'Effect of weather on mood.',
                    ],
                    'energy_effect' => [
                        'type' => 'enum',
                        'values' => ModuleWeatherInfluence::ENERGY_EFFECTS,
                        'description' => 'Effect of weather on energy.',
                    ],
                    'plans_influence' => [
                        'type' => 'enum',
                        'values' => ModuleWeatherInfluence::PLANS_INFLUENCES,
                        'description' => 'How much weather affected plans.',
                    ],
                    'outside_time' => [
                        'type' => 'enum',
                        'values' => ModuleWeatherInfluence::OUTSIDE_TIMES,
                        'description' => 'Amount of time spent outside.',
                    ],
                ],
            ],
            'shopping' => [
                'aliases' => [
                    'has_shopped_today' => 'has_shopped',
                    'shopping_type' => 'shopping_types',
                ],
                'required' => [],
                'fields' => [
                    'has_shopped' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether the user went shopping today.',
                    ],
                    'shopping_types' => [
                        'type' => 'array_enum',
                        'values' => ModuleShopping::SHOPPING_TYPES,
                        'description' => 'One or more shopping categories.',
                    ],
                    'shopping_intent' => [
                        'type' => 'enum',
                        'values' => ModuleShopping::SHOPPING_INTENTS,
                        'description' => 'Shopping intent.',
                    ],
                    'shopping_context' => [
                        'type' => 'enum',
                        'values' => ModuleShopping::SHOPPING_CONTEXTS,
                        'description' => 'Who the user shopped with.',
                    ],
                    'shopping_for' => [
                        'type' => 'enum',
                        'values' => ModuleShopping::SHOPPING_FOR_OPTIONS,
                        'description' => 'Who the purchases were for.',
                    ],
                ],
            ],
            'meals' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'meal_presence' => [
                        'type' => 'array_enum',
                        'values' => ModuleMeals::MEAL_PRESENCE,
                        'description' => 'Meals eaten today.',
                    ],
                    'meal_type' => [
                        'type' => 'enum',
                        'values' => ModuleMeals::MEAL_TYPES,
                        'description' => 'Primary meal source/type.',
                    ],
                    'social_context' => [
                        'type' => 'enum',
                        'values' => ModuleMeals::SOCIAL_CONTEXTS,
                        'description' => 'Who the user ate with.',
                    ],
                    'has_notes' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether meal notes are recorded.',
                    ],
                    'notes' => [
                        'type' => 'string',
                        'max' => 1000,
                        'description' => 'Optional free-text notes about meals (max 1000 chars).',
                    ],
                    'water_intake_ml' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 20000,
                        'description' => 'Daily water intake in milliliters.',
                    ],
                    'supplements' => [
                        'type' => 'array_string',
                        'description' => 'Supplements taken today.',
                    ],
                    'total_calories' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 20000,
                        'description' => 'Total daily calories (kcal).',
                    ],
                    'protein_g' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 1000,
                        'description' => 'Total daily protein in grams.',
                    ],
                    'carbs_g' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 2000,
                        'description' => 'Total daily carbohydrates in grams.',
                    ],
                    'fats_g' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 1000,
                        'description' => 'Total daily fats in grams.',
                    ],
                    'fiber_g' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 500,
                        'description' => 'Total daily fiber in grams.',
                    ],
                    'measurement_kind' => [
                        'type' => 'enum',
                        'values' => ModuleMeals::MEASUREMENT_KINDS,
                        'description' => 'Whether nutrition totals are measured or estimated.',
                    ],
                ],
            ],
            'kids' => [
                'aliases' => [],
                'required' => ['had_kids_today'],
                'fields' => [
                    'had_kids_today' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether the user had their kids today.',
                    ],
                ],
            ],
            'day_type' => [
                'aliases' => [],
                'required' => ['day_type'],
                'fields' => [
                    'day_type' => [
                        'type' => 'enum',
                        'values' => ModuleDayType::DAY_TYPES,
                        'description' => 'Type of day.',
                    ],
                ],
            ],
            'primary_obligation' => [
                'aliases' => [],
                'required' => ['primary_obligation'],
                'fields' => [
                    'primary_obligation' => [
                        'type' => 'enum',
                        'values' => ModulePrimaryObligation::PRIMARY_OBLIGATIONS,
                        'description' => 'Primary obligation of the day.',
                    ],
                ],
            ],
            'physical_activity' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'has_done_physical_activity' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether the user did physical activity today.',
                    ],
                    'activity_types' => [
                        'type' => 'array_enum',
                        'values' => ModulePhysicalActivity::ACTIVITY_TYPES,
                        'description' => 'One or more types of physical activity performed today.',
                    ],
                    'activity_type' => [
                        'type' => 'enum',
                        'values' => ModulePhysicalActivity::ACTIVITY_TYPES,
                        'description' => 'Single type of physical activity (legacy shorthand; prefer activity_types for multiple activities).',
                    ],
                    'activity_intensity' => [
                        'type' => 'enum',
                        'values' => ModulePhysicalActivity::ACTIVITY_INTENSITIES,
                        'description' => 'Intensity level of the physical activity.',
                    ],
                    'duration_minutes' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 1440,
                        'description' => 'Optional total physical activity duration in minutes (0-1440).',
                    ],
                ],
            ],
            'health' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'health' => [
                        'type' => 'enum',
                        'values' => ModuleHealth::HEALTH_VALUES,
                        'description' => 'Overall physical health feeling.',
                    ],
                    'subjective_fatigue' => [
                        'type' => 'enum',
                        'values' => ModuleHealth::FATIGUE_LEVELS,
                        'description' => 'Subjective fatigue level.',
                    ],
                    'pain_discomfort' => [
                        'type' => 'string',
                        'max' => 500,
                        'description' => 'Reported pain or physical discomfort.',
                    ],
                    'reported_symptoms' => [
                        'type' => 'array_string',
                        'description' => 'List of explicitly reported symptoms (never inferred diagnoses).',
                    ],
                    'illness_event' => [
                        'type' => 'string',
                        'max' => 255,
                        'description' => 'Explicitly documented illness event.',
                    ],
                ],
            ],
            'hygiene' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'showered' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether the user showered.',
                    ],
                    'brushed_teeth' => [
                        'type' => 'enum',
                        'values' => ModuleHygiene::BRUSHED_TEETH_VALUES,
                        'description' => 'Whether/when the user brushed teeth.',
                    ],
                    'skincare' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether the user did skincare.',
                    ],
                ],
            ],
            'mood' => [
                'aliases' => [],
                'required' => ['mood'],
                'fields' => [
                    'mood' => [
                        'type' => 'enum',
                        'values' => ModuleMood::MOOD_VALUES,
                        'description' => 'Overall mood for the day.',
                    ],
                ],
            ],
            'reading' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'did_read_today' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether the user read today.',
                    ],
                    'reading_amount' => [
                        'type' => 'enum',
                        'values' => ModuleReading::READING_AMOUNTS,
                        'description' => 'Amount read today.',
                    ],
                    'mental_state' => [
                        'type' => 'enum',
                        'values' => ModuleReading::MENTAL_STATES,
                        'description' => 'Mental state while reading.',
                    ],
                    'reading_feel' => [
                        'type' => 'enum',
                        'values' => ModuleReading::READING_FEELS,
                        'description' => 'How the reading session felt.',
                    ],
                    'want_continue' => [
                        'type' => 'enum',
                        'values' => ModuleReading::WANT_CONTINUE_OPTIONS,
                        'description' => 'Desire to keep reading.',
                    ],
                    'reading_limit' => [
                        'type' => 'enum',
                        'values' => ModuleReading::READING_LIMITS,
                        'description' => 'What limited reading time.',
                    ],
                ],
            ],
            'sexual_activity' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'had_sexual_activity' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether the user had sexual activity today.',
                    ],
                    'sexual_activity_type' => [
                        'type' => 'enum',
                        'values' => ModuleSexualActivity::SEXUAL_ACTIVITY_TYPES,
                        'description' => 'Type of sexual activity.',
                    ],
                ],
            ],
            'energy' => [
                'aliases' => [],
                'required' => ['energy'],
                'fields' => [
                    'energy' => [
                        'type' => 'enum',
                        'values' => ModuleEnergy::ENERGY_LEVELS,
                        'description' => 'Overall energy level.',
                    ],
                ],
            ],
            'cognitive_load' => [
                'aliases' => [],
                'required' => ['cognitive_load'],
                'fields' => [
                    'cognitive_load' => [
                        'type' => 'enum',
                        'values' => ModuleCognitiveLoad::COGNITIVE_LOAD_LEVELS,
                        'description' => 'Cognitive load level.',
                    ],
                    'primary_source' => [
                        'type' => 'enum',
                        'values' => ModuleCognitiveLoad::PRIMARY_SOURCES,
                        'description' => 'Primary source of cognitive load.',
                    ],
                    'load_quality' => [
                        'type' => 'enum',
                        'values' => ModuleCognitiveLoad::LOAD_QUALITIES,
                        'description' => 'Quality of cognitive load.',
                    ],
                ],
            ],
            'social_density' => [
                'aliases' => [],
                'required' => ['social_density'],
                'fields' => [
                    'social_density' => [
                        'type' => 'enum',
                        'values' => ModuleSocialDensity::SOCIAL_DENSITY_VALUES,
                        'description' => 'Amount of social contact today.',
                    ],
                ],
            ],
            'social_events' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'event_type' => [
                        'type' => 'enum',
                        'values' => ModuleSocialEvents::EVENT_TYPE_VALUES,
                        'description' => 'Type of social event.',
                    ],
                    'tone' => [
                        'type' => 'enum',
                        'values' => ModuleSocialEvents::TONE_VALUES,
                        'description' => 'Emotional tone of the social event.',
                    ],
                    'duration' => [
                        'type' => 'enum',
                        'values' => ModuleSocialEvents::DURATION_VALUES,
                        'description' => 'Duration of the social event.',
                    ],
                ],
            ],
            'hobbies' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'did_hobbies' => [
                        'type' => 'enum',
                        'values' => self::YES_NO,
                        'description' => 'Whether the user spent time on hobbies today.',
                    ],
                    'hobby_types' => [
                        'type' => 'array_enum',
                        'values' => ModuleHobbies::HOBBY_TYPES,
                        'description' => 'One or more hobbies performed today.',
                    ],
                    'duration_minutes' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 1440,
                        'description' => 'Optional total time spent on hobbies in minutes (0-1440).',
                    ],
                    'enjoyment' => [
                        'type' => 'enum',
                        'values' => ModuleHobbies::ENJOYMENT_VALUES,
                        'description' => 'Enjoyment level of hobbies.',
                    ],
                ],
            ],
            'substances_habits' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'alcohol' => [
                        'type' => 'enum',
                        'values' => ModuleSubstancesHabits::ALCOHOL_VALUES,
                        'description' => 'Alcohol consumption level.',
                    ],
                    'caffeine_cups' => [
                        'type' => 'integer',
                        'min' => 0,
                        'max' => 50,
                        'description' => 'Number of caffeinated cups consumed today (0-50).',
                    ],
                    'nicotine' => [
                        'type' => 'enum',
                        'values' => ModuleSubstancesHabits::NICOTINE_VALUES,
                        'description' => 'Nicotine consumption level.',
                    ],
                    'medications_supplements' => [
                        'type' => 'string_or_array',
                        'max' => 100,
                        'description' => 'Optional medications or supplements taken today (comma-separated string or array of strings).',
                    ],
                    'drugs' => [
                        'type' => 'enum',
                        'values' => ModuleSubstancesHabits::DRUGS_VALUES,
                        'description' => 'Recreational drug consumption level.',
                    ],
                ],
            ],
            'people_tags' => [
                'aliases' => [],
                'required' => [],
                'fields' => [
                    'people' => [
                        'type' => 'array_string',
                        'max' => 120,
                        'description' => 'Full list of people met/interacted with today (replaces existing people on the entry).',
                    ],
                    'tags' => [
                        'type' => 'array_string',
                        'max' => 100,
                        'description' => 'Full list of free-form tags for the entry (replaces existing tags on the entry).',
                    ],
                    'add_people' => [
                        'type' => 'array_string',
                        'max' => 120,
                        'description' => 'People names to add to this entry without removing existing ones.',
                    ],
                    'remove_people' => [
                        'type' => 'array_string',
                        'max' => 120,
                        'description' => 'People names to remove from this entry.',
                    ],
                    'add_tags' => [
                        'type' => 'array_string',
                        'max' => 100,
                        'description' => 'Tags to add to this entry without removing existing ones.',
                    ],
                    'remove_tags' => [
                        'type' => 'array_string',
                        'max' => 100,
                        'description' => 'Tags to remove from this entry.',
                    ],
                ],
            ],
        ];
    }

    /**
     * Normalize aliases and boolean yes/no values for a module payload.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function normalizePayload(string $moduleKey, array $payload): array
    {
        $normalizedKey = self::normalizeModuleKey($moduleKey);
        $definition = self::definitions()[$normalizedKey] ?? null;

        if ($definition === null) {
            return $payload;
        }

        foreach ($definition['aliases'] as $alias => $canonical) {
            if (array_key_exists($alias, $payload) && !array_key_exists($canonical, $payload)) {
                $payload[$canonical] = $payload[$alias];
            }

            unset($payload[$alias]);
        }

        foreach ($definition['fields'] as $fieldName => $fieldConfig) {
            if (!array_key_exists($fieldName, $payload)) {
                continue;
            }

            if (
                $fieldConfig['type'] === 'enum'
                && ($fieldConfig['values'] ?? []) === self::YES_NO
                && is_bool($payload[$fieldName])
            ) {
                $payload[$fieldName] = $payload[$fieldName] ? 'yes' : 'no';
            }
        }

        return $payload;
    }

    /**
     * Build JSON Schema for a single module.
     *
     * @return array<string, mixed>
     */
    public static function jsonSchemaForModule(string $moduleKey): array
    {
        $normalizedKey = self::normalizeModuleKey($moduleKey);
        $definition = self::definitions()[$normalizedKey] ?? null;

        if ($definition === null) {
            return ['type' => 'object'];
        }

        $properties = [];

        foreach ($definition['fields'] as $fieldName => $fieldConfig) {
            $properties[$fieldName] = self::fieldToJsonSchema($fieldConfig);
        }

        if ($normalizedKey === 'reading') {
            $properties['add_books'] = self::bookAddSchema();
            $properties['remove_books'] = self::bookRemoveSchema();
        }

        $schema = [
            'type' => 'object',
            'description' => ModuleCatalog::labelFor($normalizedKey),
            'properties' => $properties,
            'additionalProperties' => false,
        ];

        if ($definition['required'] !== []) {
            $schema['required'] = $definition['required'];
        }

        return $schema;
    }

    /**
     * Build JSON Schema for the top-level `modules` object.
     *
     * @return array<string, mixed>
     */
    public static function jsonSchemaForModulesObject(): array
    {
        $properties = [];

        foreach (self::moduleKeys() as $moduleKey) {
            $properties[$moduleKey] = self::jsonSchemaForModule($moduleKey);
        }

        return [
            'type' => 'object',
            'description' => 'Map of module key to module fields to update.',
            'properties' => $properties,
            'additionalProperties' => false,
        ];
    }

    /**
     * Build JSON Schema for adding books to an entry.
     *
     * @return array<string, mixed>
     */
    public static function bookAddSchema(): array
    {
        return [
            'type' => 'array',
            'description' => 'Books to log on the entry. Each item may be a book title string or an object with name and optional status.',
            'items' => [
                'oneOf' => [
                    [
                        'type' => 'string',
                        'minLength' => 1,
                        'maxLength' => 255,
                    ],
                    [
                        'type' => 'object',
                        'properties' => [
                            'name' => [
                                'type' => 'string',
                                'minLength' => 1,
                                'maxLength' => 255,
                            ],
                            'status' => [
                                'type' => 'string',
                                'enum' => array_map(
                                    static fn(BookStatus $status): string => $status->value,
                                    BookStatus::cases(),
                                ),
                            ],
                        ],
                        'required' => ['name'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
        ];
    }

    /**
     * Build JSON Schema for removing books from an entry.
     *
     * @return array<string, mixed>
     */
    public static function bookRemoveSchema(): array
    {
        return [
            'type' => 'array',
            'description' => 'Book titles to remove from the entry.',
            'items' => [
                'type' => 'string',
                'minLength' => 1,
                'maxLength' => 255,
            ],
        ];
    }

    /**
     * Describe journal capabilities and module schema as structured array.
     *
     * @return array<string, mixed>
     */
    public static function describeForJournal(Journal $journal, string $baseUrl): array
    {
        $activeLayout = $journal
            ->layouts()
            ->where('is_active', true)
            ->with(['layoutModules' => function ($query): void {
                $query->orderBy('column_number')->orderBy('position');
            }])
            ->first();

        $activeModules = GetJournalEntryMarkdownForLLM::moduleKeysForLayout($activeLayout);
        $accessKey = (string) $journal->llm_access_key;
        $baseLlmUrl = mb_rtrim($baseUrl, '/') . '/llm/' . $accessKey;

        $modules = [];
        foreach (self::definitions() as $moduleKey => $definition) {
            $fields = [];
            foreach ($definition['fields'] as $fieldName => $fieldConfig) {
                $fields[$fieldName] = [
                    'type' => $fieldConfig['type'],
                    'required' => in_array($fieldName, $definition['required'], true),
                    'allowed_values' => $fieldConfig['values'] ?? null,
                    'description' => $fieldConfig['description'],
                ];
            }

            $modules[$moduleKey] = [
                'label' => ModuleCatalog::labelFor($moduleKey),
                'active_in_layout' => in_array($moduleKey, $activeModules, true),
                'fields' => $fields,
            ];
        }

        $endpoints = [
            'schema' => 'GET ' . $baseLlmUrl,
            'read_day' => 'GET ' . $baseLlmUrl . '/{year}/{month}/{day}',
            'read_month' => 'GET ' . $baseLlmUrl . '/{year}/{month}',
            'read_year' => 'GET ' . $baseLlmUrl . '/{year}',
            'search' => 'GET ' . $baseLlmUrl . '/search?q=...&from=YYYY-MM-DD&to=YYYY-MM-DD&mood=...&people=...&tags=...',
            'stats' => 'GET ' . $baseLlmUrl . '/stats?from=YYYY-MM-DD&to=YYYY-MM-DD',
            'people_directory' => 'GET ' . $baseLlmUrl . '/people',
            'person_dossier' => 'GET ' . $baseLlmUrl . '/people/{id_or_name}?year=YYYY&month=M&page=1',
            'evidence_read' => 'GET ' . $baseLlmUrl . '/evidence?date=YYYY-MM-DD&from=...&to=...&source_type=...&q=...',
            'events_read' => 'GET ' . $baseLlmUrl . '/events?from=YYYY-MM-DD&to=YYYY-MM-DD',
            'decisions_read' => 'GET ' . $baseLlmUrl . '/decisions',
            'media_read' => 'GET ' . $baseLlmUrl . '/media?media_type=... (alias: ?type=...&topic=...)',
            'graph_read' => 'GET ' . $baseLlmUrl . '/graph',
            'owner_intelligence' => 'GET ' . $baseLlmUrl . '/owner-intelligence?domain=...',
            'mcp' => 'POST ' . $baseLlmUrl . '/mcp',
        ];

        if ($journal->canLlmWrite()) {
            $endpoints['write_day'] = 'PUT|POST ' . $baseLlmUrl . '/{year}/{month}/{day}';
            $endpoints['write_notes'] = 'PUT|POST ' . $baseLlmUrl . '/{year}/{month}/{day}/notes';
            $endpoints['reset_notes'] = 'DELETE ' . $baseLlmUrl . '/{year}/{month}/{day}/notes';
            $endpoints['write_module'] = 'PUT|POST ' . $baseLlmUrl . '/{year}/{month}/{day}/modules/{module}';
            $endpoints['reset_module'] = 'DELETE ' . $baseLlmUrl . '/{year}/{month}/{day}/modules/{module}';
            $endpoints['bulk_write'] = 'POST ' . $baseLlmUrl . '/bulk';
            $endpoints['evidence_write'] = 'POST ' . $baseLlmUrl . '/evidence';
            $endpoints['events_write'] = 'POST ' . $baseLlmUrl . '/events';
            $endpoints['assertions_write'] = 'POST ' . $baseLlmUrl . '/assertions';
            $endpoints['decisions_write'] = 'POST ' . $baseLlmUrl . '/decisions';
            $endpoints['media_write'] = 'POST ' . $baseLlmUrl . '/media';
            $endpoints['graph_edges_write'] = 'POST ' . $baseLlmUrl . '/graph/edges';
            $endpoints['upsert_people_dossiers'] = 'POST|PUT ' . $baseLlmUrl . '/people (or /people/{id_or_name})';
        }

        return [
            'journal' => [
                'name' => $journal->name,
                'access_mode' => $journal->llmAccessMode()->value,
                'can_read' => $journal->canLlmRead(),
                'can_write' => $journal->canLlmWrite(),
                'can_edit_past' => $journal->can_edit_past,
                'active_layout_modules' => $activeModules,
            ],
            'endpoints' => $endpoints,
            'book_statuses' => array_map(
                static fn(BookStatus $status): string => $status->value,
                BookStatus::cases(),
            ),
            'modules' => $modules,
        ];
    }

    public static function toMarkdown(Journal $journal, string $baseUrl): string
    {
        $schema = self::describeForJournal($journal, $baseUrl);
        $journalInfo = $schema['journal'];
        $baseLlmUrl = mb_rtrim($baseUrl, '/') . '/llm/' . (string) $journal->llm_access_key;

        $lines = [];
        $lines[] = sprintf('# JournalOS LLM Interface — %s', $journalInfo['name']);
        $lines[] = '';
        $lines[] = 'Use this document as the authoritative guide to read' . ($journalInfo['can_write'] ? ' and write' : '') . ' entries in this journal.';
        $lines[] = '';
        $lines[] = '## Journal Capabilities';
        $lines[] = sprintf('- Access mode: `%s`', $journalInfo['access_mode']);
        $lines[] = sprintf('- Can read: %s', $journalInfo['can_read'] ? 'Yes' : 'No');
        $lines[] = sprintf('- Can write: %s', $journalInfo['can_write'] ? 'Yes' : 'No');
        $lines[] = sprintf('- Can edit entries older than 7 days: %s', $journalInfo['can_edit_past'] ? 'Yes' : 'No');
        $lines[] = '- Authentication: stateless key embedded in URL (no cookies, no CSRF token, rate limit 60 req/min).';

        if ($journalInfo['active_layout_modules'] !== []) {
            $lines[] = sprintf('- Active layout modules: `%s`', implode('`, `', $journalInfo['active_layout_modules']));
        }

        $lines[] = '';
        $lines[] = '## Endpoints';
        foreach ($schema['endpoints'] as $name => $endpoint) {
            $lines[] = sprintf('- `%s`: `%s`', $name, $endpoint);
        }

        $lines[] = '';
        $lines[] = '## Reading Data (HTTP)';
        $lines[] = '- Read one day (Markdown): `GET ' . $baseLlmUrl . '/2026/1/27`';
        $lines[] = '- Read one month (Markdown): `GET ' . $baseLlmUrl . '/2026/1`';
        $lines[] = '- Read one year (Markdown): `GET ' . $baseLlmUrl . '/2026`';
        $lines[] = '- Search entries (JSON by default, Markdown with `Accept: text/markdown` or `?format=markdown`): `GET ' . $baseLlmUrl . '/search?q=concert&mood=great&from=2025-01-01&to=2026-12-31&people=Marco&tags=concerto`';
        $lines[] = '- Unified Life Timeline (JSON/Markdown): `GET ' . $baseLlmUrl . '/timeline?horizon=month&anchor=2026-06-15&person=Marco`';
        $lines[] = '- Analytics, correlation matrix, baselines & anomalies (JSON/Markdown): `GET ' . $baseLlmUrl . '/stats?from=2025-01-01&to=2026-12-31`';
        $lines[] = '- Life Intelligence natural-language evidence query (JSON/Markdown): `POST ' . $baseLlmUrl . '/intelligence` with `{"question": "..."}`';
        $lines[] = '- Provenance & structured records: `GET ' . $baseLlmUrl . '/assertions`, `GET ' . $baseLlmUrl . '/events`, `GET ' . $baseLlmUrl . '/entities`, `GET ' . $baseLlmUrl . '/goals`, `GET ' . $baseLlmUrl . '/reports`';
        $lines[] = '- Extended tracking records: `GET ' . $baseLlmUrl . '/tracking/health-metrics`, `/tracking/nutrition`, `/tracking/social-interactions`, `/tracking/finance/transactions`';
        $lines[] = '- Read this schema as JSON: `GET ' . $baseLlmUrl . '` with header `Accept: application/json`';
        $lines[] = '- Missing dates return HTTP `404`.';

        if ($journalInfo['can_write']) {
            $lines[] = '';
            $lines[] = '## Writing Data (HTTP)';
            $lines[] = '- All write endpoints accept `PUT` or `POST`, require no CSRF token, create the entry automatically if missing, and validate atomically (all-or-nothing).';
            $lines[] = '- Default response is JSON (`{"data": {...}, "markdown": "..."}`); pass `Accept: text/markdown` to receive Markdown only.';
            $lines[] = '- Status codes: `200` OK, `403` forbidden (read-only or past entry locked), `404` invalid key/date/module, `422` validation error with field details.';
            $lines[] = '';
            $lines[] = '### Update Full Day Entry (`PUT` or `POST /llm/{accessKey}/{year}/{month}/{day}`)';
            $lines[] = '```json';
            $lines[] = '{';
            $lines[] = '  "notes": "Finished the release and went for a run.",';
            $lines[] = '  "append_notes": false,';
            $lines[] = '  "reset_notes": false,';
            $lines[] = '  "modules": {';
            $lines[] = '    "sleep": { "bedtime": "23:00", "wake_up_time": "07:15" },';
            $lines[] = '    "mood": { "mood": "great" },';
            $lines[] = '    "work": { "worked": "yes", "work_mode": "remote", "work_load": "medium" }';
            $lines[] = '  },';
            $lines[] = '  "reset_modules": ["travel"],';
            $lines[] = '  "add_books": [{ "name": "Dune", "status": "continued" }],';
            $lines[] = '  "remove_books": ["Old Book"]';
            $lines[] = '}';
            $lines[] = '```';
            $lines[] = '';
            $lines[] = 'You can also send raw `Content-Type: text/markdown` (or `text/plain`) body directly to write notes (append with `?append=1`).';
            $lines[] = '';
            $lines[] = '### Notes Shorthand (`/notes`)';
            $lines[] = '- Write or append notes: `PUT` or `POST ' . $baseLlmUrl . '/2026/1/27/notes` with `{"notes": "...", "append": true}` (or raw `text/markdown`).';
            $lines[] = '- Clear notes: `DELETE ' . $baseLlmUrl . '/2026/1/27/notes`';
            $lines[] = '';
            $lines[] = '### Single Module Shorthand (`/modules/{module}`)';
            $lines[] = '- Update one module: `PUT` or `POST ' . $baseLlmUrl . '/2026/1/27/modules/sleep` with `{"bedtime": "23:00", "wake_up_time": "07:15"}` (both `snake_case` and `kebab-case` module names are accepted).';
            $lines[] = '- Reset one module: `DELETE ' . $baseLlmUrl . '/2026/1/27/modules/sleep`';
        }

        $lines[] = '';
        $lines[] = '## MCP (Streamable HTTP JSON-RPC 2.0)';
        $lines[] = '- Endpoint: `POST ' . $baseLlmUrl . '/mcp` (`Content-Type: application/json`)';
        $lines[] = '- Methods: `initialize`, `notifications/initialized` (HTTP `202`), `ping`, `tools/list`, `tools/call`.';
        $lines[] = '- Read tools (39): `get_journal_schema`, `get_entry`, `get_entries`, `search_entries`, `get_stats`, `get_assertions`, `get_events`, `get_entities`, `get_timeline`, `get_goals`, `ask_life_intelligence`, `list_reports`, `get_knowledge_graph`, `get_life_impacts`, `get_decisions`, `get_media`, `get_finance_summary`, `search_ai_memory`, `get_life_insights`, `run_life_simulation`, `get_pending_raw_evidence`, `get_people_intelligence`, `get_owner_intelligence`, `get_data_quality`, `get_life_patterns`, `get_personal_evolution`, `get_predictions`, `get_behavioral_intelligence`, `get_decision_analysis`, `list_scenarios`, `compare_scenarios`, `get_self_analysis`, `get_ml_status`, `list_ml_models`, `get_ml_predictions`, `get_ml_analytics_overlay`, `get_recommendations`, `get_raw_evidence`, `list_attachments`.';
        if ($journalInfo['can_write']) {
            $lines[] = '- Write tools (37): `update_entry`, `update_notes`, `reset_notes`, `update_module`, `reset_module`, `manage_reading_books`, `bulk_update_entries`, `record_assertion`, `record_event`, `log_health_metric`, `log_nutrition_item`, `log_social_interaction`, `log_financial_transaction`, `log_digital_activity`, `manage_goal`, `generate_report`, `delete_report`, `record_decision`, `record_media`, `record_raw_evidence`, `upload_attachment`, `resolve_validation_issue`, `discover_life_patterns`, `update_pattern_status`, `record_personal_belief`, `generate_predictions`, `evaluate_predictions`, `update_behavioral_experiment`, `create_life_scenario`, `generate_self_analysis`, `train_ml_model`, `run_ml_inference`, `submit_ml_feedback`, `rollback_ml_model`, `submit_day_synthesis`, `synthesize_day_with_ai`, `upsert_person_dossier`.';
        } else {
            $lines[] = '- Write tools are disabled in `read` mode.';
        }

        $lines[] = '';
        $lines[] = '## Evidence & Provenance Contract';
        $lines[] = 'Keep **primary verbatim sources** separate from synthesized diary `notes` so local models can always perform fact-checking and counter-analysis.';
        $lines[] = '';
        $lines[] = '### 1. Immutable Raw Evidence (`POST /evidence` & `GET /evidence`)';
        $lines[] = '- Supported `source_type`: `whatsapp`, `sms`, `audio_transcript`, `photo_ocr`, `pdf`, `email`, `csv`, `note_raw`, `other`.';
        $lines[] = '- Accepts either a single JSON object or `{"items": [ ... ]}` (up to 100 items per call). Deduplicated idempotently by `sha256` (auto-computed if omitted).';
        $lines[] = '- Users can also upload WhatsApp `.zip` / `.txt` chat exports under **Settings → Integrations & Imports (`whatsapp_zip`)**; transcripts are automatically grouped per day in `raw_evidence` (`source_type = "whatsapp"`), contacts are resolved, and AI Review Inbox drafts can be queued.';
        $lines[] = '- Query params for `GET ' . $baseLlmUrl . '/evidence`: `date`, `from`, `to`, `source_type`, `q`, `limit` (1–200), `page`.';
        $lines[] = '```json';
        $lines[] = '{';
        $lines[] = '  "date": "2026-12-19",';
        $lines[] = '  "source_type": "whatsapp",';
        $lines[] = '  "source_identifier": "whatsapp:+393481234567:2026-12-19",';
        $lines[] = '  "raw_excerpt_or_transcript": "[21:14] Marco: Ci vediamo alle 21:30 al Tablo.",';
        $lines[] = '  "metadata_json": { "chat": "Marco Rossi", "message_count": 1 }';
        $lines[] = '}';
        $lines[] = '```';
        $lines[] = '';
        $lines[] = '### 2. Life Events with Provenance (`POST /events`)';
        $lines[] = '- Attach `source_type`, `source_identifier`, `source_timestamp`, and `evidence_excerpt` directly to every extracted event.';
        $lines[] = '- **Knowledge Graph rule:** `person <-> person` edges are created ONLY from co-participation in the same single `LifeEvent` (`people[]`), declared family/partner relationships in People dossiers, or explicit `POST /graph/edges` — NEVER from mere same-day `people_tags` co-occurrence.';
        $lines[] = '```json';
        $lines[] = '{';
        $lines[] = '  "event_type": "dinner",';
        $lines[] = '  "name": "Cena al Tablo con Giovanni e Ilaria",';
        $lines[] = '  "event_date": "2026-12-19",';
        $lines[] = '  "people": ["Giovanni", "Ilaria"],';
        $lines[] = '  "locations": ["Tablo, Corso Spezia"],';
        $lines[] = '  "source_type": "whatsapp",';
        $lines[] = '  "source_identifier": "whatsapp:gruppo-amici:2026-12-19",';
        $lines[] = '  "evidence_excerpt": "Prenotato al Tablo alle 21:00 per 3",';
        $lines[] = '  "inference_level": "extracted",';
        $lines[] = '  "confidence": 0.95';
        $lines[] = '}';
        $lines[] = '```';
        $lines[] = '';
        $lines[] = '### 3. Structured Assertions with Provenance (`POST /assertions`)';
        $lines[] = '```json';
        $lines[] = '{';
        $lines[] = '  "domain": "health",';
        $lines[] = '  "attribute_key": "resting_heart_rate",';
        $lines[] = '  "value": 54,';
        $lines[] = '  "unit": "bpm",';
        $lines[] = '  "observed_at": "2026-12-19",';
        $lines[] = '  "inference_level": "observed",';
        $lines[] = '  "source_type": "wearable",';
        $lines[] = '  "source_identifier": "garmin:2026-12-19",';
        $lines[] = '  "evidence_excerpt": "RHR daily summary: 54 bpm"';
        $lines[] = '}';
        $lines[] = '```';
        $lines[] = '';
        $lines[] = '### 4. Decisions (`POST /decisions`)';
        $lines[] = '```json';
        $lines[] = '{';
        $lines[] = '  "title": "Switch homelab storage to ZFS mirror",';
        $lines[] = '  "decided_at": "2026-12-19",';
        $lines[] = '  "domain": "personal",';
        $lines[] = '  "context": "Frequent SMART warnings on single disk",';
        $lines[] = '  "alternatives": ["Single NVMe", "ZFS mirror"],';
        $lines[] = '  "selected_option": "ZFS mirror",';
        $lines[] = '  "expected_outcomes": "Zero downtime on disk failure",';
        $lines[] = '  "related_project": "homelab"';
        $lines[] = '}';
        $lines[] = '```';
        $lines[] = '';
        $lines[] = '### 5. Media & Cultural Intelligence (`POST /media` & `GET /media`)';
        $lines[] = '- Allowed `media_type` values: `movie`, `series`, `music`, `album`, `book`, `audiobook`, `podcast`, `videogame`, `documentary`, `course`, `article`, `tech`.';
        $lines[] = '- `GET ' . $baseLlmUrl . '/media` accepts both `?media_type=` and alias `?type=` (plus optional `?topic=`), and **always returns unfiltered `by_type` counts** alongside `filtered_total`.';
        $lines[] = '```json';
        $lines[] = '{';
        $lines[] = '  "media_type": "movie",';
        $lines[] = '  "title": "Heat",';
        $lines[] = '  "creator": "Michael Mann",';
        $lines[] = '  "consumed_at": "2026-12-19",';
        $lines[] = '  "completion_status": "completed",';
        $lines[] = '  "rating": 9,';
        $lines[] = '  "topics": ["cinema", "thriller"],';
        $lines[] = '  "related_people": ["Marco"]';
        $lines[] = '}';
        $lines[] = '```';
        $lines[] = '';
        $lines[] = '### 6. Explicit Knowledge Graph Edges (`POST /graph/edges`)';
        $lines[] = '- Use this to record confirmed relationships (`person <-> person`, `person <-> project`, etc.) directly.';
        $lines[] = '```json';
        $lines[] = '{';
        $lines[] = '  "source_node_type": "person",';
        $lines[] = '  "source_label": "Marco Rossi",';
        $lines[] = '  "relation_type": "colleague_of",';
        $lines[] = '  "target_node_type": "person",';
        $lines[] = '  "target_label": "Luca Bianchi",';
        $lines[] = '  "valid_from": "2023-01-01"';
        $lines[] = '}';
        $lines[] = '```';
        $lines[] = '';
        $lines[] = '### 7. Binary Attachments — Photos, Audio, Screenshots, PDFs (`POST /attachments` & `GET /attachments`)';
        $lines[] = '- Upload original binary files (max 25 MiB) linked to a journal day (`date`) and/or `life_event_id`. Deduplicated idempotently by `sha256` (re-uploading returns HTTP `200` with `deduplicated: 1` and backfills missing caption/links).';
        $lines[] = '- **Multipart upload:** `curl -X POST "' . $baseLlmUrl . '/attachments" -F "file=@photo.jpg" -F "date=2026-12-19" -F "caption=Cena al Tablo" -F "source_reference=whatsapp:marco:photo.jpg"`';
        $lines[] = '- **JSON base64 upload (or MCP `upload_attachment`):** `{ "filename": "note.m4a", "content_base64": "...", "date": "2026-12-19", "caption": "Vocale su progetto" }`';
        $lines[] = '- **List & deduplicate:** `GET ' . $baseLlmUrl . '/attachments?date=YYYY-MM-DD&sha256=...&mime_type=image/&q=...` (returns `download_url` pointing to `GET ' . $baseLlmUrl . '/attachments/{id}`).';

        $lines[] = '';
        $lines[] = '## People Intelligence & Psychological Profiling Instructions';
        $lines[] = 'Whenever you analyze chats (WhatsApp/SMS/Telegram/email), audio transcripts, photos, or diary notes involving a person, enrich their structured People Intelligence dossier via `POST ' . $baseLlmUrl . '/people` (or MCP `upsert_person_dossier`, or `people_profiles` inside `POST /bulk`). Always use `merge: true` so existing facts are preserved.';
        $lines[] = '';
        $lines[] = '**Strict anti-hallucination rule:** only record biographical facts (spouse, children, parents, siblings, pets, job, city) explicitly supported by source text; cite concrete `YYYY-MM-DD` dates; distinguish observed facts from psychological hypotheses.';
        $lines[] = '';
        $lines[] = 'Extract and populate ALL relevant dimensions:';
        $lines[] = '1. **Canonical Identity & Aliases:** canonical full name + all chat nicknames/phone labels in `aliases` (prevents duplicates).';
        $lines[] = '2. **Biographical & Family Network (`biographical`):** `relationship_role`, `relationship_status` (`partner|ex_partner|spouse|family|close_friend|friend|colleague|professional|acquaintance|estranged|other`), `relationship_duration_summary`, `birth_date_or_age`, `city_or_residence`, `occupation`, `spouse_or_partner`, `children`, `parents`, `siblings_and_relatives`, `pets` (species + name), `important_dates_and_preferences`.';
        $lines[] = '3. **Writing & Communication Style (`psychological.writing_and_communication_style`):** register, message length, voice notes vs text, reply latency, irony/humor, passive-aggressiveness, blocking/silence patterns, tone shifts under stress.';
        $lines[] = '4. **Behavioral Patterns & Cycles (`psychological.behavioral_patterns`):** recurring emotional reactions, conflict escalation vs repair, avoidance/defense mechanisms, coping patterns under pressure.';
        $lines[] = '5. **Words vs Actions (`psychological.words_vs_actions`):** dated entries `{date, stated, action, alignment, note}` comparing promises/claims against actual behavior.';
        $lines[] = '6. **External Influences (`psychological.external_influences`):** `{person, relation, effect, dates}` documenting how family members, ex-partners, or close friends influence their mood, decisions, or attitude.';
        $lines[] = '7. **Values, Needs & Fears (`psychological.values_needs_fears`):** declared values vs revealed priorities, emotional needs, recurring insecurities.';
        $lines[] = '8. **Interaction Playbook (`psychological.interaction_playbook`):** `optimal_approach`, `what_works`, `what_to_avoid`, `healthy_boundaries`.';
        $lines[] = '';
        $lines[] = '```json';
        $lines[] = '{';
        $lines[] = '  "name": "Full Name",';
        $lines[] = '  "aliases": ["Nickname", "Chat Label"],';
        $lines[] = '  "merge": true,';
        $lines[] = '  "biographical": {';
        $lines[] = '    "relationship_role": "Ex-Partner",';
        $lines[] = '    "relationship_status": "ex_partner",';
        $lines[] = '    "relationship_duration_summary": "Partner 2022-2026 (4 years)",';
        $lines[] = '    "spouse_or_partner": "",';
        $lines[] = '    "children": [],';
        $lines[] = '    "parents": ["Mother Name", "Father Name"],';
        $lines[] = '    "pets": ["Dog Name (dog)"]';
        $lines[] = '  },';
        $lines[] = '  "psychological": {';
        $lines[] = '    "writing_and_communication_style": ["Uses short voice notes when upset; irony in relaxed chats (2026-11-18)."],';
        $lines[] = '    "behavioral_patterns": ["Withdraws or blocks contacts after direct confrontation (2026-12-18)."],';
        $lines[] = '    "words_vs_actions": [{ "date": "2026-11-13", "stated": "Claimed calm closure", "action": "Initiated polemical messages later that evening", "alignment": "mismatch" }],';
        $lines[] = '    "external_influences": [{ "person": "Family Member", "relation": "mother", "effect": "Amplifies stress during holidays", "dates": ["2026-12-24"] }],';
        $lines[] = '    "values_needs_fears": ["High sensitivity to control and perceived judgment"],';
        $lines[] = '    "interaction_playbook": { "optimal_approach": ["Keep messages calm, factual, and brief"], "what_to_avoid": ["Reacting immediately to provocative texts"], "healthy_boundaries": ["Maintain clear distance when tone escalates"] }';
        $lines[] = '  }';
        $lines[] = '}';
        $lines[] = '```';

        if ($journalInfo['can_write']) {
            $lines[] = '';
            $lines[] = '## Writable Modules & Allowed Values';
            $lines[] = '';

            foreach ($schema['modules'] as $moduleKey => $moduleInfo) {
                $activeTag = $moduleInfo['active_in_layout'] ? ' (active)' : '';
                $lines[] = sprintf('### `%s` — %s%s', $moduleKey, $moduleInfo['label'], $activeTag);

                foreach ($moduleInfo['fields'] as $fieldName => $field) {
                    $allowed = $field['allowed_values'] !== null
                        ? ' — values: `' . implode('`, `', $field['allowed_values']) . '`'
                        : '';
                    $required = $field['required'] ? ' (required)' : '';
                    $lines[] = sprintf('- `%s` (%s%s): %s%s', $fieldName, $field['type'], $required, $field['description'], $allowed);
                }

                if ($moduleKey === 'reading') {
                    $lines[] = sprintf(
                        '- `add_books`: array of titles or `{name, status}` where status is one of `%s`',
                        implode('`, `', $schema['book_statuses']),
                    );
                    $lines[] = '- `remove_books`: array of book titles to remove from the entry';
                }

                $lines[] = '';
            }
        }

        return mb_rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * @param  array{
     *   type: 'enum'|'array_enum'|'time'|'string'|'integer'|'array_string'|'string_or_array',
     *   values?: array<int, string>,
     *   min?: int,
     *   max?: int,
     *   description: string
     * }  $fieldConfig
     * @return array<string, mixed>
     */
    private static function fieldToJsonSchema(array $fieldConfig): array
    {
        return match ($fieldConfig['type']) {
            'enum' => [
                'type' => 'string',
                'enum' => $fieldConfig['values'] ?? [],
                'description' => $fieldConfig['description'],
            ],
            'array_enum' => [
                'type' => 'array',
                'minItems' => 1,
                'items' => [
                    'type' => 'string',
                    'enum' => $fieldConfig['values'] ?? [],
                ],
                'description' => $fieldConfig['description'],
            ],
            'time' => [
                'type' => 'string',
                'pattern' => '^([01][0-9]|2[0-3]):[0-5][0-9]$',
                'description' => $fieldConfig['description'],
            ],
            'string' => [
                'type' => 'string',
                'maxLength' => $fieldConfig['max'] ?? 1000,
                'description' => $fieldConfig['description'],
            ],
            'integer' => array_filter([
                'type' => 'integer',
                'minimum' => $fieldConfig['min'] ?? null,
                'maximum' => $fieldConfig['max'] ?? null,
                'description' => $fieldConfig['description'],
            ], static fn(mixed $val): bool => $val !== null),
            'array_string' => [
                'type' => 'array',
                'items' => [
                    'type' => 'string',
                    'maxLength' => $fieldConfig['max'] ?? 120,
                ],
                'description' => $fieldConfig['description'],
            ],
            'string_or_array' => [
                'oneOf' => [
                    [
                        'type' => 'string',
                        'maxLength' => 1000,
                    ],
                    [
                        'type' => 'array',
                        'items' => [
                            'type' => 'string',
                            'maxLength' => $fieldConfig['max'] ?? 100,
                        ],
                    ],
                ],
                'description' => $fieldConfig['description'],
            ],
        };
    }
}
