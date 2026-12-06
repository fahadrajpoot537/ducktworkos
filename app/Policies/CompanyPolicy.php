<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Company;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class CompanyPolicy
{
    use ChecksCompanyPermission;

    public function update(User $user, Company $company): bool
    {
        if ((int) $user->company_id !== (int) $company->getKey()) {
            abort(404);
        }

        return $this->allows($user, 'company.update');
    }

    public function updateSettings(User $user, Company $company): bool
    {
        if ((int) $user->company_id !== (int) $company->getKey()) {
            abort(404);
        }

        return $this->allows($user, 'settings.update');
    }

    public function updateBranding(User $user, Company $company): bool
    {
        if ((int) $user->company_id !== (int) $company->getKey()) {
            abort(404);
        }

        return $this->allows($user, 'branding.update');
    }
}
