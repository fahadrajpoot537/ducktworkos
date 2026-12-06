<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Actions\Companies\ProvisionCompany;
use App\Enums\CompanyStatus;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Events\CompanyRegistered;
use App\Models\Company;
use App\Models\User;
use App\Services\Billing\StartCompanyTrial;
use App\Support\Companies\SlugGenerator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

final class RegisterCompanyAction
{
    public function __construct(
        private readonly SlugGenerator $slugs,
        private readonly ProvisionCompany $provision,
    ) {}

    public function execute(string $companyName, string $adminName, string $email, string $password): User
    {
        return DB::transaction(function () use ($companyName, $adminName, $email, $password): User {
            $company = Company::query()->create([
                'name' => $companyName,
                'slug' => $this->slugs->make($companyName),
                'status' => CompanyStatus::Trial,
                'trial_ends_at' => now()->addDays(14),
                'timezone' => 'UTC',
                'locale' => 'en',
                'currency' => 'USD',
            ]);

            $this->provision->scaffold($company, $companyName);

            app(TenantContext::class)->set($company->id);
            app(StartCompanyTrial::class)->start($company);

            $user = User::query()->create([
                'name' => $adminName,
                'email' => $email,
                'password' => $password,
                'status' => UserStatus::Active,
                'locale' => 'en',
            ]);

            $this->provision->assign($user, RoleName::Admin);
            $user->refresh();

            DB::afterCommit(function () use ($company, $user): void {
                event(new CompanyRegistered($company, $user));
            });

            return $user;
        });
    }
}
