<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Billing\SubscriptionStateMachine;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows a technician only the jobs assigned to that person', function () {
    [$admin, $company] = workspace();
    [$otherAdmin] = workspace();
    app(TenantContext::class)->set($company->id);
    $provision = app(ProvisionCompany::class);
    $techUser = User::factory()->forCompany($company)->create();
    $otherUser = User::factory()->forCompany($company)->create();
    $provision->assign($techUser, RoleName::Technician);
    $provision->assign($otherUser, RoleName::Dispatcher);
    $mine = Technician::query()->create(['first_name' => 'Terry', 'last_name' => 'Tech', 'status' => 'active', 'user_id' => $techUser->id]);
    $other = Technician::query()->create(['first_name' => 'Dana', 'last_name' => 'Dispatch', 'status' => 'active', 'user_id' => $otherUser->id]);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $start = now()->timezone($company->timezone)->startOfDay()->addHours(10)->format('Y-m-d H:i:s');
    $end = now()->timezone($company->timezone)->startOfDay()->addHours(11)->format('Y-m-d H:i:s');

    foreach (['My condenser' => $mine, 'Someone else' => $other] as $title => $tech) {
        $this->actingAs($admin)->post('/app/work-orders', [
            'title' => $title,
            'customer_ulid' => $customer->ulid,
            'location_ulid' => $location->ulid,
            'type_ulid' => $type->ulid,
            'priority_ulid' => $priority->ulid,
        ])->assertRedirect();
        $order = WorkOrder::query()->where('title', $title)->firstOrFail();
        $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', [
            'technician_ulid' => $tech->ulid,
            'scheduled_start_at' => $start,
            'scheduled_end_at' => $end,
        ])->assertRedirect();
    }

    $this->flushSession();
    $this->actingAs($techUser)->get('/app/my-day')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/MyDay/Index')
            ->has('today', 1)
            ->where('today.0.title', 'My condenser')
            ->where('scan', '/app/scan'));

    $this->flushSession();
    $this->actingAs($otherUser)->get('/app/my-day')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('today', 2));

    $mineOrder = WorkOrder::query()->where('title', 'My condenser')->firstOrFail();
    $this->flushSession();
    $this->actingAs($techUser)->post('/app/work-orders/'.$mineOrder->ulid.'/start')->assertRedirect();
    $this->actingAs($techUser)->post('/app/work-orders/'.$mineOrder->ulid.'/complete', [
        'completion_summary' => 'Finished from my day.',
        'failure_found' => false,
        'recommended_next_action' => 'close',
    ])->assertRedirect();
    expect($mineOrder->fresh()?->status->value)->toBe('completed');

    app(TenantContext::class)->set($company->id);
    $hidden = WorkOrder::query()->where('title', 'Someone else')->firstOrFail();
    $this->flushSession();
    $this->actingAs($otherAdmin)->get('/app/work-orders/'.$hidden->ulid)->assertNotFound();

    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    $this->flushSession();
    $this->actingAs($admin)->get('/app/my-day')->assertForbidden();
});
