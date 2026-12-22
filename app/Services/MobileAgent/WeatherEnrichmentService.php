<?php

declare(strict_types=1);

namespace App\Services\MobileAgent;

use App\Models\Journal;
use App\Models\MobileEvidenceItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Resolves daily weather conditions & astronomical daylight duration from Open-Meteo
 * using device GPS coordinates (with fallback to the journal's latest GPS fix or Torino).
 * Always falls back gracefully offline to pure astronomical daylight calculation.
 */
final class WeatherEnrichmentService
{
    public const float DEFAULT_LAT = 45.0703;

    public const float DEFAULT_LON = 7.6869;

    public const string DEFAULT_CITY = 'Torino';

    /**
     * @return array{
     *   condition?: string,
     *   temperature_range?: string,
     *   precipitation?: string,
     *   daylight: string,
     *   daylight_hours: float,
     *   temp_min_c?: float,
     *   temp_max_c?: float,
     *   precipitation_mm?: float,
     *   city: string,
     *   source: string
     * }
     */
    public function resolveForDate(
        string $dateStr,
        ?float $lat = null,
        ?float $lon = null,
        ?string $placeName = null,
        ?Journal $journal = null,
    ): array {
        $day = Date::parse($dateStr)->startOfDay();

        if (($lat === null || $lon === null) && $journal !== null) {
            [$fallbackLat, $fallbackLon, $fallbackPlace] = $this->latestKnownJournalLocation($journal);
            $lat ??= $fallbackLat;
            $lon ??= $fallbackLon;
            $placeName ??= $fallbackPlace;
        }

        $resolvedLat = $lat ?? self::DEFAULT_LAT;
        $resolvedLon = $lon ?? self::DEFAULT_LON;
        $city = is_string($placeName) && mb_trim($placeName) !== '' ? mb_trim($placeName) : self::DEFAULT_CITY;

        $daylightHours = $this->calculateDaylightHours($resolvedLat, $day);
        $daylightBucket = $this->mapDaylightBucket($daylightHours);

        $roundedLat = number_format($resolvedLat, 2, '.', '');
        $roundedLon = number_format($resolvedLon, 2, '.', '');
        $cacheKey = "weather:v1:{$roundedLat}:{$roundedLon}:{$day->toDateString()}";

        /** @var array<string, mixed>|null $cached */
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && isset($cached['condition'])) {
            return array_merge([
                'daylight' => $daylightBucket,
                'daylight_hours' => $daylightHours,
                'city' => $city,
                'source' => 'open_meteo_cache',
            ], $cached);
        }

        $remote = $this->fetchFromOpenMeteo($day, $resolvedLat, $resolvedLon);
        if ($remote !== null) {
            $remote['daylight'] = $daylightBucket;
            $remote['daylight_hours'] = $daylightHours;
            $remote['city'] = $city;
            $remote['source'] = 'open_meteo';

            Cache::put($cacheKey, $remote, now()->addDays(30));

            return $remote;
        }

        return [
            'daylight' => $daylightBucket,
            'daylight_hours' => $daylightHours,
            'city' => $city,
            'source' => 'astronomical_offline',
        ];
    }

    /**
     * Pure astronomical daylight duration estimate (hours) based on latitude & day-of-year.
     */
    public function calculateDaylightHours(float $latitudeDeg, Carbon $date): float
    {
        $dayOfYear = (int) $date->format('z') + 1;
        $latRad = deg2rad(max(-66.0, min(66.0, $latitudeDeg)));
        $declination = deg2rad(23.44) * sin(deg2rad((360.0 / 365.0) * ($dayOfYear - 81)));
        $cosH = -tan($latRad) * tan($declination);
        $cosH = max(-1.0, min(1.0, $cosH));
        $hourAngleDeg = rad2deg(acos($cosH));

        return round((2.0 * $hourAngleDeg) / 15.0, 2);
    }

    public function mapDaylightBucket(float $hours): string
    {
        if ($hours < 10.0) {
            return 'very_short';
        }
        if ($hours <= 14.0) {
            return 'normal';
        }

        return 'very_long';
    }

    public static function mapWmoCondition(int $wmoCode, float $precipMm): string
    {
        if (in_array($wmoCode, [71, 73, 75, 77, 85, 86], true)) {
            return 'snow';
        }
        if (in_array($wmoCode, [51, 53, 55, 56, 57, 61, 63, 65, 66, 67, 80, 81, 82, 95, 96, 99], true) || $precipMm >= 2.0) {
            return 'rain';
        }
        if (in_array($wmoCode, [0, 1], true)) {
            return 'sunny';
        }
        if (in_array($wmoCode, [2], true)) {
            return 'mixed';
        }

        return 'cloudy';
    }

    public static function mapTemperatureRange(float $tempC): string
    {
        if ($tempC < 5.0) {
            return 'very_cold';
        }
        if ($tempC < 14.0) {
            return 'cold';
        }
        if ($tempC < 22.0) {
            return 'mild';
        }
        if ($tempC <= 28.0) {
            return 'warm';
        }

        return 'hot';
    }

    public static function mapPrecipitationBucket(float $precipMm): string
    {
        if ($precipMm < 0.5) {
            return 'none';
        }
        if ($precipMm <= 8.0) {
            return 'light';
        }

        return 'heavy';
    }

    /**
     * @return array{0: float|null, 1: float|null, 2: string|null}
     */
    private function latestKnownJournalLocation(Journal $journal): array
    {
        $latestGps = MobileEvidenceItem::query()
            ->where('journal_id', $journal->id)
            ->whereIn('collector_id', ['gps_location', 'weather_context'])
            ->orderByDesc('occurred_at')
            ->first(['payload']);

        $p = is_array($latestGps?->payload) ? $latestGps->payload : [];
        $lat = isset($p['latitude']) && is_numeric($p['latitude']) ? (float) $p['latitude'] : null;
        $lon = isset($p['longitude']) && is_numeric($p['longitude']) ? (float) $p['longitude'] : null;
        $place = is_string($p['city'] ?? $p['place_name'] ?? null) ? mb_trim((string) ($p['city'] ?? $p['place_name'])) : null;
        if ($place !== null && str_contains($place, ',')) {
            $place = mb_trim(explode(',', $place)[0]);
        }

        return [$lat, $lon, $place];
    }

    /**
     * @return array{condition: string, temperature_range: string, precipitation: string, temp_min_c: float, temp_max_c: float, precipitation_mm: float}|null
     */
    private function fetchFromOpenMeteo(Carbon $day, float $lat, float $lon): ?array
    {
        // Do not hit external weather APIs for future dates beyond forecast horizon
        if ($day->gt(now()->addDays(10)->endOfDay())) {
            return null;
        }

        $isArchive = $day->lt(now()->subDays(5)->startOfDay());
        $endpoint = $isArchive
            ? 'https://archive-api.open-meteo.com/v1/archive'
            : 'https://api.open-meteo.com/v1/forecast';

        $dateStr = $day->toDateString();

        try {
            $resp = Http::timeout(3)
                ->acceptJson()
                ->get($endpoint, [
                    'latitude' => round($lat, 4),
                    'longitude' => round($lon, 4),
                    'start_date' => $dateStr,
                    'end_date' => $dateStr,
                    'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum',
                    'timezone' => 'auto',
                ]);

            if (!$resp->successful()) {
                return null;
            }

            $daily = $resp->json('daily');
            if (!is_array($daily)) {
                return null;
            }

            $code = isset($daily['weather_code'][0]) && is_numeric($daily['weather_code'][0]) ? (int) $daily['weather_code'][0] : 3;
            $maxC = isset($daily['temperature_2m_max'][0]) && is_numeric($daily['temperature_2m_max'][0]) ? (float) $daily['temperature_2m_max'][0] : null;
            $minC = isset($daily['temperature_2m_min'][0]) && is_numeric($daily['temperature_2m_min'][0]) ? (float) $daily['temperature_2m_min'][0] : null;
            $precipMm = isset($daily['precipitation_sum'][0]) && is_numeric($daily['precipitation_sum'][0]) ? (float) $daily['precipitation_sum'][0] : 0.0;

            if ($maxC === null || $minC === null) {
                return null;
            }

            $avgC = ($maxC + $minC) / 2.0;

            return [
                'condition' => self::mapWmoCondition($code, $precipMm),
                'temperature_range' => self::mapTemperatureRange($avgC),
                'precipitation' => self::mapPrecipitationBucket($precipMm),
                'temp_min_c' => round($minC, 1),
                'temp_max_c' => round($maxC, 1),
                'precipitation_mm' => round($precipMm, 1),
            ];
        } catch (Throwable) {
            return null;
        }
    }
}
