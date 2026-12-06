<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Models\Activity;
use Closure;
use Illuminate\Support\Facades\Auth;

final class Tenancy
{
    /**
     * Run a callback with the company scope removed. Every call is audited.
     * Super Admin code is the only caller.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function without(Closure $callback, string $reason): mixed
    {
        $context = app(TenantContext::class);
        $previous = $context->isBypassed();
        $context->bypass(true);

        try {
            $activity = activity()
                ->event('tenancy.bypass')
                ->withProperties(['reason' => $reason])
                ->tap(function (Activity $record) use ($context): void {
                    $record->company_id = $context->id();
                });

            $user = Auth::user();

            if ($user !== null) {
                $activity->causedBy($user);
            }

            $activity->log($reason);

            return $callback();
        } finally {
            $context->bypass($previous);
        }
    }
}
