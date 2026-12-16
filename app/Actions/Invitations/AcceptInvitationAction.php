<?php

declare(strict_types=1);

namespace App\Actions\Invitations;

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Invitation;
use App\Models\Technician;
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

            $user = User::query()->create([
                'name' => $name,
                'email' => Str::lower($email),
                'password' => $password,
                'status' => UserStatus::Active,
                'locale' => 'en',
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            if ($role instanceof RoleName) {
                $this->provision->assign($user, $role);
            } else {
                setPermissionsTeamId($invitation->company_id);
                $user->syncRoles([$invitation->role]);
            }

            $invitation->forceFill(['accepted_at' => now()])->save();
            $this->linkTechnician($user, $email);
            $this->audit->log('invitation.accepted', 'Accepted an invitation.', $invitation);

            return $user;
        });
    }

    private function linkTechnician(User $user, string $email): void
    {
        $match = Technician::query()
            ->whereNull('user_id')
            ->whereRaw('LOWER(email) = ?', [Str::lower($email)])
            ->orderBy('id')
            ->first();

        if ($match instanceof Technician) {
            $match->forceFill(['user_id' => $user->id])->save();
        }
    }
}
