<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Models\User;
use App\Support\Billing\BillingSuspensionAccess;
use App\Support\Impersonation\ImpersonationManager;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

final class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->is_super_admin && ! app(ImpersonationManager::class)->active()) {
            return redirect()->route('admin.dashboard');
        }

        if ($user instanceof User) {
            $billingHome = BillingSuspensionAccess::home($user);

            if (is_string($billingHome)) {
                return redirect()->to($billingHome);
            }
        }

        return redirect()->intended(route('app.dashboard'));
    }
}
