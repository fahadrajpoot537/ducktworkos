<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Invitation;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class InvitationPolicy
{
    use ChecksCompanyPermission;

    public function create(User $user): bool
    {
        return $this->allows($user, 'users.manage');
    }

    public function delete(User $user, Invitation $invitation): bool
    {
        return $this->allows($user, 'users.manage', $invitation);
    }
}
