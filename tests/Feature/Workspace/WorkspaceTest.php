<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\User;
use App\Services\SettingsService;
use App\Support\Authorization\PermissionCache;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

it('returns the same query count for 5 and 50 customers and for the dashboard', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    Customer::factory()->count(5)->create();

    $customers = function () use ($admin): void {
        cold($admin);
        $this->actingAs($admin)->get('/app/customers')->assertOk();
    };

    $small = queryCount($customers);
    Customer::factory()->count(45)->create();
    $large = queryCount($customers);

    expect($small)->toBe($large)->toBeGreaterThan(0);
    assertQueryCount($small, $customers);

    $dashboard = function () use ($admin): void {
        cold($admin);
        $this->actingAs($admin)->get('/app')->assertOk();
    };
    $dash = queryCount($dashboard);
    Customer::factory()->count(3)->create();
    expect(queryCount($dashboard))->toBe($dash);
});

it('hides pages the role cannot use and still rejects a direct request', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);

    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);

    $this->actingAs($technician)->get('/app/customers')->assertOk();
    $this->actingAs($technician)->post('/app/customers', [])->assertForbidden();
    $this->actingAs($technician)->get('/app/users')->assertForbidden();
    $this->actingAs($technician)->get('/app/roles')->assertForbidden();

    $this->flushSession();
    $this->actingAs($admin)->post('/app/customers', [])->assertSessionHasErrors('name');
    $this->actingAs($admin)->get('/app/users')->assertOk();
    $this->actingAs($admin)->get('/app/roles')->assertOk();
});

it('answers 404 when a customer belongs to another company', function () {
    [$admin] = workspace('First Shop');
    [, $other] = workspace('Second Shop');
    app(TenantContext::class)->set($other->id);
    $customer = Customer::factory()->create();

    $this->actingAs($admin)->get('/app/customers/'.$customer->ulid)->assertNotFound();
});

it('rejects a spoofed image and stores a real png under the company path', function () {
    [$admin, $company] = workspace();
    Storage::fake('public');

    $this->actingAs($admin)->post('/app/settings/branding', [
        'primary_color' => '#011441',
        'accent_color' => '#fec506',
        'logo' => UploadedFile::fake()->createWithContent('logo.png', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
    ])->assertSessionHasErrors('logo');

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $this->actingAs($admin)->post('/app/settings/branding', [
        'primary_color' => '#011441',
        'accent_color' => '#fec506',
        'logo' => UploadedFile::fake()->createWithContent('logo.png', $png === false ? '' : $png),
    ])->assertRedirect();

    $files = Storage::disk('public')->allFiles('companies/'.$company->ulid.'/branding');
    expect($files)->not->toBeEmpty();

    $prefix = '/storage/companies/'.$company->ulid.'/branding/';

    $this->actingAs($admin)->get('/app')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('branding.logo_url', fn (string $url): bool => str_starts_with($url, $prefix)));

    $this->actingAs($admin)->get('/app/settings/branding')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('branding.logo_url', fn (string $url): bool => str_starts_with($url, $prefix)));
});

it('forgets cached settings when the workspace is saved', function () {
    [$admin, $company] = workspace();
    $service = app(SettingsService::class);
    Cache::put('company:'.$company->id.':settings', ['currency' => 'STALE'], 60);

    expect($service->get($company, 'currency'))->toBe('STALE');

    $this->actingAs($admin)->put('/app/settings/workspace', [
        'timezone' => 'America/Chicago',
        'locale' => 'en',
        'currency' => 'CAD',
        'date_format' => 'Y-m-d',
        'business_hours' => ['mon' => ['08:00', '17:00']],
        'notifications' => ['email' => true],
    ])->assertRedirect();

    expect($service->get($company, 'currency'))->toBe('CAD');
});

it('bumps the permission cache when a role changes', function () {
    [$admin, $company] = workspace();
    $cache = app(PermissionCache::class);
    $before = $cache->namesFor($admin);

    $this->actingAs($admin)->put('/app/roles/dispatcher', [
        'permissions' => ['customers.view'],
    ])->assertRedirect();

    $dispatcher = User::factory()->forCompany($company)->create();
    app(TenantContext::class)->set($company->id);
    app(ProvisionCompany::class)->assign($dispatcher, RoleName::Dispatcher);

    expect($cache->namesFor($dispatcher))->toBe(['customers.view'])
        ->and($cache->namesFor($admin))->toBe($before);
});

it('refuses to mass assign a company id onto a customer', function () {
    workspace();

    expect(fn () => Customer::query()->create([
        'company_id' => 99,
        'name' => 'Spoofed',
        'type' => 'residential',
    ]))->toThrow(MassAssignmentException::class);
});

it('grants customers.view back to a company role that is missing it', function () {
    [$admin, $company] = workspace();
    setPermissionsTeamId($company->id);

    $role = $admin->roles()->where('name', RoleName::Admin->value)->first();
    expect($role)->not->toBeNull();
    $role->revokePermissionTo('customers.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($admin->fresh())->get('/app/customers')->assertForbidden();

    app(ProvisionCompany::class)->ensureRolePermissions($company);

    $this->actingAs($admin->fresh())->get('/app/customers')->assertOk();
});

function cold(User $user): void
{
    $user->unsetRelations();
    Cache::flush();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    test()->flushSession();
}

function queryCount(callable $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $callback();

        return count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
}
