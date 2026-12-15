<?php

declare(strict_types=1);

namespace App\Enums;

enum LlmAccessMode: string
{
    case NONE = 'none';
    case READ = 'read';
    case READ_WRITE = 'read_write';

    public function canRead(): bool
    {
        return $this !== self::NONE;
    }

    public function canWrite(): bool
    {
        return $this === self::READ_WRITE;
    }

    public function label(): string
    {
        return match ($this) {
            self::NONE => __('Disabled'),
            self::READ => __('Read-only'),
            self::READ_WRITE => __('Read and write'),
        };
    }
}
