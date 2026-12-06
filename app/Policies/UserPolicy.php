<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class UserPolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'users.manage') || $this->allows($user, 'users.view');
    }

    public function update(User $user, User $target): bool
    {
        return $this->allows($user, 'users.manage', $target) || $this->allows($user, 'users.update', $target);
    }
}
