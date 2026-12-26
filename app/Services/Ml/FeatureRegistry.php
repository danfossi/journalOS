<?php

declare(strict_types=1);

namespace App\Services\Ml;

use App\Models\MlFeatureDefinition;

/**
 * Canonical catalog and registry of versioned, sensitivity-classified ML features.
 */
final class FeatureRegistry
{
    public const string SCHEMA_VERSION = '1.0.0';

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            self::def('mood_score', 'Mood Score (1–5)', 'emotional', 'Mapped ordinal mood rating.', 'float', ['module_mood.mood'], 'standard', 'daily_observation'),
            self::def('energy_score', 'Energy Score (1–5)', 'emotional', 'Mapped ordinal energy rating.', 'float', ['module_energy.energy'], 'standard', 'daily_observation'),
            self::def('sleep_hours', 'Sleep Duration (hours)', 'health', 'Nightly sleep duration in hours.', 'float', ['module_sleep.sleep_duration_in_minutes'], 'standard', 'daily_observation'),
            self::def('sleep_quality_score', 'Sleep Quality (1–5)', 'health', 'Mapped ordinal sleep quality.', 'float', ['module_sleep.sleep_quality'], 'standard', 'daily_observation'),
            self::def('did_workout', 'Physical Activity Flag', 'fitness', '1 if physical activity logged, 0 if explicitly no, null if unknown.', 'binary', ['module_physical_activity.has_done_physical_activity'], 'standard', 'daily_observation'),
            self::def('workout_duration_min', 'Workout Duration (min)', 'fitness', 'Duration of physical activity in minutes.', 'float', ['module_physical_activity.duration_minutes'], 'standard', 'daily_observation'),
            self::def('worked', 'Worked Flag', 'productivity', '1 if worked, 0 if explicitly no, null if unknown.', 'binary', ['module_work.worked'], 'standard', 'daily_observation'),
            self::def('work_load_score', 'Work Load Score (1–3)', 'productivity', 'light=1, medium=2, heavy=3.', 'float', ['module_work.work_load'], 'standard', 'daily_observation'),
            self::def('work_procrastinated', 'Procrastination Flag', 'productivity', '1 if procrastinated, 0 if explicitly no.', 'binary', ['module_work.work_procrastinated'], 'standard', 'daily_observation'),
            self::def('cognitive_load_score', 'Cognitive Load (1–4)', 'productivity', 'very low=1, low=2, high=3, overwhelming=4.', 'float', ['module_cognitive_load.cognitive_load'], 'standard', 'daily_observation'),
            self::def('social_density_score', 'Social Density (0–2)', 'social', 'alone=0, few people=1, crowd=2.', 'float', ['module_social_density.social_density'], 'standard', 'daily_observation'),
            self::def('did_hobbies', 'Hobbies Flag', 'habits', '1 if hobbies logged, 0 if explicitly no.', 'binary', ['module_hobbies.did_hobbies'], 'standard', 'daily_observation'),
            self::def('hobby_duration_min', 'Hobby Duration (min)', 'habits', 'Duration of leisure/hobbies in minutes.', 'float', ['module_hobbies.duration_minutes'], 'standard', 'daily_observation'),
            self::def('alcohol_level', 'Alcohol Level (0–3)', 'habits', 'none=0, light=1, moderate=2, heavy=3.', 'float', ['module_substances_habits.alcohol'], 'sensitive', 'daily_observation'),
            self::def('caffeine_cups', 'Caffeine Cups', 'habits', 'Number of caffeine cups recorded.', 'float', ['module_substances_habits.caffeine_cups'], 'sensitive', 'daily_observation'),
            self::def('day_of_week_sin', 'Day-of-Week (sin)', 'temporal', 'Cyclical sine encoding of weekday.', 'float', ['journal_entries.year/month/day'], 'standard', 'calendar_feature'),
            self::def('day_of_week_cos', 'Day-of-Week (cos)', 'temporal', 'Cyclical cosine encoding of weekday.', 'float', ['journal_entries.year/month/day'], 'standard', 'calendar_feature'),
            self::def('is_weekend', 'Weekend Flag', 'temporal', '1 on Saturday/Sunday, else 0.', 'binary', ['journal_entries.year/month/day'], 'standard', 'calendar_feature'),
            self::def('mood_lag_1', 'Mood Lag t-1', 'emotional', 'Previous observed day mood score (strictly past).', 'float', ['mood_score@t-1'], 'standard', 'lagged_past'),
            self::def('energy_lag_1', 'Energy Lag t-1', 'emotional', 'Previous observed day energy score (strictly past).', 'float', ['energy_score@t-1'], 'standard', 'lagged_past'),
            self::def('sleep_lag_1', 'Sleep Lag t-1', 'health', 'Previous observed night sleep hours (strictly past).', 'float', ['sleep_hours@t-1'], 'standard', 'lagged_past'),
            self::def('mood_rolling_7d', 'Mood Rolling Mean (7d past)', 'emotional', 'Trailing 7-day average strictly before day t.', 'float', ['mood_score@t-7..t-1'], 'standard', 'rolling_past'),
            self::def('energy_rolling_7d', 'Energy Rolling Mean (7d past)', 'emotional', 'Trailing 7-day average strictly before day t.', 'float', ['energy_score@t-7..t-1'], 'standard', 'rolling_past'),
            self::def('sleep_rolling_7d', 'Sleep Rolling Mean (7d past)', 'health', 'Trailing 7-day average strictly before day t.', 'float', ['sleep_hours@t-7..t-1'], 'standard', 'rolling_past'),
            self::def('workout_rolling_7d', 'Workout Rate (7d past)', 'fitness', 'Trailing 7-day workout rate strictly before day t.', 'float', ['did_workout@t-7..t-1'], 'standard', 'rolling_past'),
        ];
    }

    public function syncToDatabase(): int
    {
        $count = 0;
        foreach (self::definitions() as $def) {
            MlFeatureDefinition::query()->updateOrCreate(
                ['feature_key' => $def['feature_key']],
                $def,
            );
            $count++;
        }

        return $count;
    }

    /**
     * @param  array<int, string>  $sourceFields
     * @return array<string, mixed>
     */
    private static function def(
        string $key,
        string $name,
        string $domain,
        string $description,
        string $dataType,
        array $sourceFields,
        string $sensitivity,
        string $temporalSemantics,
    ): array {
        return [
            'feature_key' => $key,
            'name' => $name,
            'domain' => $domain,
            'description' => $description,
            'data_type' => $dataType,
            'source_fields' => $sourceFields,
            'transformation_spec' => null,
            'version' => self::SCHEMA_VERSION,
            'missing_policy' => 'preserve_null',
            'sensitivity' => $sensitivity,
            'temporal_semantics' => $temporalSemantics,
            'is_active' => true,
        ];
    }
}
