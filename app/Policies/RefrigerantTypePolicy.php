<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\RefrigerantType;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class RefrigerantTypePolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'refrigerant-types.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, RefrigerantType $type): bool
    {
        return $this->allows($user, 'refrigerant-types.manage', $type);
    }
}
