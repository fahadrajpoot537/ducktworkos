<?php

declare(strict_types=1);

use App\Enums\CompanyStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\SuspensionReason;
use App\Models\Activity;
use App\Models\BillingInvoice;
use App\Models\Company;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Services\Billing\SubscriptionStateMachine;
use App\Support\Billing\Money;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

it('issues one opening invoice when a trial ends into grace', function () {
    Mail::fake();
    workspace();
    $subscription = Subscription::query()->firstOrFail();
    $subscription->forceFill(['trial_ends_at' => now()->subDay()])->save();

    Artisan::call('subscriptions:advance');
    Artisan::call('subscriptions:advance');

    $fresh = Subscription::withoutGlobalScopes()->firstOrFail();
    expect($fresh->status)->toBe(SubscriptionStatus::Grace)
        ->and($fresh->current_period_start)->not->toBeNull()
        ->and($fresh->current_period_end)->not->toBeNull()
        ->and(BillingInvoice::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('returns a lapsed subscription to active when the invoice is paid in full', function (SubscriptionStatus $status) {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();

    if ($status === SubscriptionStatus::Suspended) {
        app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    } else {
        $subscription->forceFill(['status' => $status])->save();
    }

    $invoice = openInvoice($company, 4900);
    $events = SubscriptionEvent::withoutGlobalScopes()->where('reason', 'payment received')->count();
    $audits = Activity::query()->where('event', 'subscription.status_changed')->count();

    payInvoice($company, $invoice->ulid, 4900)->assertRedirect()->assertSessionDoesntHaveErrors();

    $fresh = Subscription::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail();
    expect($fresh->status)->toBe(SubscriptionStatus::Active)
        ->and($fresh->current_period_start)->not->toBeNull()
        ->and($fresh->current_period_end)->not->toBeNull()
        ->and(SubscriptionEvent::withoutGlobalScopes()->where('reason', 'payment received')->count())->toBe($events + 1)
        ->and(Activity::query()->where('event', 'subscription.status_changed')->count())->toBe($audits + 1);

    if ($status === SubscriptionStatus::Suspended) {
        expect($company->fresh()?->status)->toBe(CompanyStatus::Active)
            ->and($company->fresh()?->suspension_reason)->toBeNull();
        $this->flushSession();
        $this->actingAs($admin)->get('/app')->assertOk();
    }
})->with([
    SubscriptionStatus::Grace,
    SubscriptionStatus::PastDue,
    SubscriptionStatus::Suspended,
]);

it('does not reactivate a subscription on a partial payment', function () {
    [, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    Subscription::query()->where('company_id', $company->id)->firstOrFail()
        ->forceFill(['status' => SubscriptionStatus::Grace])->save();
    $invoice = openInvoice($company, 4900);
    $events = SubscriptionEvent::withoutGlobalScopes()->where('reason', 'payment received')->count();

    payInvoice($company, $invoice->ulid, 1000)->assertRedirect()->assertSessionDoesntHaveErrors();

    expect(Subscription::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail()->status)->toBe(SubscriptionStatus::Grace)
        ->and(SubscriptionEvent::withoutGlobalScopes()->where('reason', 'payment received')->count())->toBe($events)
        ->and($invoice->fresh()?->status->value)->toBe('open');
});

it('does not lift a manual suspension when the invoice is paid', function () {
    [, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    $company->forceFill([
        'status' => CompanyStatus::Suspended,
        'suspension_reason' => SuspensionReason::Manual,
        'suspended_at' => now(),
    ])->save();
    $invoice = openInvoice($company, 4900);

    payInvoice($company, $invoice->ulid, 4900)->assertRedirect();

    $fresh = $company->fresh();
    expect($fresh?->status)->toBe(CompanyStatus::Suspended)
        ->and($fresh?->suspension_reason)->toBe(SuspensionReason::Manual);
});

it('rejects a second payment and a payment on a void invoice', function () {
    [, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    Subscription::query()->where('company_id', $company->id)->firstOrFail()
        ->forceFill(['status' => SubscriptionStatus::PastDue])->save();
    $invoice = openInvoice($company, 4900);

    payInvoice($company, $invoice->ulid, 4900)->assertRedirect()->assertSessionDoesntHaveErrors();
    payInvoice($company, $invoice->ulid, 4900)->assertRedirect()->assertSessionHasErrors('invoice');

    $void = openInvoice($company, 2000, 'INV-VOID');
    $void->forceFill(['status' => 'void'])->save();
    payInvoice($company, $void->ulid, 2000)->assertRedirect()->assertSessionHasErrors('invoice');
});

it('keeps a past due workspace usable', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    Subscription::query()->where('company_id', $company->id)->firstOrFail()
        ->forceFill(['status' => SubscriptionStatus::PastDue])->save();

    $this->actingAs($admin)->get('/app')->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('subscription_lock.locked', false)
            ->where('subscription_warning', 'This subscription is past due. The workspace stays open while it is resolved.'));

    Subscription::query()->where('company_id', $company->id)->firstOrFail()
        ->forceFill(['status' => SubscriptionStatus::Grace])->save();

    $this->actingAs($admin)->get('/app/technicians')->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('subscription_lock.locked', false)
            ->where('subscription_warning', 'This subscription is in a grace period. The workspace stays open while it is resolved.'));
});

function openInvoice(Company $company, int $total, string $number = 'INV-OPEN'): BillingInvoice
{
    $invoice = new BillingInvoice([
        'number' => $number,
        'period_start' => '2026-11-01',
        'period_end' => '2026-12-01',
        'status' => 'open',
        'subtotal_cents' => $total,
        'tax_cents' => 0,
        'total_cents' => $total,
        'seats_billed' => 1,
        'unit_price_cents' => $total,
        'due_at' => now()->subDay(),
        'idempotency_key' => $company->id.':'.$number,
    ]);
    $invoice->company_id = $company->id;
    $invoice->save();

    return $invoice;
}

function payInvoice(Company $company, string $invoiceUlid, int $amount): TestResponse
{
    $platform = platformAdmin();
    test()->flushSession();

    return test()->actingAs($platform)->from('/admin/subscriptions/'.$company->ulid)
        ->post('/admin/subscriptions/'.$company->ulid.'/payments', [
            'invoice_ulid' => $invoiceUlid,
            'amount' => Money::majorFromCents($amount),
            'method' => 'check',
            'reference' => '100',
            'reason' => 'Check received.',
        ]);
}
