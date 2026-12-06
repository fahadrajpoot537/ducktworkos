<?php

declare(strict_types=1);

namespace App\Actions\Companies;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class LastAdminGuard
{
    public function assertCanRemove(User $user): void
    {
        if ($this->isLastActiveAdmin($user)) {
            throw ValidationException::withMessages([
                'role' => 'A company must keep at least one active admin.',
            ]);
        }
    }

    public function isLastActiveAdmin(User $user): bool
    {
        if ($user->company_id === null || $user->status !== UserStatus::Active) {
            return false;
        }

        setPermissionsTeamId($user->company_id);

        if (! $user->hasRole(RoleName::Admin->value)) {
            return false;
        }

        return $this->countAdmins($user) <= 1;
    }

    private function countAdmins(User $user): int
    {
        setPermissionsTeamId($user->company_id);

        return User::query()
            ->where('company_id', $user->company_id)
            ->where('status', UserStatus::Active)
            ->role(RoleName::Admin->value)
            ->count();
    }
}
