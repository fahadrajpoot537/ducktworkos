<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Security\TwoFactorSetup;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Security\LoginRateLimiter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;

final class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if (! $request->session()->has('login.id')) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/TwoFactorChallenge');
    }

    public function store(Request $request, TwoFactorSetup $setup): mixed
    {
        $user = User::query()->find($request->session()->get('login.id'));

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'code' => 'The sign-in challenge expired.',
            ]);
        }

        $code = (string) $request->input('code', '');
        $recovery = (string) $request->input('recovery_code', '');
        $passed = $recovery !== ''
            ? $setup->consumeRecoveryCode($user, $recovery)
            : $setup->verifyCode($user, $code);

        if (! $passed) {
            TwoFactorAuthenticationFailed::dispatch($user);

            throw ValidationException::withMessages([
                'code' => 'The authentication code is invalid.',
            ]);
        }

        $request->session()->forget('login.id');
        ValidTwoFactorAuthenticationCodeProvided::dispatch($user);
        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        app(LoginRateLimiter::class)->clear($request);

        return app(TwoFactorLoginResponse::class)->toResponse($request);
    }
}
