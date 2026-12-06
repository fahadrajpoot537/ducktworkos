<?php

declare(strict_types=1);

use App\Support\Tenancy\Tenancy;

if (! function_exists('withoutTenancy')) {
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    function withoutTenancy(Closure $callback, string $reason): mixed
    {
        return Tenancy::without($callback, $reason);
    }
}
