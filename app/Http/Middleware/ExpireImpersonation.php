<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Impersonation\ImpersonationManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ExpireImpersonation
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app(ImpersonationManager::class)->expireIfNeeded($request)) {
            return redirect()->route('admin.dashboard')->with('error', 'Impersonation expired.');
        }

        return $next($request);
    }
}
