<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;
use Spatie\Permission\Models\Role;

final class RolePolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'roles.manage');
    }

    public function update(User $user, Role $role): bool
    {
        if ((int) $user->company_id !== (int) $role->getAttribute('company_id')) {
            abort(404);
        }

        return $this->allows($user, 'roles.manage');
    }
}
