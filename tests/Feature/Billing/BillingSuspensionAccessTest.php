<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\CompanyStatus;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Enums\SuspensionReason;
use App\Enums\TechnicianStatus;
use App\Enums\UserStatus;
use App\Models\BillingInvoice;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\User;
use App\Services\Billing\SubscriptionStateMachine;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('lets a billing-suspended owner open billing and blocks the rest of the workspace', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    Technician::query()->create([
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'status' => TechnicianStatus::Active,
    ]);
    $invoice = new BillingInvoice([
        'number' => 'INV-DUE',
        'period_start' => '2026-10-01',
        'period_end' => '2026-11-01',
        'status' => 'open',
        'subtotal_cents' => 4900,
        'tax_cents' => 0,
        'total_cents' => 4900,
        'seats_billed' => 1,
        'unit_price_cents' => 4900,
        'due_at' => now()->subDay(),
        'idempotency_key' => $company->id.':due',
    ]);
    $invoice->company_id = $company->id;
    $invoice->save();

    $fresh = $company->fresh();
    expect($fresh?->status)->toBe(CompanyStatus::Suspended)
        ->and($fresh?->suspension_reason)->toBe(SuspensionReason::Billing);

    $this->actingAs($admin)->get('/app/settings/billing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('suspended', true)
            ->where('amount_due_cents', 4900)
            ->where('support_email', 'sales@ductworkos.com')
            ->where('overdue_invoices.0.number', 'INV-DUE')
            ->where('overdue_invoices.0.total_cents', 4900));

    $this->actingAs($admin)->get('/app')->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/SubscriptionLocked')
            ->where('subscription_lock.locked', true)
            ->where('subscription_lock.message', 'Your subscription has expired. Open Billing to renew.')
            ->where('subscription_lock.allowed_routes', ['app.billing.show', 'logout']));
    $this->actingAs($admin)->get('/app/technicians')->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('App/SubscriptionLocked'));
    $this->actingAs($admin)->get('/app/users')->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('App/SubscriptionLocked'));
    $this->actingAs($admin)->get('/app/settings/workspace')->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('App/SubscriptionLocked'));
    $this->actingAs($admin)->post('/app/technicians', [
        'first_name' => 'New',
        'last_name' => 'Tech',
        'status' => 'active',
        'user_ulid' => '',
    ])->assertForbidden();
    $this->actingAs($admin)->post('/app/settings/billing/plan', [
        'plan_ulid' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        'note' => 'Please change it',
    ])->assertForbidden();
    $this->actingAs($admin)->post('/logout')->assertRedirect();
});

it('keeps a manually suspended company out of the workspace and links the owner to billing', function () {
    [$admin, $company] = workspace();
    $company->forceFill([
        'status' => CompanyStatus::Suspended,
        'suspension_reason' => SuspensionReason::Manual,
        'suspended_at' => now(),
    ])->save();

    $this->actingAs($admin)->get('/app')
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Errors/Show')
            ->where('billing_href', route('app.billing.show')));
    $this->actingAs($admin)->get('/app/settings/billing')->assertOk();
});

it('does not lift a manual suspension when the subscription becomes active', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $company->forceFill([
        'status' => CompanyStatus::Suspended,
        'suspension_reason' => SuspensionReason::Manual,
        'suspended_at' => now(),
    ])->save();
    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    $machine = app(SubscriptionStateMachine::class);
    $machine->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    $machine->transition($subscription->fresh() ?? $subscription, SubscriptionStatus::Active, 'paid');

    $fresh = $company->fresh();
    expect($fresh?->status)->toBe(CompanyStatus::Suspended)
        ->and($fresh?->suspension_reason)->toBe(SuspensionReason::Manual);
    $this->actingAs($admin)->get('/app')->assertForbidden();
    $this->actingAs($admin)->get('/app/settings/billing')->assertOk();
});

it('hides another company invoice and still returns 404 for a foreign technician', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $technician = Technician::query()->create([
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'status' => TechnicianStatus::Active,
    ]);
    app(SubscriptionStateMachine::class)->transition(
        Subscription::query()->where('company_id', $company->id)->firstOrFail(),
        SubscriptionStatus::Suspended,
        'unpaid',
    );

    [$other, $otherCompany] = workspace('South Shop');
    $this->flushSession();
    app(TenantContext::class)->set($otherCompany->id);
    $foreign = new BillingInvoice([
        'number' => 'INV-FOREIGN',
        'period_start' => '2026-10-01',
        'period_end' => '2026-11-01',
        'status' => 'open',
        'subtotal_cents' => 100,
        'tax_cents' => 0,
        'total_cents' => 100,
        'seats_billed' => 1,
        'unit_price_cents' => 100,
        'idempotency_key' => $otherCompany->id.':foreign',
    ]);
    $foreign->company_id = $otherCompany->id;
    $foreign->save();

    $this->flushSession();
    $this->actingAs($admin)->get('/app/settings/billing')
        ->assertOk()
        ->assertDontSee('INV-FOREIGN', false);

    $this->flushSession();
    $this->actingAs($other)->get('/app/technicians/'.$technician->ulid)->assertNotFound();
});

it('blocks a disabled user and a user without billing permission', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    app(SubscriptionStateMachine::class)->transition(
        Subscription::query()->where('company_id', $company->id)->firstOrFail(),
        SubscriptionStatus::Suspended,
        'unpaid',
    );
    $technicianUser = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technicianUser, RoleName::Technician);

    $this->actingAs($technicianUser)->get('/app/settings/billing')
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/SubscriptionLocked')
            ->where('subscription_lock.message', 'Contact your company owner'));

    $admin->forceFill(['status' => UserStatus::Disabled])->save();
    $this->flushSession();
    $this->actingAs($admin)->get('/app/settings/billing')->assertForbidden();
});
