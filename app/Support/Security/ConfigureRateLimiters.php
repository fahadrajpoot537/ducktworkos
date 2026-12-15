<?php

declare(strict_types=1);

namespace App\Support\Security;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class ConfigureRateLimiters
{
    public function __invoke(): void
    {
        RateLimiter::for('login', function (Request $request): array {
            $limiter = app(LoginRateLimiter::class);

            return [
                Limit::perMinute($limiter->maxAttempts())->by($limiter->key($request)),
                Limit::perMinute((int) config('unitledger.rate_limits.login_ip_per_minute', 20))
                    ->by((string) $request->ip()),
            ];
        });

        RateLimiter::for('register', function (Request $request): Limit {
            return Limit::perHour((int) config('unitledger.rate_limits.register_per_hour', 5))
                ->by((string) $request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request): Limit {
            $email = Str::lower((string) $request->input('email'));

            return Limit::perHour((int) config('unitledger.rate_limits.password_reset_per_hour', 5))
                ->by($email.'|'.(string) $request->ip());
        });

        RateLimiter::for('invitation', function (Request $request): Limit {
            $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perHour((int) config('unitledger.rate_limits.invitation_per_hour', 30))
                ->by((string) $actor);
        });

        RateLimiter::for('two-factor', function (Request $request): Limit {
            $actor = $request->hasSession() ? $request->session()->getId() : $request->ip();

            return Limit::perMinute((int) config('unitledger.rate_limits.two_factor_per_minute', 5))
                ->by((string) $actor);
        });

        RateLimiter::for('uploads', function (Request $request): Limit {
            $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute((int) config('unitledger.rate_limits.uploads_per_minute', 20))
                ->by((string) $actor);
        });

        RateLimiter::for('seats', function (Request $request): Limit {
            $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute((int) config('unitledger.rate_limits.seats_per_minute', 30))
                ->by((string) $actor);
        });

        RateLimiter::for('plan-change', function (Request $request): Limit {
            $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perHour((int) config('unitledger.rate_limits.plan_change_per_hour', 10))
                ->by((string) $actor);
        });

        RateLimiter::for('qr', function (Request $request): Limit {
            $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(10)->by((string) $actor);
        });

        RateLimiter::for('scan', function (Request $request): Limit {
            $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(30)->by((string) $actor);
        });

        RateLimiter::for('service-events', function (Request $request): Limit {
            $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(30)->by((string) $actor);
        });

        RateLimiter::for('field-sync', function (Request $request): Limit {
            $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(60)->by((string) $actor);
        });

        RateLimiter::for('quote-public', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) $request->ip());
        });

        RateLimiter::for('mail-test', function (Request $request): Limit {
            $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perHour(5)->by((string) $actor);
        });

        RateLimiter::for('app', function (Request $request): Limit {
            $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute((int) config('unitledger.rate_limits.app_per_minute', 120))
                ->by((string) $actor);
        });
    }
}
