<?php

declare(strict_types=1);

namespace App\Services\Operations;

use Illuminate\Support\Facades\Schema;

final class SchemaReady
{
    public static function has(string $table): bool
    {
        return Schema::hasTable($table);
    }
}
