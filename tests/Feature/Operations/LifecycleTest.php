<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\AgreementStatus;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Mail\QuoteMail;
use App\Mail\ServiceInvoiceMail;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentType;
use App\Models\Invitation;
use App\Models\Location;
use App\Models\Quote;
use App\Models\ServiceAgreement;
use App\Models\ServiceInvoice;
use App\Models\ServicePayment;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Operations\AgreementWorkflow;
use App\Services\Operations\CommercialDocuments;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

uses(RefreshDatabase::class);

it('walks an invoice from draft to void and reverses a payment in one place', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create(['email' => 'ap@harbor.test']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create(['first_name' => 'Ada', 'last_name' => 'Field', 'status' => 'active']);

    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Invoice lifecycle',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Invoice lifecycle')->firstOrFail();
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
    $this->actingAs($admin)->post('/app/invoices', ['work_order_ulid' => $order->ulid])->assertRedirect();
    $invoice = ServiceInvoice::query()->where('work_order_id', $order->id)->firstOrFail();

    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/payments', [
        'amount_cents' => 100,
        'method' => 'cash',
    ])->assertSessionHasErrors('invoice');
    expect(ServicePayment::query()->where('service_invoice_id', $invoice->id)->count())->toBe(0);

    $this->actingAs($admin)->put('/app/invoices/'.$invoice->ulid, [
        'lines' => [['description' => 'Install', 'quantity' => '1', 'unit_price_cents' => 10000]],
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/duplicate')->assertRedirect();
    $copy = ServiceInvoice::query()->where('id', '!=', $invoice->id)->firstOrFail();
    expect($copy->status->value)->toBe('draft')
        ->and($copy->number)->not->toBe($invoice->number);
    $this->actingAs($admin)->post('/app/invoices/'.$copy->ulid.'/discard')->assertRedirect();
    expect(ServiceInvoice::query()->whereKey($copy->id)->exists())->toBeFalse()
        ->and($invoice->fresh()?->status->value)->toBe('draft');

    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/send')->assertRedirect();
    $invoice->refresh();
    expect($invoice->status->value)->toBe('sent')->and($invoice->due_at)->not->toBeNull();
    $disk = app(CommercialDocuments::class)->diskName();
    $path = (string) $invoice->pdf_path;
    $hash = hash('sha256', (string) Storage::disk($disk)->get($path));
    Mail::assertQueued(ServiceInvoiceMail::class, 1);

    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/send', [
        'client_uuid' => (string) Str::uuid(),
    ])->assertRedirect();
    $invoice->refresh();
    expect($invoice->status->value)->toBe('sent')
        ->and($invoice->pdf_path)->toBe($path)
        ->and(hash('sha256', (string) Storage::disk($disk)->get($path)))->toBe($hash);
    Mail::assertQueued(ServiceInvoiceMail::class, 2);
    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/discard')->assertSessionHasErrors('invoice');
    expect($invoice->fresh()?->deleted_at)->toBeNull();

    $total = (int) $invoice->total_cents;
    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/payments', [
        'amount_cents' => 1000,
        'method' => 'check',
        'reference' => 'NW-1',
    ])->assertRedirect();
    expect($invoice->fresh()?->status->value)->toBe('partially_paid');
    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/payments', [
        'amount_cents' => $total - 1000,
        'method' => 'check',
        'reference' => 'NW-2',
    ])->assertRedirect();
    expect($invoice->fresh()?->status->value)->toBe('paid');

    $payments = ServicePayment::query()->where('service_invoice_id', $invoice->id)->orderBy('id')->get();
    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/payments/'.$payments[1]->ulid.'/reverse', [
        'reason' => 'Applied to the wrong invoice.',
    ])->assertRedirect();
    expect($invoice->fresh()?->status->value)->toBe('partially_paid')
        ->and($invoice->fresh()?->amount_paid_cents)->toBe(1000)
        ->and(Activity::query()->where('event', 'service_invoices.payment_reversed')->count())->toBe(1);
    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/payments/'.$payments[0]->ulid.'/reverse', [
        'reason' => 'That check was not ours.',
    ])->assertRedirect();
    expect($invoice->fresh()?->status->value)->toBe('sent')
        ->and($invoice->fresh()?->amount_paid_cents)->toBe(0);
    $reversedAt = $payments[0]->fresh()?->reversed_at;
    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/payments/'.$payments[0]->ulid.'/reverse', [
        'reason' => 'Again',
    ])->assertSessionHasErrors('reason');
    expect($payments[0]->fresh()?->reversed_at?->toDateTimeString())->toBe($reversedAt?->toDateTimeString())
        ->and($invoice->fresh()?->amount_paid_cents)->toBe(0);

    $invoice->forceFill(['due_at' => now()->toDateString()])->save();
    $this->actingAs($admin)->get('/app/invoices/'.$invoice->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('invoice.status', 'sent')->where('invoice.overdue', false));
    $invoice->forceFill(['due_at' => now()->subDay()->toDateString()])->save();
    $this->actingAs($admin)->get('/app/invoices/'.$invoice->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('invoice.status', 'sent')->where('invoice.overdue', true)->where('invoice.due_at', now()->subDay()->toDateString()));

    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/void', ['reason' => 'Issued in error.'])->assertRedirect();
    expect($invoice->fresh()?->status->value)->toBe('void');
    $this->actingAs($admin)->post('/app/invoices/'.$invoice->ulid.'/payments/'.$payments[1]->ulid.'/reverse', [
        'reason' => 'Too late',
    ])->assertSessionHasErrors('reason');
    expect($payments[1]->fresh()?->reversed_at)->not->toBeNull();
});

it('expires a quote everywhere, copies it, and edits only a draft', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create(['email' => 'buyer@harbor.test']);
    $this->actingAs($admin)->post('/app/quotes', [
        'mode' => 'standalone',
        'customer_ulid' => $customer->ulid,
        'valid_until' => now()->subDay()->toDateString(),
        'lines' => [['description' => 'Coil', 'quantity' => '1', 'unit_price_cents' => 2500]],
    ])->assertRedirect();
    $quote = Quote::query()->firstOrFail();
    $this->actingAs($admin)->post('/app/quotes/'.$quote->ulid.'/send', [
        'client_uuid' => (string) Str::uuid(),
    ])->assertRedirect();
    $quote->refresh();
    $this->actingAs($admin)->get('/app/quotes/'.$quote->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('quote.status', 'expired'));

    expect(app(CommercialDocuments::class)->expireQuotes())->toBe(1)
        ->and(app(CommercialDocuments::class)->expireQuotes())->toBe(0)
        ->and($quote->fresh()?->status->value)->toBe('expired');

    $token = null;
    Mail::assertQueued(QuoteMail::class, function (QuoteMail $mail) use (&$token): bool {
        if (preg_match('#/quote/([A-Fa-f0-9]{64})#', $mail->bodyText, $match) !== 1) {
            return false;
        }
        $token = $match[1];

        return true;
    });
    $this->get('/quote/'.$token)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Quote')->where('expired', true));
    $this->post('/quote/'.$token, ['decision' => 'accepted', 'name' => 'Pat'])->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Quote')->where('expired', true));
    expect($quote->fresh()?->status->value)->toBe('expired')
        ->and($quote->fresh()?->accepted_by_name)->toBeNull();

    $this->actingAs($admin)->put('/app/quotes/'.$quote->ulid, [
        'valid_until' => now()->addMonth()->toDateString(),
        'lines' => [['description' => 'Changed', 'quantity' => '1', 'unit_price_cents' => 100]],
    ])->assertSessionHasErrors('quote');
    expect($quote->fresh()?->total_cents)->toBe($quote->total_cents);

    $this->actingAs($admin)->post('/app/quotes/'.$quote->ulid.'/duplicate')->assertRedirect();
    $copy = Quote::query()->where('status', 'draft')->firstOrFail();
    expect($copy->number)->not->toBe($quote->number);
});

it('appends a job note, resumes from hold, and blocks an edit after completion', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create(['first_name' => 'Ada', 'last_name' => 'Field', 'status' => 'active']);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Hold me',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Hold me')->firstOrFail();
    $uuid = (string) Str::uuid();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/notes', [
        'body' => 'First note',
        'visibility' => 'internal',
        'client_uuid' => $uuid,
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/notes', [
        'body' => 'Replayed with different words',
        'visibility' => 'internal',
        'client_uuid' => $uuid,
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/notes', [
        'body' => 'Second note',
        'visibility' => 'internal',
        'client_uuid' => (string) Str::uuid(),
    ])->assertRedirect();
    $notes = WorkOrderNote::query()->where('work_order_id', $order->id)->orderBy('id')->get();
    expect($notes)->toHaveCount(2)
        ->and($notes[0]->body)->toBe('First note')
        ->and($notes[1]->body)->toBe('Second note');
    $notesResponse = $this->put('/app/work-orders/'.$order->ulid.'/notes', ['body' => 'Edited']);
    expect($notesResponse->exception)->toBeInstanceOf(MethodNotAllowedHttpException::class)
        ->and(WorkOrderNote::query()->where('work_order_id', $order->id)->count())->toBe(2);

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/complete', [
        'completion_summary' => 'Too soon',
        'failure_found' => false,
        'recommended_next_action' => 'close',
    ])->assertSessionHasErrors('status');
    expect($order->fresh()?->status->value)->toBe('pending');

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', ['technician_ulid' => $tech->ulid])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/hold', ['reason' => 'Waiting on a part'])->assertRedirect();
    expect($order->fresh()?->status->value)->toBe('on_hold');
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();
    expect($order->fresh()?->status->value)->toBe('in_progress');

    $this->actingAs($admin)->put('/app/work-orders/'.$order->ulid, [
        'title' => 'Renamed',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    expect($order->fresh()?->title)->toBe('Renamed');
    $order->forceFill(['status' => 'completed'])->save();
    $this->actingAs($admin)->put('/app/work-orders/'.$order->ulid, [
        'title' => 'Should not stick',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertSessionHasErrors('title');
    expect($order->fresh()?->title)->toBe('Renamed');
});

it('refuses to edit an active agreement and keeps the units', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $agreement = app(AgreementWorkflow::class)->create($company, $customer, now()->toDateString(), now()->addYear()->toDateString(), 180000, 'annual', '1.00', 1000, null, null, null, false, [[
        'equipment' => $equipment,
        'cadence' => 'annual',
        'interval_months' => 12,
    ]], 'Original note');
    $this->actingAs($admin)->post('/app/agreements/'.$agreement->ulid.'/activate')->assertRedirect();
    expect($agreement->fresh()?->status)->toBe(AgreementStatus::Active);

    $this->actingAs($admin)->put('/app/agreements/'.$agreement->ulid, [
        'customer_ulid' => $customer->ulid,
        'equipment' => [$equipment->ulid],
        'cadence' => 'annual',
        'start_date' => now()->toDateString(),
        'end_date' => now()->addYear()->toDateString(),
        'price' => '99.00',
        'billing_frequency' => 'annual',
        'included_hours' => '9.00',
        'materials_cap' => '0.00',
        'auto_renew' => false,
        'notes' => 'Should not stick',
    ])->assertSessionHasErrors('status');

    $fresh = ServiceAgreement::query()->findOrFail($agreement->id);
    expect($fresh->notes)->toBe('Original note')
        ->and($fresh->status)->toBe(AgreementStatus::Active);
});

it('invites, resends, revokes, and disables a user without deleting the row', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $this->actingAs($admin)->post('/app/users/invitations', [
        'email' => 'new.tech@harbor.test',
        'role' => 'technician',
    ])->assertRedirect();
    $invitation = Invitation::query()->where('email', 'new.tech@harbor.test')->firstOrFail();
    $hash = $invitation->token_hash;
    $this->actingAs($admin)->post('/app/invitations/'.$invitation->ulid.'/resend')->assertRedirect();
    expect($invitation->fresh()?->token_hash)->not->toBe($hash);
    $this->actingAs($admin)->delete('/app/invitations/'.$invitation->ulid)->assertRedirect();
    expect($invitation->fresh()?->revoked_at)->not->toBeNull();

    $member = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($member, RoleName::Dispatcher);
    $this->actingAs($admin)->put('/app/users/'.$member->ulid, [
        'role' => 'technician',
        'status' => 'disabled',
    ])->assertRedirect();
    $member->refresh();
    expect($member->status)->toBe(UserStatus::Disabled);
    $this->actingAs($admin)->put('/app/users/'.$member->ulid, [
        'role' => 'dispatcher',
        'status' => 'active',
    ])->assertRedirect();
    expect($member->fresh()?->status)->toBe(UserStatus::Active);
    $deleteUser = $this->actingAs($admin)->delete('/app/users/'.$member->ulid);
    expect($deleteUser->exception)->toBeInstanceOf(MethodNotAllowedHttpException::class)
        ->and(User::query()->whereKey($member->id)->exists())->toBeTrue();
});

it('deactivates a catalog row and does not delete it', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $type = EquipmentType::query()->firstOrFail();
    $this->actingAs($admin)->put('/app/settings/equipment-types/'.$type->ulid, [
        'name' => $type->name,
        'slug' => $type->slug,
        'default_life_years' => $type->default_life_years,
        'failure_threshold_count' => $type->failure_threshold_count,
        'failure_window_months' => $type->failure_window_months,
        'is_active' => false,
    ])->assertRedirect();
    expect($type->fresh()?->is_active)->toBeFalse();
    $deleteType = $this->actingAs($admin)->delete('/app/settings/equipment-types/'.$type->ulid);
    expect($deleteType->exception)->toBeInstanceOf(MethodNotAllowedHttpException::class)
        ->and(EquipmentType::query()->whereKey($type->id)->exists())->toBeTrue();
});
