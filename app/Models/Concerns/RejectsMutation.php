<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use LogicException;

trait RejectsMutation
{
    public static function bootRejectsMutation(): void
    {
        static::updating(function (): void {
            throw new LogicException('This record is append-only.');
        });

        static::deleting(function (): void {
            throw new LogicException('This record is append-only.');
        });
    }
}
