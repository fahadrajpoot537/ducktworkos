<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ServiceAgreement;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class ServiceAgreementPolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'agreements.view');
    }

    public function view(User $user, ServiceAgreement $agreement): bool
    {
        return $this->allows($user, 'agreements.view', $agreement);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'agreements.create');
    }

    public function update(User $user, ServiceAgreement $agreement): bool
    {
        return $this->allows($user, 'agreements.update', $agreement);
    }

    public function activate(User $user, ServiceAgreement $agreement): bool
    {
        return $this->allows($user, 'agreements.activate', $agreement);
    }

    public function cancel(User $user, ServiceAgreement $agreement): bool
    {
        return $this->allows($user, 'agreements.cancel', $agreement);
    }

    public function renew(User $user, ServiceAgreement $agreement): bool
    {
        return $this->allows($user, 'agreements.renew', $agreement);
    }
}
