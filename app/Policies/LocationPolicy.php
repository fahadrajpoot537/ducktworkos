<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Location;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class LocationPolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'locations.view');
    }

    public function view(User $user, Location $location): bool
    {
        return $this->allows($user, 'locations.view', $location);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'locations.create');
    }

    public function update(User $user, Location $location): bool
    {
        return $this->allows($user, 'locations.update', $location);
    }

    public function viewAccessNotes(User $user): bool
    {
        return $this->allows($user, 'locations.view-access-notes');
    }

    public function delete(User $user, Location $location): bool
    {
        return $this->allows($user, 'locations.archive', $location);
    }
}
