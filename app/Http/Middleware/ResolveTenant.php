<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $context = app(TenantContext::class);
        $context->forget();

        $user = $request->user();

        if ($user instanceof User && is_numeric($user->company_id)) {
            $context->set((int) $user->company_id);
            setPermissionsTeamId((int) $user->company_id);
        }

        return $next($request);
    }
}
