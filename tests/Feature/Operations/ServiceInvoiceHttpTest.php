<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Mail\ServiceInvoiceMail;
use App\Models\CompanyBranding;
use App\Models\Customer;
use App\Models\Location;
use App\Models\ServiceInvoice;
use App\Models\ServiceInvoiceItem;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Billing\SubscriptionStateMachine;
use App\Services\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('invoices a completed job in cents, then sends, pays, and prints through the authorized route', function () {
    [$admin, $company] = workspace();
    [$otherAdmin] = workspace();
    app(TenantContext::class)->set($company->id);
    app(SettingsResolver::class)->putCompany($company, 'work_orders.tax_rate_bps', 825);
    Storage::disk('public')->put('logos/north.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true));
    $branding = CompanyBranding::query()->first();
    if ($branding instanceof CompanyBranding) {
        $branding->logo_path = 'logos/north.png';
        $branding->save();
    }
    $customer = Customer::factory()->create(['email' => 'ap@harbor.test', 'name' => 'Harbor Freight']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create(['first_name' => 'Ada', 'last_name' => 'Field', 'status' => 'active']);

    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Install the rooftop unit',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Install the rooftop unit')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', ['technician_ulid' => $tech->ulid])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/labor', [
        'technician_ulid' => $tech->ulid,
        'minutes' => 60,
        'billable' => true,
        'description' => 'Install',
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/complete', [
        'completion_summary' => 'Installed.',
        'failure_found' => false,
        'recommended_next_action' => 'close',
    ])->assertRedirect();

    $this->actingAs($admin)->get('/app/invoices')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/Invoices/Index')
            ->where('work_orders.0.ulid', $order->ulid)
            ->has('customers'));

    assertQueryCount(13, function () use ($admin): void {
        $this->actingAs($admin)->get('/app/invoices')->assertOk();
    });

    $this->actingAs($admin)->post('/app/invoices', ['work_order_ulid' => $order->ulid])->assertRedirect();
    $invoice = ServiceInvoice::query()->where('work_order_id', $order->id)->firstOrFail();
    expect($invoice->subtotal_cents)->toBe(9500)
        ->and($invoice->tax_cents)->toBe(783)
        ->and($invoice->total_cents)->toBe(10283)
        ->and($invoice->status->value)->toBe('draft')
        ->and($invoice->number)->toStartWith('INV-');

    $this->actingAs($admin)->put('/app/invoices/'.$invoice->ulid, [
        'lines' => [['description' => 'Adjusted install', 'quantity' => '1.5', 'unit_price_cents' => 333]],
    ])->assertRedirect();
    $invoice->refresh();
    $line = ServiceInvoiceItem::query()->where('service_invoice_id', $invoice->id)->firstOrFail();
    expect($line->line_total_cents)->toBe(500)
        ->and($invoice->tax_cents)->toBe(41)
        ->and($invoice->total_cents)->toBe(541);

    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/payments', [
        'amount_cents' => 100,
        'method' => 'cash',
    ])->assertSessionHasErrors(['invoice' => 'Send the invoice before recording a payment.']);
    $invoice->refresh();
    expect($invoice->status->value)->toBe('draft')->and($invoice->amount_paid_cents)->toBe(0);

    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/send')->assertRedirect();
    $invoice->refresh();
    Mail::assertQueued(ServiceInvoiceMail::class);
    expect($invoice->status->value)->toBe('sent')->and($invoice->issued_at)->not->toBeNull();

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/labor', [
        'technician_ulid' => $tech->ulid,
        'minutes' => 15,
        'billable' => true,
        'description' => 'Too late',
    ])->assertSessionHasErrors('entry');

    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/payments', [
        'amount_cents' => 200,
        'method' => 'check',
        'reference' => '1001',
    ])->assertRedirect();
    $invoice->refresh();
    expect($invoice->status->value)->toBe('partially_paid')
        ->and($invoice->amount_paid_cents)->toBe(200)
        ->and($invoice->issued_at)->not->toBeNull();

    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/payments', [
        'amount_cents' => 341,
        'method' => 'card',
        'reference' => 'final',
    ])->assertRedirect();
    $invoice->refresh();
    expect($invoice->status->value)->toBe('paid')
        ->and($invoice->amount_paid_cents)->toBe(541)
        ->and($invoice->issued_at)->not->toBeNull();

    $download = $this->actingAs($admin)->get('/app/invoices/'.$invoice->ulid.'/pdf');
    $download->assertOk();
    $invoice->refresh();
    expect($download->headers->get('content-type'))->toContain('application/pdf')
        ->and($download->headers->get('x-content-type-options'))->toBe('nosniff')
        ->and(substr($download->streamedContent(), 0, 4))->toBe('%PDF')
        ->and(is_string($invoice->pdf_path))->toBeTrue()
        ->and(Storage::disk('local')->exists((string) $invoice->pdf_path))->toBeTrue()
        ->and(Storage::disk('public')->exists((string) $invoice->pdf_path))->toBeFalse();

    $this->get('/storage/'.(string) $invoice->pdf_path)->assertNotFound();
    auth()->logout();
    $this->get('/app/invoices/'.$invoice->ulid.'/pdf')->assertRedirect('/login');

    $this->flushSession();
    $this->actingAs($otherAdmin)->get('/app/invoices/'.$invoice->ulid)->assertNotFound();
    $this->actingAs($otherAdmin)->get('/app/invoices/'.$invoice->ulid.'/pdf')->assertNotFound();
    $this->actingAs($otherAdmin)->put('/app/invoices/'.$invoice->ulid, [
        'lines' => [['description' => 'Stolen', 'quantity' => '1', 'unit_price_cents' => 1]],
    ])->assertNotFound();
    $this->actingAs($otherAdmin)->post('/app/invoices/'.$invoice->ulid.'/send')->assertNotFound();
    $this->actingAs($otherAdmin)->post('/app/invoices/'.$invoice->ulid.'/payments', [
        'amount_cents' => 1,
        'method' => 'cash',
    ])->assertNotFound();
    $this->actingAs($otherAdmin)->post('/app/invoices/'.$invoice->ulid.'/void', ['reason' => 'no'])->assertNotFound();
    $this->actingAs($otherAdmin)->post('/app/invoices', ['work_order_ulid' => $order->ulid])->assertSessionHasErrors('work_order_ulid');
    app(TenantContext::class)->set($company->id);
    expect(ServiceInvoice::query()->where('work_order_id', $order->id)->count())->toBe(1);
});

it('keeps invoice actions inside each role and blocks a locked subscription', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $provision = app(ProvisionCompany::class);
    $dispatcher = User::factory()->forCompany($company)->create();
    $technician = User::factory()->forCompany($company)->create();
    $accountant = User::factory()->forCompany($company)->create();
    $provision->assign($dispatcher, RoleName::Dispatcher);
    $provision->assign($technician, RoleName::Technician);
    $provision->assign($accountant, RoleName::Accountant);
    $customer = Customer::factory()->create(['email' => 'ap@harbor.test']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create(['first_name' => 'Ada', 'last_name' => 'Field', 'status' => 'active']);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Role invoice job',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Role invoice job')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', ['technician_ulid' => $tech->ulid])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/labor', [
        'technician_ulid' => $tech->ulid,
        'minutes' => 30,
        'billable' => true,
        'description' => 'Time',
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/complete', [
        'completion_summary' => 'Done.',
        'failure_found' => false,
        'recommended_next_action' => 'close',
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/invoices', ['work_order_ulid' => $order->ulid])->assertRedirect();
    $invoice = ServiceInvoice::query()->where('work_order_id', $order->id)->firstOrFail();

    foreach (['/app/invoices', '/app/invoices/'.$invoice->ulid, '/app/invoices/'.$invoice->ulid.'/pdf'] as $url) {
        $this->flushSession();
        $this->actingAs($technician)->get($url)->assertForbidden();
    }
    $this->flushSession();
    $this->actingAs($technician)->post('/app/invoices', ['work_order_ulid' => $order->ulid])->assertForbidden();
    $this->actingAs($technician)->put('/app/invoices/'.$invoice->ulid, [
        'lines' => [['description' => 'No', 'quantity' => '1', 'unit_price_cents' => 1]],
    ])->assertForbidden();
    $this->actingAs($technician)->post('/app/invoices/'.$invoice->ulid.'/send')->assertForbidden();
    $this->actingAs($technician)->post('/app/invoices/'.$invoice->ulid.'/payments', [
        'amount_cents' => 1,
        'method' => 'cash',
    ])->assertForbidden();
    $this->actingAs($technician)->post('/app/invoices/'.$invoice->ulid.'/void', ['reason' => 'no'])->assertForbidden();

    $this->flushSession();
    $this->actingAs($dispatcher)->get('/app/invoices')->assertOk();
    $this->actingAs($dispatcher)->post('/app/invoices/'.$invoice->ulid.'/void', ['reason' => 'Dispatcher cannot void'])->assertForbidden();
    expect($invoice->fresh()?->status->value)->toBe('draft');

    $this->flushSession();
    $this->actingAs($accountant)->post('/app/invoices/'.$invoice->ulid.'/void', ['reason' => 'Duplicate bill'])->assertRedirect();
    expect($invoice->fresh()?->status->value)->toBe('void')
        ->and($invoice->fresh()?->void_reason)->toBe('Duplicate bill');
    $this->actingAs($accountant)->post('/app/invoices/'.$invoice->ulid.'/payments', [
        'amount_cents' => 1,
        'method' => 'cash',
    ])->assertSessionHasErrors(['invoice' => 'Send the invoice before recording a payment.']);
    expect($invoice->fresh()?->status->value)->toBe('void');

    Route::middleware(['web', 'auth', 'verified', 'active', 'tenant'])->post('/app/_invoice-boom', function (): void {
        throw new RuntimeException('SQLSTATE[HY000] select * from service_invoices');
    });
    $logged = null;
    Log::listen(function ($message) use (&$logged): void {
        $logged = $message;
    });
    $this->flushSession();
    $this->actingAs($admin)->post('/app/_invoice-boom')->assertRedirect()->assertSessionHas('error');
    expect(session('error'))->toBe('We could not save your changes. Nothing was saved.')
        ->and(session('error'))->not->toContain('SQLSTATE')
        ->and(session('error_reference'))->toStartWith('ERR-');

    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');
    $this->flushSession();
    $this->actingAs($admin)->get('/app/invoices')->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('App/SubscriptionLocked'));
});
