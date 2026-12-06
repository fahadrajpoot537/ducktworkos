<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EquipmentType;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class EquipmentTypePolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'equipment-types.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, EquipmentType $type): bool
    {
        return $this->allows($user, 'equipment-types.manage', $type);
    }
}
