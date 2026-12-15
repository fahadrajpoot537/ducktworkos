<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\Location;
use App\Models\User;
use App\Services\SettingsResolver;
use App\Support\Authorization\PermissionRegistry;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('prefers a company override, then the platform default, then the code fallback', function () {
    [$admin, $company] = workspace();
    [$otherAdmin, $other] = workspace('Other Mechanical');
    $resolver = app(SettingsResolver::class);

    expect($resolver->integer($company, 'work_orders.tax_rate_bps'))->toBe(0);

    $resolver->putPlatform('work_orders.tax_rate_bps', 500);

    expect($resolver->integer($company, 'work_orders.tax_rate_bps'))->toBe(500)
        ->and($resolver->integer($other, 'work_orders.tax_rate_bps'))->toBe(500);

    $resolver->putCompany($company, 'work_orders.tax_rate_bps', 250);

    expect($resolver->integer($company, 'work_orders.tax_rate_bps'))->toBe(250)
        ->and($resolver->integer($other, 'work_orders.tax_rate_bps'))->toBe(500);

    $resolver->clearCompany($company, 'work_orders.tax_rate_bps');

    expect($resolver->integer($company, 'work_orders.tax_rate_bps'))->toBe(500);
    expect($admin->is($otherAdmin))->toBeFalse();
});

it('audits a super admin settings change', function () {
    $admin = platformAdmin();
    $roles = [];

    foreach (RoleName::cases() as $role) {
        $roles[$role->value] = PermissionRegistry::forRole($role);
    }

    $this->actingAs($admin)->put('/admin/settings', [
        'values' => ['technician.can_edit_equipment' => true],
        'roles' => $roles,
    ])->assertRedirect();

    expect(Activity::query()->where('event', 'platform_settings.updated')->count())->toBe(1)
        ->and(app(SettingsResolver::class)->boolean(null, 'technician.can_edit_equipment'))->toBeTrue();
});

it('lets a technician edit nameplate fields only when the setting is on', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create([
        'location_id' => $location->id,
        'customer_id' => $customer->id,
        'status' => 'active',
        'model' => 'OLD',
    ]);
    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);
    $payload = [
        'manufacturer' => 'Carrier',
        'model' => '48TC',
        'serial_number' => 'SN-PLATE',
        'tonnage' => 5,
        'notes' => 'Nameplate checked',
        'status' => 'retired',
    ];

    $this->actingAs($technician)
        ->put('/app/equipment/'.$equipment->ulid.'/nameplate', $payload)
        ->assertForbidden();

    app(SettingsResolver::class)->putCompany($company, 'technician.can_edit_equipment', true);
    $this->flushSession();

    $this->actingAs($technician)
        ->put('/app/equipment/'.$equipment->ulid.'/nameplate', $payload)
        ->assertRedirect();

    app(TenantContext::class)->set($company->id);
    $equipment->refresh();

    expect($equipment->model)->toBe('48TC')
        ->and($equipment->serial_number)->toBe('SN-PLATE')
        ->and($equipment->status->value)->toBe('active')
        ->and(EquipmentServiceEvent::query()->where('equipment_id', $equipment->id)->where('event_type', 'note')->where('summary', 'Nameplate updated.')->count())->toBe(1)
        ->and(Activity::query()->where('event', 'equipment.nameplate_updated')->count())->toBe(1);

    [$otherAdmin, $other] = workspace('Second Mechanical');
    app(TenantContext::class)->set($other->id);
    $this->flushSession();

    $this->actingAs($otherAdmin)
        ->put('/app/equipment/'.$equipment->ulid.'/nameplate', $payload)
        ->assertNotFound();

    expect($admin->exists)->toBeTrue();
});

it('requires two factor authentication and rejects unknown platform settings', function () {
    $plain = User::factory()->superAdmin()->create()->fresh();
    $this->actingAs($plain)->get('/admin/settings')->assertRedirect(route('admin.two-factor.show'));
    $this->actingAs($plain)->put('/admin/settings', [
        'values' => ['work_orders.tax_rate_bps' => 10],
        'roles' => [],
    ])->assertRedirect(route('admin.two-factor.show'));

    $this->flushSession();
    $admin = platformAdmin();
    $this->actingAs($admin)->put('/admin/settings', [
        'values' => ['not.a.real.setting' => 1],
        'roles' => ['admin' => PermissionRegistry::all()],
    ])->assertSessionHasErrors('values');

    expect(Activity::query()->where('event', 'platform_settings.updated')->count())->toBe(0);
});

it('forgets the platform cache when a super admin saves settings', function () {
    $admin = platformAdmin();
    $resolver = app(SettingsResolver::class);
    $resolver->putPlatform('work_orders.tax_rate_bps', 100);
    expect($resolver->integer(null, 'work_orders.tax_rate_bps'))->toBe(100);
    $roles = [];

    foreach (RoleName::cases() as $role) {
        $roles[$role->value] = PermissionRegistry::forRole($role);
    }

    $this->actingAs($admin)->put('/admin/settings', [
        'values' => ['work_orders.tax_rate_bps' => 250],
        'roles' => $roles,
    ])->assertRedirect()->assertSessionHas('success', 'Saved.');

    expect($resolver->integer(null, 'work_orders.tax_rate_bps'))->toBe(250)
        ->and(Activity::query()->where('event', 'platform_settings.updated')->count())->toBe(1);
});

it('keeps company setting overrides inside that company', function () {
    [$admin, $company] = workspace();
    [$otherAdmin, $other] = workspace('Other Mechanical');
    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);

    $this->actingAs($technician)->get('/app/settings/workspace')->assertForbidden();
    $this->flushSession();
    $this->actingAs($technician)->put('/app/settings/overrides', [
        'overrides' => ['work_orders.tax_rate_bps'],
        'values' => ['work_orders.tax_rate_bps' => 400],
    ])->assertForbidden();

    $this->flushSession();
    $this->actingAs($admin)->put('/app/settings/overrides', [
        'overrides' => ['work_orders.tax_rate_bps'],
        'values' => ['work_orders.tax_rate_bps' => 400],
    ])->assertRedirect();

    expect(app(SettingsResolver::class)->integer($company, 'work_orders.tax_rate_bps'))->toBe(400)
        ->and(app(SettingsResolver::class)->integer($other, 'work_orders.tax_rate_bps'))->toBe(0);

    $this->flushSession();
    app(TenantContext::class)->set($other->id);
    $this->actingAs($otherAdmin)->get('/app/settings/workspace')
        ->assertOk();
    expect(app(SettingsResolver::class)->integer($other, 'work_orders.tax_rate_bps'))->toBe(0);
});

it('rejects a duplicate nameplate serial and writes no history', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    Equipment::factory()->create([
        'location_id' => $location->id,
        'manufacturer' => 'Carrier',
        'serial_number' => 'SN-TAKEN',
    ]);
    $equipment = Equipment::factory()->create([
        'location_id' => $location->id,
        'manufacturer' => 'Carrier',
        'serial_number' => 'SN-FREE',
        'model' => 'OLD',
    ]);
    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);
    app(SettingsResolver::class)->putCompany($company, 'technician.can_edit_equipment', true);

    $this->actingAs($technician)->put('/app/equipment/'.$equipment->ulid.'/nameplate', [
        'manufacturer' => 'Carrier',
        'model' => '48TC',
        'serial_number' => 'SN-TAKEN',
        'tonnage' => 5,
        'notes' => 'Duplicate',
    ])->assertSessionHasErrors('serial_number');

    app(TenantContext::class)->set($company->id);
    $equipment->refresh();

    expect($equipment->serial_number)->toBe('SN-FREE')
        ->and($equipment->model)->toBe('OLD')
        ->and(EquipmentServiceEvent::query()->where('equipment_id', $equipment->id)->count())->toBe(0);

    expect($admin->exists)->toBeTrue();
});
