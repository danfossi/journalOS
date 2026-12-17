<?php

declare(strict_types=1);

namespace App\Enums;

enum InferenceLevel: string
{
    case Observed = 'observed';
    case Extracted = 'extracted';
    case Inferred = 'inferred';
    case Calculated = 'calculated';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $case): string => $case->value, self::cases());
    }
}
