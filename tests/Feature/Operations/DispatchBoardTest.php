<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Enums\TimeOffType;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\TechnicianTimeOff;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Billing\SubscriptionStateMachine;
use App\Services\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('assigns from the board and rejects an unavailable or foreign technician', function () {
    [$admin, $company] = workspace();
    [$otherAdmin, $otherCompany] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create(['first_name' => 'Ada', 'last_name' => 'Field', 'status' => 'active']);
    $inactive = Technician::query()->create(['first_name' => 'Off', 'last_name' => 'Duty', 'status' => 'inactive']);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Board job',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Board job')->firstOrFail();
    $start = now()->addDay()->startOfHour();
    $end = $start->copy()->addHour();

    $this->actingAs($admin)->get('/app/dispatch?view=day&date='.$start->toDateString())
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/Dispatch/Index')
            ->where('technicians.0.ulid', $tech->ulid)
            ->where('unassigned.0.ulid', $order->ulid));

    assertQueryCount(13, function () use ($admin, $start): void {
        $this->actingAs($admin)->get('/app/dispatch?date='.$start->toDateString())->assertOk();
    });

    $this->actingAs($admin)->post('/app/dispatch/'.$order->ulid.'/move', [
        'technician_ulid' => $inactive->ulid,
        'scheduled_start_at' => $start->toDateTimeString(),
        'scheduled_end_at' => $end->toDateTimeString(),
    ])->assertSessionHasErrors('technician_ulid');

    app(TenantContext::class)->set($otherCompany->id);
    $foreign = Technician::query()->create(['first_name' => 'Other', 'last_name' => 'Crew', 'status' => 'active']);
    app(TenantContext::class)->set($company->id);
    $this->actingAs($admin)->post('/app/dispatch/'.$order->ulid.'/move', [
        'technician_ulid' => $foreign->ulid,
        'scheduled_start_at' => $start->toDateTimeString(),
        'scheduled_end_at' => $end->toDateTimeString(),
    ])->assertSessionHasErrors('technician_ulid');

    TechnicianTimeOff::query()->create([
        'technician_id' => $tech->id,
        'type' => TimeOffType::Vacation,
        'starts_at' => $start->copy()->subHour(),
        'ends_at' => $end->copy()->addHour(),
    ]);
    app(SettingsResolver::class)->putCompany($company, 'work_orders.availability_policy', 'block');
    $this->actingAs($admin)->post('/app/dispatch/'.$order->ulid.'/move', [
        'technician_ulid' => $tech->ulid,
        'scheduled_start_at' => $start->toDateTimeString(),
        'scheduled_end_at' => $end->toDateTimeString(),
    ])->assertSessionHasErrors('technician');

    app(SettingsResolver::class)->putCompany($company, 'work_orders.availability_policy', 'warn');
    $this->actingAs($admin)->post('/app/dispatch/'.$order->ulid.'/move', [
        'technician_ulid' => $tech->ulid,
        'scheduled_start_at' => $start->toDateTimeString(),
        'scheduled_end_at' => $end->toDateTimeString(),
    ])->assertRedirect()->assertSessionHas('success');
    expect(session('success'))->toContain('time off');
    expect($order->fresh()?->technicians()->where('technicians.id', $tech->id)->exists())->toBeTrue();

    $this->flushSession();
    $this->actingAs($otherAdmin)->post('/app/dispatch/'.$order->ulid.'/move', [
        'technician_ulid' => $foreign->ulid,
        'scheduled_start_at' => $start->toDateTimeString(),
        'scheduled_end_at' => $end->toDateTimeString(),
    ])->assertNotFound();
});

it('keeps the board to dispatchers and a live subscription', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $technician = User::factory()->forCompany($company)->create();
    $dispatcher = User::factory()->forCompany($company)->create();
    $provision = app(ProvisionCompany::class);
    $provision->assign($technician, RoleName::Technician);
    $provision->assign($dispatcher, RoleName::Dispatcher);
    $this->flushSession();
    $this->actingAs($technician)->get('/app/dispatch')->assertForbidden();
    $this->flushSession();
    $this->actingAs($dispatcher)->get('/app/dispatch')->assertOk();
    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    $this->flushSession();
    $this->actingAs($admin)->get('/app/dispatch')->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('App/SubscriptionLocked'));
});
