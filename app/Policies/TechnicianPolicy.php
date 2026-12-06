<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Technician;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class TechnicianPolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'technicians.view') || $this->allows($user, 'technicians.manage');
    }

    public function view(User $user, Technician $technician): bool
    {
        return $this->allows($user, 'technicians.view', $technician) || $this->allows($user, 'technicians.manage', $technician);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'technicians.create') || $this->allows($user, 'technicians.manage');
    }

    public function update(User $user, Technician $technician): bool
    {
        return $this->allows($user, 'technicians.update', $technician) || $this->allows($user, 'technicians.manage', $technician);
    }

    public function deactivate(User $user, Technician $technician): bool
    {
        return $this->allows($user, 'technicians.deactivate', $technician) || $this->allows($user, 'technicians.manage', $technician);
    }
}
