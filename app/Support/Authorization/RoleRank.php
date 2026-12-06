<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\User;
use Spatie\Permission\Models\Role;

final class RoleRank
{
    public function best(User $user): int
    {
        if ($user->company_id !== null) {
            setPermissionsTeamId($user->company_id);
        }

        $user->loadMissing('roles');
        $ranks = [];

        foreach ($user->roles as $role) {
            $rank = $role->getAttribute('rank');
            $ranks[] = is_numeric($rank) ? (int) $rank : 100;
        }

        return $ranks === [] ? 100 : min($ranks);
    }

    public function forName(int $companyId, string $name): int
    {
        $rank = Role::query()
            ->where('company_id', $companyId)
            ->where('name', $name)
            ->value('rank');

        return is_numeric($rank) ? (int) $rank : 100;
    }
}
