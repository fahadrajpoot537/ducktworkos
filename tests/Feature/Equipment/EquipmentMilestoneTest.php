<?php

declare(strict_types=1);

use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\CustomerContact;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\EquipmentType;
use App\Models\Location;
use App\Models\Subscription;
use App\Services\Billing\SubscriptionStateMachine;
use App\Services\Equipment\ReplacementFlagRefresher;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('rejects a second primary contact and a duplicate serial', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    Equipment::factory()->create([
        'location_id' => $location->id,
        'manufacturer' => 'Trane',
        'serial_number' => 'SN-1',
    ]);

    $this->actingAs($admin)->post('/app/customers/'.$customer->ulid.'/contacts', [
        'name' => 'Pat Primary',
        'primary' => true,
    ])->assertRedirect();

    $this->actingAs($admin)->post('/app/customers/'.$customer->ulid.'/contacts', [
        'name' => 'Second Primary',
        'primary' => true,
    ])->assertRedirect();

    expect(CustomerContact::query()->where('customer_id', $customer->id)->whereNotNull('primary_for_customer_id')->count())->toBe(1);

    $this->actingAs($admin)->post('/app/locations/'.$location->ulid.'/equipment', [
        'manufacturer' => 'Trane',
        'serial_number' => 'SN-1',
        'status' => 'active',
    ])->assertSessionHasErrors('serial_number');
});

it('will not archive a location that still has active equipment', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $location = Location::factory()->create();
    Equipment::factory()->create(['location_id' => $location->id]);

    $this->actingAs($admin)
        ->delete('/app/locations/'.$location->ulid)
        ->assertSessionHasErrors('location');

    expect(Location::query()->whereKey($location->id)->exists())->toBeTrue();
});

it('returns the same not found page for an unknown, foreign, or deleted qr token', function () {
    [$admin, $company] = workspace();
    [$otherAdmin, $other] = workspace('Other Mechanical');
    app(TenantContext::class)->set($company->id);
    $own = Equipment::factory()->create();
    app(TenantContext::class)->set($other->id);
    $foreign = Equipment::factory()->create();
    $deletedToken = $foreign->qr_token;
    $foreign->delete();

    $this->actingAs($admin)->get('/q/not-a-real-token')->assertNotFound();
    $this->actingAs($admin)->get('/q/'.$deletedToken)->assertNotFound();
    $this->flushSession();
    $this->actingAs($otherAdmin)->get('/q/'.$own->qr_token)->assertNotFound();
    $this->flushSession();
    $this->actingAs($admin)->get('/q/'.$own->qr_token)->assertRedirect('/app/equipment/'.$own->ulid);
});

it('refuses to update or delete a service event', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $equipment = Equipment::factory()->create();

    $this->actingAs($admin)->post('/app/equipment/'.$equipment->ulid.'/events', [
        'event_type' => 'note',
        'occurred_at' => now()->subDay()->toDateTimeString(),
        'summary' => 'Changed the filter',
    ])->assertRedirect();

    $event = EquipmentServiceEvent::query()->firstOrFail();

    expect(fn () => $event->update(['summary' => 'changed']))->toThrow(LogicException::class);

    expect(fn () => DB::table('equipment_service_events')->where('id', $event->id)->update(['summary' => 'changed']))
        ->toThrow(QueryException::class);
});

it('writes one flag change when the nightly refresh sees the same result twice', function () {
    [, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $type = EquipmentType::query()->where('slug', 'furnace')->firstOrFail();
    $equipment = Equipment::factory()->create([
        'install_date' => now()->subYears(21)->toDateString(),
    ]);
    $equipment->setAttribute('equipment_type_id', $type->id);
    $equipment->save();

    $refresher = app(ReplacementFlagRefresher::class);
    $refresher->refresh($equipment);
    $refresher->refresh($equipment->fresh() ?? $equipment);

    expect($equipment->fresh()?->getAttribute('replacement_flag'))->toBe('recommended')
        ->and(EquipmentServiceEvent::query()->where('event_type', 'flag_changed')->count())->toBe(1);
});

it('serves an svg qr image and kills the previous token on regenerate', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $equipment = Equipment::factory()->create();
    $previous = $equipment->qr_token;

    $this->actingAs($admin)
        ->get('/app/equipment/'.$equipment->ulid.'/qr')
        ->assertOk()
        ->assertHeader('content-type', 'image/svg+xml')
        ->assertHeader('x-content-type-options', 'nosniff');

    $this->actingAs($admin)->post('/app/equipment/'.$equipment->ulid.'/qr')->assertRedirect();

    $this->actingAs($admin)->get('/q/'.$previous)->assertNotFound();
    $this->actingAs($admin)->get('/q/'.$equipment->fresh()?->qr_token)->assertRedirect('/app/equipment/'.$equipment->ulid);
});

it('blocks new equipment routes when the subscription is suspended', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    $equipment = Equipment::factory()->create();

    $this->actingAs($admin)->get('/q/'.$equipment->qr_token)->assertForbidden();
    $this->actingAs($admin)->post('/app/equipment/'.$equipment->ulid.'/events', [
        'event_type' => 'note',
        'occurred_at' => now()->subHour()->toDateTimeString(),
        'summary' => 'Should not save',
    ])->assertForbidden();
});
