<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Security\TwoFactorSetup;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Security\LoginRateLimiter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Admin/Login');
    }

    public function store(Request $request, LoginRateLimiter $limiter): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if ($limiter->tooManyAttempts($request)) {
            throw ValidationException::withMessages([
                'email' => 'Too many attempts. Try again in '.$limiter->availableIn($request).' seconds.',
            ]);
        }

        $user = User::query()->where('email', strtolower((string) $request->input('email')))->first();

        if (! $user instanceof User || ! $user->is_super_admin || ! Hash::check((string) $request->input('password'), $user->password)) {
            $limiter->hit($request);

            throw ValidationException::withMessages([
                'email' => 'These credentials are not a platform admin.',
            ]);
        }

        if ($user->status !== UserStatus::Active) {
            abort(403);
        }

        $limiter->clear($request);

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put('login.id', $user->getKey());

            return to_route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return to_route('admin.two-factor.show');
    }

    public function setup(TwoFactorSetup $setup): Response
    {
        $user = request()->user();
        abort_unless($user instanceof User, 403);

        return Inertia::render('Admin/TwoFactorSetup', [
            'enabled' => $user->hasEnabledTwoFactorAuthentication(),
            'pending' => is_string($user->two_factor_secret) && $user->two_factor_confirmed_at === null,
            'qr' => session('two_factor.svg'),
            'codes' => session('two_factor.codes'),
        ]);
    }

    public function enable(Request $request, TwoFactorSetup $setup): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $request->validate(['password' => ['required', 'current_password:web']]);
        $payload = $setup->enable($user);

        return back()->with([
            'two_factor.svg' => $payload['svg'],
            'two_factor.codes' => $payload['codes'],
        ]);
    }

    public function confirm(Request $request, TwoFactorSetup $setup): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $data = $request->validate(['code' => ['required', 'string']]);
        $setup->confirm($user, $data['code']);

        return to_route('admin.dashboard')->with('success', 'Two-factor authentication is on.');
    }
}
