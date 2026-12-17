<?php

declare(strict_types=1);

namespace App\Enums;

enum TemporalPrecision: string
{
    case Exact = 'exact';
    case Minute = 'minute';
    case Hour = 'hour';
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';
    case Approximate = 'approximate';
    case Unknown = 'unknown';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
