<?php

declare(strict_types=1);

namespace App\Enums;

enum EventStatus: string
{
    case Planned = 'planned';
    case Actual = 'actual';
    case Reported = 'reported';
    case Inferred = 'inferred';
    case Cancelled = 'cancelled';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
