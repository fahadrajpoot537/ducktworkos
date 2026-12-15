<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\AgreementVisit;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class AgreementVisitPolicy
{
    use ChecksCompanyPermission;

    public function view(User $user, AgreementVisit $visit): bool
    {
        return $this->allows($user, 'agreements.view', $visit);
    }

    public function skip(User $user, AgreementVisit $visit): bool
    {
        return $this->allows($user, 'agreements.update', $visit);
    }
}
