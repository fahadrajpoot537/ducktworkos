<?php

declare(strict_types=1);

use App\Enums\SubscriptionStatus;
use App\Models\BillingInvoice;
use App\Models\Subscription;
use App\Services\Billing\SubscriptionStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows the opening invoice in the deferred billing history and hides it from another company', function () {
    [$owner] = workspace('Tatech');
    $machine = app(SubscriptionStateMachine::class);
    $machine->transition(
        Subscription::query()->firstOrFail(),
        SubscriptionStatus::Active,
        'trial converted',
    );

    Artisan::call('billing:generate');

    $invoice = BillingInvoice::withoutGlobalScopes()->firstOrFail();

    $this->actingAs($owner)
        ->get('/app/settings/billing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->has('invoices', 1)
            ->where('invoices.0.number', $invoice->number)
            ->where('invoices.0.status', 'open')
            ->where('invoices.0.ulid', $invoice->ulid)));

    [$other] = workspace('Harbor North');
    $this->flushSession();

    $this->actingAs($other)
        ->get('/app/settings/billing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->has('invoices', 0)));
});
