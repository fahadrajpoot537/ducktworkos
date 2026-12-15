<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Concerns;

use App\Models\Company;
use App\Support\Projects\ProjectMoney;
use App\Support\Tenancy\TenantContext;

trait ProjectCompany
{
    protected function companyId(): int
    {
        return (int) app(TenantContext::class)->id();
    }

    /**
     * @return list<string>
     */
    protected function categories(): array
    {
        $company = Company::query()->find($this->companyId());

        return ProjectMoney::categories($company instanceof Company ? $company : null);
    }
}
