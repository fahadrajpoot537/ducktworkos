<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\WorkOrderPriority;
use App\Policies\Concerns\ChecksCompanyPermission;

final class WorkOrderPriorityPolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'work-order-types.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, WorkOrderPriority $priority): bool
    {
        return $this->allows($user, 'work-order-types.manage', $priority);
    }
}
