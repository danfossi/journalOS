<?php

declare(strict_types=1);

namespace App\Enums;

enum MissingDataState: string
{
    case Present = 'true';
    case Absent = 'false';
    case Unknown = 'null';
    case NotApplicable = 'not_applicable';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
