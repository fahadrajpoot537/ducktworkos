<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Skill;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class SkillPolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'skills.manage') || $this->allows($user, 'technicians.view');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'skills.manage');
    }

    public function update(User $user, Skill $skill): bool
    {
        return $this->allows($user, 'skills.manage', $skill);
    }
}
