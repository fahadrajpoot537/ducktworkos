<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Mail\FieldNotice;
use App\Mail\QuoteMail;
use App\Models\CompanyNotification;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Billing\SubscriptionStateMachine;
use App\Services\Operations\CompanyNotifier;
use App\Services\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('sends each job event once and shows a failed message to an admin', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $notifier = app(CompanyNotifier::class);
    $mail = new QuoteMail('Quote', 'Quote', 'Hello');
    $notifier->send($company, 'quote:1:sent:abc', 'quote_sent', 'buyer@harbor.test', $mail);
    $notifier->send($company, 'quote:1:sent:abc', 'quote_sent', 'buyer@harbor.test', $mail);
    Mail::assertQueued(QuoteMail::class, 1);
    expect(CompanyNotification::query()->count())->toBe(1);

    app(SettingsResolver::class)->putCompany($company, 'work_orders.notifications', [
        'job_scheduled' => true,
        'job_assigned' => false,
        'invoice_sent' => true,
        'quote_sent' => true,
    ]);
    $notifier->send($company, 'work_order:1:assigned:9', 'job_assigned', 'tech@harbor.test', new FieldNotice('Assigned', 'Assigned', 'Assigned'));
    expect(CompanyNotification::query()->where('kind', 'job_assigned')->count())->toBe(0);

    $customer = Customer::factory()->create(['email' => 'buyer@harbor.test']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'first_name' => 'Ada',
        'last_name' => 'Field',
        'status' => 'active',
        'email' => 'ada@harbor.test',
    ]);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Notify me',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Notify me')->firstOrFail();
    $start = now()->addDay()->format('Y-m-d H:i:s');
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', [
        'technician_ulid' => $tech->ulid,
        'scheduled_start_at' => $start,
        'scheduled_end_at' => now()->addDay()->addHour()->format('Y-m-d H:i:s'),
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', [
        'technician_ulid' => $tech->ulid,
        'scheduled_start_at' => $start,
        'scheduled_end_at' => now()->addDay()->addHour()->format('Y-m-d H:i:s'),
    ])->assertRedirect();
    expect(CompanyNotification::query()->where('kind', 'job_scheduled')->count())->toBe(1)
        ->and(CompanyNotification::query()->where('kind', 'job_assigned')->count())->toBe(0);

    $row = CompanyNotification::query()->where('kind', 'quote_sent')->firstOrFail();
    $notifier->markFailed($row, 'SQLSTATE[HY000] connection refused');
    $row->refresh();
    expect($row->error)->toBe('The message could not be sent.')
        ->and($row->error)->not->toContain('SQLSTATE');

    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);
    Mail::assertSent(FieldNotice::class, fn (FieldNotice $mail): bool => $mail->hasTo('buyer@harbor.test') && $mail->subjectLine === 'Job scheduled');
    Mail::assertSent(FieldNotice::class, 1);
    $this->actingAs($admin)->get('/app/notifications?status=failed')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/Notifications/Index')
            ->where('filters.status', 'failed')
            ->where('notifications.data.0.kind', 'quote_sent')
            ->where('notifications.data.0.error', 'The message could not be sent.'));
    $this->actingAs($admin)->get('/app/notifications')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.status', 'all')
            ->where('notifications.data.0.kind', 'job_scheduled')
            ->where('notifications.data.0.status', 'sent')
            ->where('notifications.data.0.recipient', 'buyer@harbor.test'));
    $this->flushSession();
    $this->actingAs($technician)->get('/app/notifications')->assertForbidden();

    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    $this->flushSession();
    $this->actingAs($admin)->get('/app/notifications')->assertForbidden();
});

it('emails the technician and the customer once when a job is assigned with a start time', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create(['email' => 'buyer@harbor.test']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'first_name' => 'Ada',
        'last_name' => 'Field',
        'status' => 'active',
        'email' => 'ada@harbor.test',
    ]);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Both notices',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Both notices')->firstOrFail();
    $start = now()->addDay()->format('Y-m-d H:i:s');
    $payload = [
        'technician_ulid' => $tech->ulid,
        'scheduled_start_at' => $start,
        'scheduled_end_at' => now()->addDay()->addHour()->format('Y-m-d H:i:s'),
    ];
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', $payload)->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', $payload)->assertRedirect();

    Mail::assertSent(FieldNotice::class, fn (FieldNotice $mail): bool => $mail->hasTo('ada@harbor.test') && $mail->subjectLine === 'Job assigned');
    Mail::assertSent(FieldNotice::class, fn (FieldNotice $mail): bool => $mail->hasTo('buyer@harbor.test') && $mail->subjectLine === 'Job scheduled');
    Mail::assertSent(FieldNotice::class, 2);
    expect(CompanyNotification::query()->where('kind', 'job_assigned')->where('status', 'sent')->count())->toBe(1)
        ->and(CompanyNotification::query()->where('kind', 'job_scheduled')->where('status', 'sent')->count())->toBe(1);
});
