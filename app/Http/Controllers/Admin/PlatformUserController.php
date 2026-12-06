<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Security\PasswordDefaults;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformUserController extends Controller
{
    public function index(): Response
    {
        $users = User::query()
            ->select(['id', 'ulid', 'name', 'email', 'status', 'created_at'])
            ->where('is_super_admin', true)
            ->orderBy('name')
            ->paginate(15);

        return Inertia::render('Admin/Users/Index', [
            'users' => $users->through(fn (User $user): array => [
                'ulid' => $user->ulid,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status->value,
            ]),
        ]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', PasswordDefaults::rule()],
        ]);

        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'status' => UserStatus::Active,
            'locale' => 'en',
        ]);
        $user->forceFill([
            'is_super_admin' => true,
            'email_verified_at' => now(),
        ])->save();
        $audit->log('platform_users.created', 'Created a platform admin.', $user);

        return back()->with('success', 'Platform admin created. They must turn on two-factor authentication at first sign-in.');
    }

    public function deactivate(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        if ($actor->is($user) || $this->isLastActive($user)) {
            throw ValidationException::withMessages([
                'user' => 'You cannot remove yourself or the last platform admin.',
            ]);
        }

        $user->update(['status' => UserStatus::Disabled]);
        $audit->log('platform_users.deactivated', 'Deactivated a platform admin.', $user);

        return back()->with('success', 'Platform admin deactivated.');
    }

    private function isLastActive(User $user): bool
    {
        if ($user->status !== UserStatus::Active) {
            return false;
        }

        return User::query()->where('is_super_admin', true)->where('status', UserStatus::Active)->count() <= 1;
    }
}
