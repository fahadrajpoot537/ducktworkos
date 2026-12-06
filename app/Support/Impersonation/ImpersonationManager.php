<?php

declare(strict_types=1);

namespace App\Support\Impersonation;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class ImpersonationManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function active(): bool
    {
        return session()->has('impersonator_id');
    }

    public function expiresAt(): ?string
    {
        $value = session('impersonation_expires_at');

        return is_string($value) ? $value : null;
    }

    public function start(Request $request, User $actor, Company $company): void
    {
        if (! $actor->is_super_admin || $this->active()) {
            abort(403);
        }

        setPermissionsTeamId($company->id);

        $admin = User::query()
            ->where('company_id', $company->id)
            ->where('is_super_admin', false)
            ->where('status', UserStatus::Active)
            ->whereHas('roles', function ($query): void {
                $query->where('name', RoleName::Admin->value);
            })
            ->first();

        if ($admin === null) {
            throw ValidationException::withMessages([
                'company' => 'This company has no active admin to sign in as.',
            ]);
        }

        if ($admin->is_super_admin) {
            abort(403);
        }

        $this->audit->log('impersonation.started', 'Started impersonating a company admin.', $admin, [
            'company_ulid' => $company->ulid,
            'target_ulid' => $admin->ulid,
        ]);

        $request->session()->put('impersonator_id', $actor->getKey());
        $request->session()->put('impersonation_expires_at', now()->addMinutes((int) config('unitledger.impersonation.ttl_minutes', 30))->toIso8601String());
        $request->session()->put('impersonation_silent_login', true);

        Auth::login($admin);
        $request->session()->regenerate();
    }

    public function stop(Request $request): void
    {
        $impersonatorId = $request->session()->get('impersonator_id');
        $actor = is_numeric($impersonatorId)
            ? User::withoutGlobalScopes()->whereKey((int) $impersonatorId)->first()
            : null;

        $request->session()->forget([
            'impersonator_id',
            'impersonation_expires_at',
            'impersonation_silent_login',
        ]);

        if ($actor instanceof User) {
            $this->audit->log('impersonation.stopped', 'Stopped impersonating.', $actor);
            $request->session()->put('impersonation_silent_login', true);
            Auth::login($actor);
        } else {
            Auth::logout();
        }

        $request->session()->regenerate();
        $request->session()->forget('impersonation_silent_login');
    }

    public function expireIfNeeded(Request $request): bool
    {
        if (! $this->active()) {
            return false;
        }

        $expires = $this->expiresAt();

        if ($expires !== null && now()->lessThan($expires)) {
            return false;
        }

        $this->audit->log('impersonation.expired', 'Impersonation expired.');
        $this->stop($request);

        return true;
    }
}
