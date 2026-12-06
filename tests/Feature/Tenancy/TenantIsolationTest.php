<?php

declare(strict_types=1);

use App\Actions\Companies\LastAdminGuard;
use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Exceptions\CompanyTenancyException;
use App\Models\Company;
use App\Models\CompanyProfile;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('hides other companies records and blocks a company change', function () {
    $alpha = Company::factory()->create();
    $beta = Company::factory()->create();
    $context = app(TenantContext::class);

    $context->set($alpha->id);
    $customer = Customer::factory()->create(['name' => 'Alpha Tower']);
    $location = new Location(['label' => 'Roof']);
    $location->customer_id = $customer->id;
    $location->save();

    $context->set($beta->id);

    expect(Customer::query()->count())->toBe(0)
        ->and(Location::query()->count())->toBe(0)
        ->and($customer->locations()->count())->toBe(0);

    $context->set($alpha->id);
    $customer->company_id = $beta->id;

    expect(fn () => $customer->save())->toThrow(CompanyTenancyException::class);
});

it('returns 404 when route binding crosses a tenant', function () {
    Route::middleware('web')->get('/_tenancy/customers/{customer}', function (Customer $customer) {
        return response()->json(['ulid' => $customer->ulid]);
    });

    $alpha = Company::factory()->create();
    $beta = Company::factory()->create();
    $context = app(TenantContext::class);
    $context->set($alpha->id);
    $customer = Customer::factory()->create();

    $context->set($beta->id);

    $this->get('/_tenancy/customers/'.$customer->ulid)->assertNotFound();

    $context->set($alpha->id);

    $this->get('/_tenancy/customers/'.$customer->ulid)->assertOk();
});

it('stores the tax number as ciphertext and keeps ulids unique', function () {
    $company = Company::factory()->create();
    app(TenantContext::class)->set($company->id);

    CompanyProfile::query()->create([
        'legal_name' => 'Cipher HVAC',
        'tax_number' => '12-3456789',
    ]);

    $raw = DB::table('company_profiles')->value('tax_number');

    expect($raw)->not->toBe('12-3456789')
        ->and(CompanyProfile::query()->first()?->tax_number)->toBe('12-3456789')
        ->and($company->ulid)->toHaveLength(26);

    $other = Company::factory()->create();

    expect($other->ulid)->not->toBe($company->ulid);
});

it('refuses to remove the last active admin', function () {
    $company = Company::factory()->create();
    app(TenantContext::class)->set($company->id);
    app(ProvisionCompany::class)->seedRoles($company);

    $admin = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($admin, RoleName::Admin);

    $equipment = Equipment::factory()->create();

    expect(app(LastAdminGuard::class)->isLastActiveAdmin($admin))->toBeTrue()
        ->and(fn () => app(LastAdminGuard::class)->assertCanRemove($admin))->toThrow(ValidationException::class)
        ->and($equipment->qr_token)->not->toBeEmpty();

    $second = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($second, RoleName::Admin);

    expect(app(LastAdminGuard::class)->isLastActiveAdmin($admin))->toBeFalse();
});
