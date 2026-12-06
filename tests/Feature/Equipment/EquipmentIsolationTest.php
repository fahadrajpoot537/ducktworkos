<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentFile;
use App\Models\EquipmentType;
use App\Models\Location;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

it('returns 404 for another company on each equipment endpoint', function () {
    [$admin] = workspace('First Shop');
    [, $other] = workspace('Second Shop');
    app(TenantContext::class)->set($other->id);
    $equipment = Equipment::factory()->create();
    $location = Location::query()->withoutGlobalScopes()->findOrFail($equipment->location_id);
    $customer = Customer::query()->withoutGlobalScopes()->findOrFail($location->customer_id);
    $type = EquipmentType::query()->firstOrFail();
    $file = new EquipmentFile([
        'kind' => 'photo',
        'original_name' => 'nameplate.jpg',
    ]);
    $file->equipment_id = $equipment->id;
    $file->setAttribute('stored_path', 'companies/x/equipment/y/file.jpg');
    $file->setAttribute('mime', 'image/jpeg');
    $file->setAttribute('size_bytes', 12);
    $file->setAttribute('sha256', str_repeat('a', 64));
    $file->save();

    $this->flushSession();
    $calls = [
        ['get', '/app/customers/'.$customer->ulid],
        ['get', '/app/customers/'.$customer->ulid.'/edit'],
        ['put', '/app/customers/'.$customer->ulid],
        ['delete', '/app/customers/'.$customer->ulid],
        ['post', '/app/customers/'.$customer->ulid.'/contacts'],
        ['post', '/app/customers/'.$customer->ulid.'/restore'],
        ['post', '/app/customers/'.$customer->ulid.'/locations'],
        ['get', '/app/locations/'.$location->ulid],
        ['put', '/app/locations/'.$location->ulid],
        ['delete', '/app/locations/'.$location->ulid],
        ['post', '/app/locations/'.$location->ulid.'/equipment'],
        ['get', '/app/equipment/'.$equipment->ulid],
        ['put', '/app/equipment/'.$equipment->ulid],
        ['delete', '/app/equipment/'.$equipment->ulid],
        ['post', '/app/equipment/'.$equipment->ulid.'/move'],
        ['post', '/app/equipment/'.$equipment->ulid.'/decommission'],
        ['post', '/app/equipment/'.$equipment->ulid.'/reactivate'],
        ['post', '/app/equipment/'.$equipment->ulid.'/replace'],
        ['post', '/app/equipment/'.$equipment->ulid.'/flag'],
        ['post', '/app/equipment/'.$equipment->ulid.'/events'],
        ['get', '/app/equipment/'.$equipment->ulid.'/qr'],
        ['post', '/app/equipment/'.$equipment->ulid.'/qr'],
        ['post', '/app/equipment/'.$equipment->ulid.'/files'],
        ['get', '/app/equipment/'.$equipment->ulid.'/files/'.$file->ulid],
        ['get', '/app/equipment/'.$equipment->ulid.'/files/'.$file->ulid.'/thumbnail'],
        ['delete', '/app/equipment/'.$equipment->ulid.'/files/'.$file->ulid],
        ['put', '/app/settings/equipment-types/'.$type->ulid],
        ['get', '/q/'.$equipment->qr_token],
    ];

    foreach ($calls as [$method, $path]) {
        $this->actingAs($admin)->{$method}($path)->assertNotFound();
    }
});

it('keeps list and show query counts flat as rows grow', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    Location::factory()->count(2)->create(['customer_id' => $customer->id]);
    Equipment::factory()->count(3)->create();

    $list = function () use ($admin): void {
        isolationCold($admin);
        $this->actingAs($admin)->get('/app/equipment')->assertOk();
    };
    $customers = function () use ($admin): void {
        isolationCold($admin);
        $this->actingAs($admin)->get('/app/customers')->assertOk();
    };
    $customerShow = function () use ($admin, $customer): void {
        isolationCold($admin);
        $this->actingAs($admin)->get('/app/customers/'.$customer->ulid)->assertOk();
    };
    $unit = Equipment::query()->firstOrFail();
    $equipmentShow = function () use ($admin, $unit): void {
        isolationCold($admin);
        $this->actingAs($admin)->get('/app/equipment/'.$unit->ulid)->assertOk();
    };

    $equipmentListCount = isolationQueryCount($list);
    $customerListCount = isolationQueryCount($customers);
    $customerShowCount = isolationQueryCount($customerShow);
    $equipmentShowCount = isolationQueryCount($equipmentShow);

    Location::factory()->count(8)->create(['customer_id' => $customer->id]);
    Equipment::factory()->count(12)->create();

    expect(isolationQueryCount($list))->toBe($equipmentListCount)
        ->and(isolationQueryCount($customers))->toBe($customerListCount)
        ->and(isolationQueryCount($customerShow))->toBe($customerShowCount)
        ->and(isolationQueryCount($equipmentShow))->toBe($equipmentShowCount);
});

it('does not let users.manage or technicians.manage bypass equipment policies', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $equipment = Equipment::factory()->create();
    setPermissionsTeamId($company->id);
    $role = Role::create([
        'name' => 'office-only',
        'guard_name' => 'web',
        'company_id' => $company->id,
    ]);
    $role->givePermissionTo(['users.manage', 'technicians.manage']);
    $office = User::factory()->forCompany($company)->create();
    $office->assignRole($role);

    $this->flushSession();
    $this->actingAs($office)->get('/app/equipment')->assertForbidden();
    $this->actingAs($office)->post('/app/equipment/'.$equipment->ulid.'/move', [
        'location_ulid' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        'reason' => 'Should not move',
    ])->assertForbidden();
    $customerUlid = Customer::query()->withoutGlobalScopes()->whereKey($equipment->customer_id)->value('ulid');
    $this->actingAs($office)->delete('/app/customers/'.$customerUlid)->assertForbidden();
});

function isolationCold(User $user): void
{
    $user->unsetRelations();
    Cache::flush();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    test()->flushSession();
}

function isolationQueryCount(callable $callback): int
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
