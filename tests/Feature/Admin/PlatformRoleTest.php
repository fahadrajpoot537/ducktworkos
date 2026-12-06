<?php

declare(strict_types=1);

use App\Actions\Auth\RegisterCompanyAction;
use App\Models\Activity;
use App\Models\User;
use App\Support\Authorization\PermissionRegistry;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function platformRoleAdmin(): User
{
    app(TenantContext::class)->forget();

    return User::factory()->superAdmin()->create([
        'two_factor_secret' => 'present',
        'two_factor_confirmed_at' => now(),
    ]);
}

it('lets a platform admin set company role permissions', function () {
    Http::fake();
    Mail::fake();
    $owner = app(RegisterCompanyAction::class)->execute('North Co', 'Owner', 'roles@example.com', 'correct-horse-battery-staple');
    $company = $owner->company()->firstOrFail();
    $super = platformRoleAdmin();

    $this->actingAs($super)
        ->get('/admin/roles?company='.$company->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Roles/Index')
            ->has('roles', 4)
            ->where('selected.ulid', $company->ulid));

    $this->put('/admin/companies/'.$company->ulid.'/roles/technician', [
        'permissions' => ['customers.view', 'audit.view', 'not-a-permission'],
    ])->assertRedirect(route('admin.roles.index', ['company' => $company->ulid]));

    setPermissionsTeamId($company->id);
    $names = Role::query()
        ->where('company_id', $company->id)
        ->where('name', 'technician')
        ->firstOrFail()
        ->permissions()
        ->pluck('name')
        ->all();

    expect($names)->toEqualCanonicalizing(['customers.view', 'audit.view'])
        ->and(Activity::query()->where('event', 'roles.updated')->exists())->toBeTrue();
});

it('keeps the admin role fully permissioned', function () {
    Http::fake();
    Mail::fake();
    $owner = app(RegisterCompanyAction::class)->execute('Locked Co', 'Owner', 'locked@example.com', 'correct-horse-battery-staple');
    $company = $owner->company()->firstOrFail();

    $this->actingAs(platformRoleAdmin())
        ->put('/admin/companies/'.$company->ulid.'/roles/admin', [
            'permissions' => ['customers.view'],
        ])
        ->assertRedirect();

    setPermissionsTeamId($company->id);
    $names = Role::query()
        ->where('company_id', $company->id)
        ->where('name', 'admin')
        ->firstOrFail()
        ->permissions()
        ->pluck('name')
        ->all();

    expect($names)->toEqualCanonicalizing(PermissionRegistry::all());
});

it('creates a custom role for the selected company', function () {
    Http::fake();
    Mail::fake();
    $owner = app(RegisterCompanyAction::class)->execute('Custom Co', 'Owner', 'custom@example.com', 'correct-horse-battery-staple');
    $company = $owner->company()->firstOrFail();

    $this->actingAs(platformRoleAdmin())
        ->post('/admin/companies/'.$company->ulid.'/roles', [
            'name' => 'billing-clerk',
            'permissions' => ['audit.view'],
        ])
        ->assertRedirect(route('admin.roles.index', ['company' => $company->ulid]));

    setPermissionsTeamId($company->id);
    $role = Role::query()->where('company_id', $company->id)->where('name', 'billing-clerk')->first();

    expect($role)->not->toBeNull()
        ->and($role?->permissions()->pluck('name')->all())->toBe(['audit.view']);
});

it('hides platform role management from a company user', function () {
    Http::fake();
    Mail::fake();
    $owner = app(RegisterCompanyAction::class)->execute('Hidden Co', 'Owner', 'hidden@example.com', 'correct-horse-battery-staple');
    $owner->forceFill(['email_verified_at' => now()])->save();

    $this->actingAs($owner)->get('/admin/roles')->assertNotFound();
});

it('rejects a reserved role name', function () {
    Http::fake();
    Mail::fake();
    $owner = app(RegisterCompanyAction::class)->execute('Reserved Co', 'Owner', 'reserved@example.com', 'correct-horse-battery-staple');
    $company = $owner->company()->firstOrFail();

    $this->actingAs(platformRoleAdmin())
        ->from('/admin/roles?company='.$company->ulid)
        ->post('/admin/companies/'.$company->ulid.'/roles', [
            'name' => 'admin',
            'permissions' => ['audit.view'],
        ])
        ->assertSessionHasErrors('name');
});
