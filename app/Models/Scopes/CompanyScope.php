<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

final class CompanyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed()) {
            return;
        }

        $companyId = $context->id();

        if ($companyId === null) {
            // Login and guest lookups must still find users. Every other
            // tenant model stays invisible until a company is resolved.
            if ($model instanceof User) {
                return;
            }

            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->getTable().'.company_id', $companyId);
    }
}
