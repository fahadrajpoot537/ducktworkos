<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('renders the job form with catalog selects and saves a job', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();

    $this->actingAs($admin)
        ->get('/app/work-orders/create?customer='.$customer->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/WorkOrders/Form')
            ->has('types', WorkOrderType::query()->where('is_active', true)->count())
            ->has('priorities', WorkOrderPriority::query()->where('is_active', true)->count())
            ->where('customer', $customer->ulid));

    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'No cooling',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();

    $order = WorkOrder::query()->where('title', 'No cooling')->firstOrFail();

    expect($order->status->value)->toBe('pending')
        ->and($order->number)->toStartWith('WO-');

    $this->actingAs($admin)->get('/app/work-orders/'.$order->ulid)->assertOk();
});

it('blocks a technician from creating a job and hides another company job', function () {
    [$admin, $company] = workspace();
    [$otherAdmin, $other] = workspace('Other Mechanical');
    app(TenantContext::class)->set($company->id);
    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Hidden job',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Hidden job')->firstOrFail();

    $this->flushSession();
    $this->actingAs($technician)->get('/app/work-orders/create')->assertForbidden();
    $this->actingAs($technician)->get('/app/work-orders/'.$order->ulid)->assertForbidden();

    $this->flushSession();
    app(TenantContext::class)->set($other->id);
    $this->actingAs($otherAdmin)->get('/app/work-orders/'.$order->ulid)->assertNotFound();
});
