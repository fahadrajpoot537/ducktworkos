<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Plan;
use App\Models\User;

final class PlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_super_admin;
    }

    public function view(User $user, Plan $plan): bool
    {
        return $user->is_super_admin;
    }

    public function create(User $user): bool
    {
        return $user->is_super_admin;
    }

    public function update(User $user, Plan $plan): bool
    {
        return $user->is_super_admin;
    }

    public function delete(User $user, Plan $plan): bool
    {
        return $user->is_super_admin;
    }
}
