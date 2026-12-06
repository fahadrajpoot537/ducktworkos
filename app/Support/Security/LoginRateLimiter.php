<?php

declare(strict_types=1);

namespace App\Support\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class LoginRateLimiter
{
    public function key(Request $request): string
    {
        $email = Str::lower(Str::transliterate((string) $request->input('email')));

        return $email.'|'.(string) $request->ip();
    }

    public function tooManyAttempts(Request $request): bool
    {
        return RateLimiter::tooManyAttempts($this->key($request), $this->maxAttempts());
    }

    public function hit(Request $request): void
    {
        $key = $this->key($request);
        $attempts = RateLimiter::attempts($key) + 1;

        RateLimiter::hit($key, $this->decaySeconds($attempts));
    }

    public function clear(Request $request): void
    {
        RateLimiter::clear($this->key($request));
    }

    public function availableIn(Request $request): int
    {
        return RateLimiter::availableIn($this->key($request));
    }

    public function maxAttempts(): int
    {
        return (int) config('unitledger.rate_limits.login_max_attempts', 5);
    }

    public function decaySeconds(int $attempts): int
    {
        $base = (int) config('unitledger.rate_limits.login_decay_seconds', 60);
        $cap = (int) config('unitledger.rate_limits.login_decay_cap_seconds', 900);

        if ($attempts <= $this->maxAttempts()) {
            return $base;
        }

        $exponent = min($attempts - $this->maxAttempts(), 6);

        return (int) min($base * (2 ** $exponent), $cap);
    }
}
