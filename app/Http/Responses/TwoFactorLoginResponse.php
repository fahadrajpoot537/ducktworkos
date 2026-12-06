<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Models\User;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

final class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    public function toResponse($request): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->is_super_admin) {
            if (! $user->hasEnabledTwoFactorAuthentication()) {
                return redirect()->route('admin.two-factor.show');
            }

            return redirect()->route('admin.dashboard');
        }

        return redirect()->intended(route('app.dashboard'));
    }
}
