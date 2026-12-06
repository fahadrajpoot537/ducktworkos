<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Support\Impersonation\ImpersonationManager;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Symfony\Component\HttpFoundation\Response;

final class LogoutResponse implements LogoutResponseContract
{
    public function toResponse($request): Response
    {
        if (app(ImpersonationManager::class)->active()) {
            app(ImpersonationManager::class)->stop($request);

            return redirect()->route('admin.dashboard');
        }

        return redirect()->route('login');
    }
}
