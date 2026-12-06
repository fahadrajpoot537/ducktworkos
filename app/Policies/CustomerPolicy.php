<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class CustomerPolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'customers.view');
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->allows($user, 'customers.view', $customer);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'customers.create');
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->allows($user, 'customers.update', $customer);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $this->allows($user, 'customers.archive', $customer);
    }
}
