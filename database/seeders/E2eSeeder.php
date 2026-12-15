<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Companies\ProvisionCompany;
use App\Enums\CompanyStatus;
use App\Enums\CustomerType;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Enums\TechnicianStatus;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\User;
use App\Services\Billing\StartCompanyTrial;
use App\Services\Billing\SubscriptionStateMachine;
use App\Services\Customers\CustomerNumberer;
use App\Services\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Laravel\Fortify\Fortify;

class E2eSeeder extends Seeder
{
    public function run(): void
    {
        $database = str_replace('\\', '/', (string) config('database.connections.sqlite.database'));

        if (config('database.default') !== 'sqlite' || ! str_ends_with($database, 'storage/framework/e2e.sqlite')) {
            throw new \RuntimeException('Refusing to seed a database other than the scratch e2e file.');
        }

        $this->call(DatabaseSeeder::class);

        $company = Company::query()->where('slug', 'northwind-mechanical')->first();

        if (! $company instanceof Company) {
            throw new \RuntimeException('The demo company was not seeded.');
        }

        $context = app(TenantContext::class);
        $context->set($company->id);
        $password = 'Ductworkos-demo-1';
        $this->member($company, 'dispatcher@northwind.test', 'Dana Dispatch', RoleName::Dispatcher, $password);
        $terry = $this->member($company, 'technician@northwind.test', 'Terry Tech', RoleName::Technician, $password);
        $jordan = $this->member($company, 'tech2@northwind.test', 'Jordan Field', RoleName::Technician, $password);
        $this->member($company, 'accountant@northwind.test', 'Avery Accounts', RoleName::Accountant, $password);
        $this->technician($terry, 'Terry', 'Tech', 'E2E-1');
        $this->technician($jordan, 'Jordan', 'Field', 'E2E-2');

        $subscription = Subscription::query()->where('company_id', $company->id)->first();

        if ($subscription instanceof Subscription) {
            $subscription->forceFill(['seat_limit' => 3])->save();
        }

        app(SettingsResolver::class)->putCompany($company, 'equipment.files.max_bytes', 20000);

        $harbor = Customer::query()->where('name', 'Harbor Freight Depot')->first();

        if (! $harbor instanceof Customer) {
            throw new \RuntimeException('Harbor Freight Depot was not seeded.');
        }

        $shop = new Location([
            'label' => 'Shop floor',
            'address_line_1' => '10 Shop St',
            'city' => 'Chicago',
            'region' => 'IL',
            'postal_code' => '60608',
            'country' => 'US',
        ]);
        $shop->customer_id = $harbor->id;
        $shop->save();

        $other = $this->company('other-tenant', 'Other Tenant');
        $otherCustomer = $this->customer('Other Tenant Customer');
        $paused = $this->company('paused-tenant', 'Paused Tenant');
        $this->member($paused, 'owner@paused.test', 'Pat Paused', RoleName::Admin, $password);
        $pausedSubscription = Subscription::query()->where('company_id', $paused->id)->first();

        if (! $pausedSubscription instanceof Subscription) {
            throw new \RuntimeException('The paused company has no subscription.');
        }

        app(SubscriptionStateMachine::class)->transition($pausedSubscription, SubscriptionStatus::Suspended, 'e2e');

        $context->forget();
        $recovery = 'e2e-recovery-1';
        $super = User::factory()->superAdmin()->create([
            'name' => 'E2E Super',
            'email' => 'e2e-super@unitledger.test',
            'password' => 'E2e-super-pass-1',
            'status' => UserStatus::Active,
        ]);
        $super->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt((string) json_encode([hash('sha256', $recovery)])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $manifest = storage_path('framework/e2e-manifest.json');
        file_put_contents($manifest, json_encode([
            'password' => $password,
            'admin' => 'admin@northwind.test',
            'dispatcher' => 'dispatcher@northwind.test',
            'technician' => 'technician@northwind.test',
            'technician2' => 'tech2@northwind.test',
            'accountant' => 'accountant@northwind.test',
            'superEmail' => 'e2e-super@unitledger.test',
            'superPassword' => 'E2e-super-pass-1',
            'recoveryCode' => $recovery,
            'otherCustomerUlid' => $otherCustomer->ulid,
            'shopLocationUlid' => $shop->ulid,
            'pausedEmail' => 'owner@paused.test',
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

        unset($other);
    }

    private function company(string $slug, string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => $slug,
            'status' => CompanyStatus::Active,
            'plan' => 'foundation',
            'timezone' => 'America/Chicago',
            'locale' => 'en',
            'currency' => 'USD',
        ]);
        app(TenantContext::class)->set($company->id);
        app(ProvisionCompany::class)->scaffold($company, $name);
        $subscription = app(StartCompanyTrial::class)->start($company);

        if ($subscription instanceof Subscription && $subscription->status === SubscriptionStatus::Trialing) {
            app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Active, 'e2e');
        }

        return $company;
    }

    private function member(Company $company, string $email, string $name, RoleName $role, string $password): User
    {
        app(TenantContext::class)->set($company->id);
        $user = User::factory()->forCompany($company)->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'status' => UserStatus::Active,
        ]);
        app(ProvisionCompany::class)->assign($user, $role);

        return $user;
    }

    private function technician(User $user, string $first, string $last, string $code): void
    {
        Technician::query()->create([
            'user_id' => $user->id,
            'first_name' => $first,
            'last_name' => $last,
            'email' => $user->email,
            'employee_code' => $code,
            'status' => TechnicianStatus::Active,
            'hired_at' => now()->toDateString(),
        ]);
    }

    private function customer(string $name): Customer
    {
        $customer = Customer::query()->create([
            'type' => CustomerType::Commercial,
            'name' => $name,
            'billing_country' => 'US',
        ]);
        $companyId = app(TenantContext::class)->id();

        if (is_int($companyId)) {
            $customer->setAttribute('customer_number', app(CustomerNumberer::class)->next($companyId));
            $customer->save();
        }

        return $customer;
    }
}
