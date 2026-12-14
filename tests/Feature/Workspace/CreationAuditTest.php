<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentType;
use App\Models\Location;
use App\Models\RefrigerantType;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('renders the equipment form with catalog options for someone who can create equipment', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);

    $this->actingAs($admin)
        ->get('/app/equipment/create?location='.$location->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/Equipment/Form')
            ->has('types', EquipmentType::query()->where('is_active', true)->count())
            ->has('refrigerants', RefrigerantType::query()->where('is_active', true)->count())
            ->has('locations', 1));
});

it('saves equipment from a location with a catalog type and a half-ton step', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $location = Location::factory()->create();
    $type = EquipmentType::query()->where('slug', 'rtu')->firstOrFail();
    $refrigerant = RefrigerantType::query()->where('slug', 'r-410a')->firstOrFail();

    $this->actingAs($admin)->post('/app/locations/'.$location->ulid.'/equipment', [
        'manufacturer' => 'Carrier',
        'model' => '48TC',
        'unit_tag' => 'RTU-1',
        'serial_number' => 'SN-CREATE-1',
        'tonnage' => '5.5',
        'equipment_type_ulid' => $type->ulid,
        'refrigerant_type_ulid' => $refrigerant->ulid,
        'status' => 'active',
    ])->assertRedirect();

    $unit = Equipment::query()->where('serial_number', 'SN-CREATE-1')->firstOrFail();

    expect($unit->unit_tag)->toBe('RTU-1')
        ->and((int) $unit->getAttribute('equipment_type_id'))->toBe($type->id)
        ->and((int) $unit->getAttribute('refrigerant_type_id'))->toBe($refrigerant->id)
        ->and($unit->refrigerant_type)->toBe($refrigerant->name);
});

it('rejects tonnage that is not a half-ton step', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $location = Location::factory()->create();

    $this->actingAs($admin)->post('/app/locations/'.$location->ulid.'/equipment', [
        'manufacturer' => 'Carrier',
        'tonnage' => '1.2',
        'status' => 'active',
    ])->assertSessionHasErrors('tonnage');
});

it('hides equipment creation from a technician and a foreign location', function () {
    [$admin, $company] = workspace();
    [$otherAdmin, $other] = workspace('Other Mechanical');
    app(TenantContext::class)->set($company->id);
    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);
    $accountant = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($accountant, RoleName::Accountant);
    $dispatcher = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($dispatcher, RoleName::Dispatcher);
    $location = Location::factory()->create();
    app(TenantContext::class)->set($other->id);
    $foreign = Location::factory()->create();

    $this->actingAs($technician)->get('/app/equipment/create')->assertForbidden();
    $this->flushSession();
    $this->actingAs($accountant)->get('/app/equipment/create')->assertForbidden();
    $this->flushSession();
    $this->actingAs($dispatcher)->get('/app/equipment/create')->assertOk();
    $this->flushSession();
    $this->actingAs($technician)->post('/app/locations/'.$location->ulid.'/equipment', [
        'manufacturer' => 'Carrier',
        'status' => 'active',
    ])->assertForbidden();
    $this->flushSession();
    $this->actingAs($admin)->post('/app/locations/'.$foreign->ulid.'/equipment', [
        'manufacturer' => 'Carrier',
        'status' => 'active',
    ])->assertNotFound();
    $this->flushSession();
    $this->actingAs($otherAdmin)->get('/app/equipment/create?location='.$location->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('location', '')
            ->where('locations.0.ulid', $foreign->ulid));
});

it('edits and removes a contact and updates a location', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);

    $this->actingAs($admin)->post('/app/customers/'.$customer->ulid.'/contacts', [
        'name' => 'Pat Primary',
        'email' => 'pat@example.test',
        'primary' => true,
    ])->assertRedirect();

    $contact = $customer->contacts()->firstOrFail();

    $this->actingAs($admin)->put('/app/customers/'.$customer->ulid.'/contacts/'.$contact->ulid, [
        'name' => 'Pat Updated',
        'email' => 'pat@example.test',
    ])->assertRedirect();

    expect($contact->fresh()?->name)->toBe('Pat Updated');

    $this->actingAs($admin)->put('/app/locations/'.$location->ulid, [
        'label' => 'Renamed roof',
        'country' => 'US',
    ])->assertRedirect();

    expect($location->fresh()?->label)->toBe('Renamed roof');

    $this->actingAs($admin)->delete('/app/customers/'.$customer->ulid.'/contacts/'.$contact->ulid)->assertRedirect();

    expect($customer->contacts()->whereKey($contact->id)->exists())->toBeFalse();
});
