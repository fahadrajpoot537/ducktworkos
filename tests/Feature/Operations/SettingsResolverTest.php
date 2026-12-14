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
        ->and(EquipmentServiceEvent::query()->where('equipment_id', $equipment->id)->where('summary', 'Nameplate updated.')->count())->toBe(1)
        ->and(Activity::query()->where('event', 'equipment.nameplate_updated')->count())->toBe(1);

    [$otherAdmin, $other] = workspace('Second Mechanical');
    app(TenantContext::class)->set($other->id);
    $this->flushSession();

    $this->actingAs($otherAdmin)
        ->put('/app/equipment/'.$equipment->ulid.'/nameplate', $payload)
        ->assertNotFound();

    expect($admin->exists)->toBeTrue();
});
