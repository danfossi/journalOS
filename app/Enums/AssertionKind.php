<?php

declare(strict_types=1);

namespace App\Enums;

enum AssertionKind: string
{
    case Fact = 'fact';
    case Observation = 'observation';
    case Derived = 'derived';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
