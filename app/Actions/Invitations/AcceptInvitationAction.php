<?php

declare(strict_types=1);

namespace App\Actions\Invitations;

use App\Actions\Companies\ProvisionCompany;
use App\Actions\Team\EnsureInvitedTechnician;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\Invitation;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AcceptInvitationAction
{
    public function __construct(
        private readonly ProvisionCompany $provision,
        private readonly AuditLogger $audit,
        private readonly EnsureInvitedTechnician $technicians,
    ) {}

    public function execute(Invitation $invitation, string $token, string $name, string $email, string $password): User
    {
        if (! hash_equals($invitation->token_hash, hash('sha256', $token))) {
            throw ValidationException::withMessages([
                'token' => 'This invitation link is not valid.',
            ]);
        }

        if (Str::lower($email) !== Str::lower($invitation->email)) {
            throw ValidationException::withMessages([
                'email' => 'Use the email address that received the invitation.',
            ]);
        }

        if ($invitation->revoked_at !== null || $invitation->accepted_at !== null || $invitation->expires_at?->isPast()) {
            throw ValidationException::withMessages([
                'token' => 'This invitation is no longer available.',
            ]);
        }

        $role = RoleName::tryFrom($invitation->role);

        return DB::transaction(function () use ($invitation, $name, $email, $password, $role): User {
            app(TenantContext::class)->set((int) $invitation->company_id);
            $email = Str::lower($email);
            $existing = User::query()->where('email', $email)->first();

            if ($existing instanceof User && (int) $existing->company_id !== (int) $invitation->company_id) {
                throw ValidationException::withMessages([
                    'email' => 'Use the email address that received the invitation.',
                ]);
            }

            $user = $existing instanceof User ? $existing : User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'status' => UserStatus::Active,
                'locale' => 'en',
            ]);
            $user->forceFill([
                'name' => $name,
                'password' => $password,
                'status' => UserStatus::Active,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            if ($role instanceof RoleName) {
                $this->provision->assign($user, $role);
            } else {
                setPermissionsTeamId($invitation->company_id);
                $user->syncRoles([$invitation->role]);
            }

            $company = Company::query()->find($invitation->company_id);

            if ($company instanceof Company) {
                $this->technicians->attach($company, $user, $role === RoleName::Technician);
            }

            $invitation->forceFill(['accepted_at' => now()])->save();
            $this->audit->log('invitation.accepted', 'Accepted an invitation.', $invitation);

            return $user;
        });
    }
}
