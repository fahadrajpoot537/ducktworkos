<?php

declare(strict_types=1);

namespace App\Enums;

enum ReplacementFlag: string
{
    case None = 'none';
    case Watch = 'watch';
    case Recommended = 'recommended';

    public function rank(): int
    {
        return match ($this) {
            self::None => 0,
            self::Watch => 1,
            self::Recommended => 2,
        };
    }
}
