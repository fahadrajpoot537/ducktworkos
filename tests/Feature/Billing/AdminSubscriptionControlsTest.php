<?php

declare(strict_types=1);

use App\Enums\SubscriptionStatus;
use App\Enums\TechnicianStatus;
use App\Models\Activity;
use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\Technician;
use App\Services\Billing\SubscriptionStateMachine;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('rejects an invalid status change without writing an event or an audit row', function () {
    [, $company] = workspace();
    $events = SubscriptionEvent::withoutGlobalScopes()->count();
    $audits = Activity::query()->where('event', 'subscription.status_changed')->count();
    $platform = platformAdmin();
    $this->flushSession();

    $this->actingAs($platform)->from('/admin/subscriptions/'.$company->ulid)
        ->post('/admin/subscriptions/'.$company->ulid.'/status', [
            'status' => 'grace',
            'reason' => 'Skip a step',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('status');

    expect(SubscriptionEvent::withoutGlobalScopes()->count())->toBe($events)
        ->and(Activity::query()->where('event', 'subscription.status_changed')->count())->toBe($audits);
});

it('writes one subscription event and one audit row for a successful status change', function () {
    [, $company] = workspace();
    $events = SubscriptionEvent::withoutGlobalScopes()->count();
    $audits = Activity::query()->where('event', 'subscription.status_changed')->count();
    $platform = platformAdmin();
    $this->flushSession();

    $this->actingAs($platform)->post('/admin/subscriptions/'.$company->ulid.'/status', [
        'status' => 'active',
        'reason' => 'The first invoice was paid.',
    ])->assertRedirect()->assertSessionDoesntHaveErrors();

    expect(SubscriptionEvent::withoutGlobalScopes()->count())->toBe($events + 1)
        ->and(Activity::query()->where('event', 'subscription.status_changed')->count())->toBe($audits + 1)
        ->and(Subscription::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail()->status)->toBe(SubscriptionStatus::Active);
});

it('matches allowed statuses to the state machine for every status', function () {
    [, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->firstOrFail();
    $machine = app(SubscriptionStateMachine::class);
    $platform = platformAdmin();
    $this->flushSession();

    foreach (SubscriptionStatus::cases() as $status) {
        app(TenantContext::class)->set($company->id);
        $subscription->forceFill(['status' => $status])->save();
        app(TenantContext::class)->forget();

        $this->actingAs($platform)->get('/admin/subscriptions/'.$company->ulid)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('allowed_statuses', $machine->choices($status)));
    }
});

it('requires a future trial end when a suspended subscription returns to trialing', function () {
    [, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    $events = SubscriptionEvent::withoutGlobalScopes()->count();
    $platform = platformAdmin();
    $this->flushSession();

    $this->actingAs($platform)->from('/admin/subscriptions/'.$company->ulid)
        ->post('/admin/subscriptions/'.$company->ulid.'/status', [
            'status' => 'trialing',
            'reason' => 'Give them another trial.',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('trial_ends_at');

    expect(SubscriptionEvent::withoutGlobalScopes()->count())->toBe($events);
});

it('reactivates a canceled subscription only through the reactivate action', function () {
    [, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->firstOrFail();
    $subscription->forceFill([
        'status' => SubscriptionStatus::Canceled,
        'canceled_at' => now(),
    ])->save();
    $platform = platformAdmin();
    $this->flushSession();

    $this->actingAs($platform)->from('/admin/subscriptions/'.$company->ulid)
        ->post('/admin/subscriptions/'.$company->ulid.'/status', [
            'status' => 'active',
            'reason' => 'Bring them back.',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('status');

    $this->actingAs($platform)->post('/admin/subscriptions/'.$company->ulid.'/reactivate', [
        'status' => 'active',
        'reason' => 'Bring them back on a new period.',
    ])->assertRedirect()->assertSessionDoesntHaveErrors();

    $fresh = Subscription::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail();
    expect($fresh->status)->toBe(SubscriptionStatus::Active)
        ->and($fresh->canceled_at)->toBeNull()
        ->and($fresh->current_period_start?->isToday())->toBeTrue();
});

it('rejects a trial extension on an active subscription', function () {
    [, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->firstOrFail();
    $ends = $subscription->trial_ends_at;
    $subscription->forceFill(['status' => SubscriptionStatus::Active])->save();
    $platform = platformAdmin();
    $this->flushSession();

    $this->actingAs($platform)->from('/admin/subscriptions/'.$company->ulid)
        ->post('/admin/subscriptions/'.$company->ulid.'/trial', [
            'days' => 14,
            'reason' => 'More time.',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('days');

    expect(Subscription::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail()->trial_ends_at?->toDateString())
        ->toBe($ends?->toDateString());
});

it('rejects a seat limit below the active technician count', function () {
    [, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    Technician::query()->create([
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'status' => TechnicianStatus::Active,
    ]);
    $platform = platformAdmin();
    $this->flushSession();

    $this->actingAs($platform)->from('/admin/subscriptions/'.$company->ulid)
        ->post('/admin/subscriptions/'.$company->ulid.'/seats', [
            'seat_limit' => 0,
            'reason' => 'Too low.',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('seat_limit');
});

it('rejects voiding a paid invoice and paying an invoice that is not open', function () {
    [, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $invoice = new BillingInvoice([
        'number' => 'INV-PAID',
        'period_start' => '2026-11-01',
        'period_end' => '2026-12-01',
        'status' => 'paid',
        'subtotal_cents' => 4900,
        'tax_cents' => 0,
        'total_cents' => 4900,
        'seats_billed' => 1,
        'unit_price_cents' => 4900,
        'idempotency_key' => $company->id.':paid',
    ]);
    $invoice->company_id = $company->id;
    $invoice->save();
    $platform = platformAdmin();
    $this->flushSession();

    $this->actingAs($platform)->from('/admin/subscriptions/'.$company->ulid)
        ->post('/admin/subscriptions/'.$company->ulid.'/void', [
            'invoice_ulid' => $invoice->ulid,
            'reason' => 'They already paid.',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('invoice');

    $this->actingAs($platform)->from('/admin/subscriptions/'.$company->ulid)
        ->post('/admin/subscriptions/'.$company->ulid.'/payments', [
            'invoice_ulid' => $invoice->ulid,
            'amount' => '1.00',
            'method' => 'check',
            'reference' => '100',
            'reason' => 'Extra payment.',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('invoice');
});

it('records a super admin dollar amount as cents and shows the formatted price', function () {
    [, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $invoice = new BillingInvoice([
        'number' => 'INV-4900',
        'period_start' => '2026-12-01',
        'period_end' => '2027-01-01',
        'status' => 'open',
        'subtotal_cents' => 4900,
        'tax_cents' => 0,
        'total_cents' => 4900,
        'seats_billed' => 1,
        'unit_price_cents' => 4900,
        'idempotency_key' => $company->id.':formatted',
    ]);
    $invoice->company_id = $company->id;
    $invoice->save();
    $platform = platformAdmin();
    $this->flushSession();

    $this->actingAs($platform)->get('/admin/subscriptions/'.$company->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('subscription.price', 'USD 49.00')
            ->where('subscription.price_per_seat_cents', 4900));

    $this->actingAs($platform)->from('/admin/subscriptions/'.$company->ulid)
        ->post('/admin/subscriptions/'.$company->ulid.'/payments', [
            'invoice_ulid' => $invoice->ulid,
            'amount' => '4900',
            'method' => 'check',
            'reference' => 'dollars',
            'reason' => 'This field is dollars.',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('amount');

    app(TenantContext::class)->set($company->id);
    expect(BillingPayment::query()->count())->toBe(0);

    $this->actingAs($platform)->post('/admin/subscriptions/'.$company->ulid.'/payments', [
        'invoice_ulid' => $invoice->ulid,
        'amount' => '49.00',
        'method' => 'check',
        'reference' => '49',
        'reason' => 'Paid the period.',
    ])->assertRedirect()->assertSessionHasNoErrors();

    app(TenantContext::class)->set($company->id);
    expect(BillingPayment::query()->where('billing_invoice_id', $invoice->id)->value('amount_cents'))->toBe(4900);
});
