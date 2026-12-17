<?php

declare(strict_types=1);

namespace App\Enums;

enum EntityType: string
{
    case Person = 'person';
    case Organization = 'organization';
    case Location = 'location';
    case Project = 'project';
    case Activity = 'activity';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
