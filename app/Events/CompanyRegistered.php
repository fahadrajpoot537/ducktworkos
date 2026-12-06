<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

final class CompanyRegistered
{
    use Dispatchable;

    public function __construct(
        public readonly Company $company,
        public readonly User $admin,
    ) {}
}
