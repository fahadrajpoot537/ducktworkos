<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Security\LoginRateLimiter;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

final class RecordAuthActivity
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LoginRateLimiter $limiter,
    ) {}

    public function login(Login $event): void
    {
        if (session()->pull('impersonation_silent_login') === true) {
            return;
        }

        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $request = request();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        if ($request->hasSession()) {
            $request->session()->put('session_version', (int) $user->session_version);
        }

        $this->limiter->clear($request);

        $this->audit->log('auth.login', 'Logged in.', $user);
    }

    public function logout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->audit->log('auth.logout', 'Logged out.', $event->user);
        }
    }

    public function failed(Failed $event): void
    {
        $this->limiter->hit(request());

        $email = $event->credentials['email'] ?? null;

        $this->audit->log('auth.failed', 'Failed login.', $event->user instanceof User ? $event->user : null, [
            'email' => is_string($email) ? $email : null,
        ]);
    }

    public function twoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->audit->log('auth.two_factor_failed', 'Failed a two-factor challenge.', $event->user);
    }
}
