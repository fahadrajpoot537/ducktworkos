<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\ServiceInvoiceStatus;
use App\Enums\TimeOffType;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\Location;
use App\Models\Technician;
use App\Models\TechnicianTimeOff;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderFile;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderMaterialEntry;
use App\Models\WorkOrderNote;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderStatusEvent;
use App\Models\WorkOrderType;
use App\Services\Operations\CommercialDocuments;
use App\Services\Operations\WorkOrderFactory;
use App\Services\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('filters, searches, sorts, and pages the work order list on the server', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create(['name' => 'North Cooling']);
    $otherCustomer = Customer::factory()->create(['name' => 'South Heat']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $otherLocation = Location::factory()->create(['customer_id' => $otherCustomer->id]);
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'high')->firstOrFail();
    $normal = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'user_id' => $admin->id,
        'first_name' => 'Ada',
        'last_name' => 'Field',
        'status' => 'active',
    ]);
    $factory = app(WorkOrderFactory::class);

    $first = $factory->create($company, $customer, $location, null, [], $type, $priority, 'Alpha coil', null, CarbonImmutable::parse('2026-06-01 09:00'), CarbonImmutable::parse('2026-06-01 11:00'), $admin);
    $factory->create($company, $otherCustomer, $otherLocation, null, [], $type, $normal, 'Zulu belt', null, CarbonImmutable::parse('2026-07-01 09:00'), CarbonImmutable::parse('2026-07-01 11:00'), $admin);
    $first->technicians()->sync([$tech->id => ['company_id' => $company->id, 'is_primary' => true]]);

    for ($index = 0; $index < 24; $index++) {
        $factory->create($company, $customer, $location, null, [], $type, $normal, 'Extra '.$index, null, null, null, $admin);
    }

    $this->actingAs($admin)
        ->get('/app/work-orders?search=Alpha&status=pending&customer='.$customer->ulid.'&priority='.$priority->ulid.'&type='.$type->ulid.'&technician='.$tech->ulid.'&date_from=2026-06-01&date_to=2026-06-01&sort=title&direction=asc')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/WorkOrders/Index')
            ->has('orders.data', 1)
            ->where('orders.data.0.title', 'Alpha coil')
            ->where('orders.per_page', 25)
            ->where('filters.search', 'Alpha')
            ->where('filters.sort', 'title'));

    $this->actingAs($admin)
        ->get('/app/work-orders?sort=title&direction=asc')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('orders.data', 25)
            ->where('orders.last_page', 2)
            ->where('orders.data.0.title', 'Alpha coil'));
});

it('renders create and edit forms with company selects and ignores another company location', function () {
    [$admin, $company] = workspace();
    [$otherAdmin, $otherCompany] = workspace('Dispatch Mechanical');
    app(TenantContext::class)->set($company->id);
    $dispatcher = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($dispatcher, RoleName::Dispatcher);
    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);
    $accountant = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($accountant, RoleName::Accountant);
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id, 'manufacturer' => 'Carrier', 'model' => '48TC']);
    app(TenantContext::class)->set($otherCompany->id);
    $foreign = Location::factory()->create();
    app(TenantContext::class)->set($company->id);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();

    $this->actingAs($dispatcher)
        ->get('/app/work-orders/create?customer='.$customer->ulid.'&equipment='.$equipment->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/WorkOrders/Form')
            ->has('types', WorkOrderType::query()->where('is_active', true)->count())
            ->has('priorities', WorkOrderPriority::query()->where('is_active', true)->count())
            ->has('customers')
            ->where('customer', $customer->ulid)
            ->where('location', $location->ulid)
            ->where('selected_equipment', $equipment->ulid)
            ->where('order', null));

    $this->flushSession();
    $this->actingAs($dispatcher)
        ->get('/app/work-orders/create?location='.$foreign->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('location', '')->where('customer', ''));

    $this->flushSession();
    $this->actingAs($technician)->get('/app/work-orders/create')->assertForbidden();
    $this->flushSession();
    $this->actingAs($accountant)->get('/app/work-orders/create')->assertForbidden();

    $this->flushSession();
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Editable job',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Editable job')->firstOrFail();

    $this->actingAs($admin)
        ->get('/app/work-orders/'.$order->ulid.'/edit')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/WorkOrders/Form')
            ->where('order.ulid', $order->ulid)
            ->where('order.title', 'Editable job'));

    expect($otherAdmin->exists)->toBeTrue();
});

it('rejects an equipment move that is not at the location and leaves the job unchanged', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $elsewhere = Location::factory()->create(['customer_id' => $customer->id]);
    $unit = Equipment::factory()->create(['location_id' => $elsewhere->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Stay put',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Stay put')->firstOrFail();

    $this->actingAs($admin)->put('/app/work-orders/'.$order->ulid, [
        'title' => 'Moved',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'equipment_ulid' => $unit->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertSessionHasErrors('equipment');

    app(TenantContext::class)->set($company->id);
    $order->refresh();

    expect($order->title)->toBe('Stay put')
        ->and($order->equipment_id)->toBeNull();
});

it('follows the job state machine and writes equipment history once', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'first_name' => 'Sam',
        'last_name' => 'Tech',
        'status' => 'active',
    ]);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Install coil',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'equipment_ulid' => $equipment->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Install coil')->firstOrFail();
    $done = [
        'completion_summary' => 'Coil installed.',
        'failure_found' => false,
        'recommended_next_action' => 'close',
    ];

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertSessionHasErrors('status');
    app(TenantContext::class)->set($company->id);
    $order->refresh();
    expect($order->status->value)->toBe('pending')
        ->and(WorkOrderStatusEvent::query()->where('work_order_id', $order->id)->count())->toBe(0);

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', [
        'technician_ulid' => $tech->ulid,
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/hold', [
        'reason' => 'Waiting on the coil',
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/complete', $done)->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/complete', $done)->assertSessionHasErrors('status');

    app(TenantContext::class)->set($company->id);
    $order->refresh();

    expect($order->status->value)->toBe('completed')
        ->and(EquipmentServiceEvent::query()->where('equipment_id', $equipment->id)->where('source_type', 'work_order')->count())->toBe(1)
        ->and(WorkOrderStatusEvent::query()->where('work_order_id', $order->id)->where('to_status', 'completed')->count())->toBe(1);

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/cancel', [
        'reason' => 'Too late',
    ])->assertSessionHasErrors('status');
    app(TenantContext::class)->set($company->id);
    $order->refresh();
    expect($order->status->value)->toBe('completed')
        ->and($order->cancel_reason)->toBeNull();

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/reopen', [
        'reason' => 'Callback found',
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/cancel', [
        'reason' => 'Customer postponed',
    ])->assertRedirect();
    app(TenantContext::class)->set($company->id);
    $order->refresh();

    expect($order->status->value)->toBe('canceled')
        ->and($order->cancel_reason)->toBe('Customer postponed')
        ->and(EquipmentServiceEvent::query()->where('equipment_id', $equipment->id)->where('source_type', 'work_order')->count())->toBe(1);
});

it('blocks completion until required checklist photos and signatures are saved', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'maintenance')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'first_name' => 'Riley',
        'last_name' => 'Tech',
        'status' => 'active',
    ]);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'PM visit',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'PM visit')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', ['technician_ulid' => $tech->ulid])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/complete', [
        'completion_summary' => 'Not ready',
        'failure_found' => false,
        'recommended_next_action' => 'close',
    ])->assertSessionHasErrors('checklist');

    $message = session('errors')?->get('checklist')[0] ?? '';
    expect($message)->toContain('Finish the required checklist items')
        ->and($message)->not->toContain('SQLSTATE');

    app(TenantContext::class)->set($company->id);
    $order->refresh();
    expect($order->status->value)->not->toBe('completed');

    app(TenantContext::class)->set($company->id);
    $items = WorkOrderChecklistItem::query()
        ->whereIn('work_order_checklist_id', $order->checklists()->select('id'))
        ->where('is_required', true)
        ->get();

    foreach ($items as $item) {
        if ($item->item_type === 'check') {
            $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/checklist/'.$item->ulid, [
                'value_check' => true,
            ])->assertRedirect();
        }

        if ($item->item_type === 'number') {
            $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/checklist/'.$item->ulid, [
                'value_number' => '72.5',
            ])->assertRedirect();
        }

        if ($item->item_type === 'text') {
            $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/checklist/'.$item->ulid, [
                'value_text' => 'Clear',
            ])->assertRedirect();
        }

        if ($item->item_type === 'photo_required') {
            $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/files', [
                'kind' => 'photo',
                'checklist_item_ulid' => $item->ulid,
                'file' => UploadedFile::fake()->createWithContent('nameplate.jpg', workOrderJpeg()),
            ])->assertRedirect();
        }

        if ($item->item_type === 'signature_required') {
            $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/signature', [
                'signer_name' => 'Pat Customer',
                'checklist_item_ulid' => $item->ulid,
                'file' => UploadedFile::fake()->createWithContent('signature.png', workOrderPng()),
            ])->assertRedirect();
        }
    }

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/complete', [
        'completion_summary' => 'Filters checked.',
        'failure_found' => false,
        'recommended_next_action' => 'close',
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/complete', [
        'completion_summary' => 'Again',
        'failure_found' => false,
        'recommended_next_action' => 'close',
    ])->assertSessionHasErrors('status');

    app(TenantContext::class)->set($company->id);
    $order->refresh();
    $signed = WorkOrderChecklistItem::query()->where('item_type', 'signature_required')->where('signer_name', 'Pat Customer')->count();

    expect($order->status->value)->toBe('completed')
        ->and($signed)->toBe(1)
        ->and(WorkOrderStatusEvent::query()->where('work_order_id', $order->id)->where('to_status', 'completed')->count())->toBe(1);
});

it('snapshots labor and material prices and requires an adjustment after an invoice is issued', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'user_id' => $admin->id,
        'first_name' => 'Jordan',
        'last_name' => 'Tech',
        'status' => 'active',
    ]);
    $other = Technician::query()->create([
        'first_name' => 'Casey',
        'last_name' => 'Other',
        'status' => 'active',
    ]);
    $technicianUser = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technicianUser, RoleName::Technician);
    $own = Technician::query()->create([
        'user_id' => $technicianUser->id,
        'first_name' => 'Own',
        'last_name' => 'Tech',
        'status' => 'active',
    ]);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Billable install',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Billable install')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', ['technician_ulid' => $own->ulid])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();

    $this->flushSession();
    $this->actingAs($technicianUser)->post('/app/work-orders/'.$order->ulid.'/labor', [
        'technician_ulid' => $other->ulid,
        'minutes' => 30,
        'billable' => true,
    ])->assertSessionHasErrors('technician_ulid');

    $this->actingAs($technicianUser)->post('/app/work-orders/'.$order->ulid.'/labor', [
        'technician_ulid' => $own->ulid,
        'minutes' => 45,
        'billable' => true,
        'description' => 'Coil time',
    ])->assertRedirect();
    $this->flushSession();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/materials', [
        'description' => 'Filter',
        'quantity' => '2',
        'unit_cost_cents' => 500,
        'unit_price_cents' => 800,
        'billable' => true,
        'taxable' => false,
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/notes', [
        'body' => 'Customer asked for a copy.',
        'visibility' => 'customer',
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/notes', [
        'body' => 'Internal follow-up.',
        'visibility' => 'internal',
    ])->assertRedirect();

    app(TenantContext::class)->set($company->id);
    $labor = WorkOrderLaborEntry::query()->where('work_order_id', $order->id)->firstOrFail();
    $material = WorkOrderMaterialEntry::query()->where('work_order_id', $order->id)->firstOrFail();

    expect($labor->hourly_rate_cents)->toBe(9500)
        ->and($labor->minutes)->toBe(45)
        ->and($material->unit_cost_cents)->toBe(500)
        ->and($material->unit_price_cents)->toBe(800)
        ->and(WorkOrderNote::query()->where('work_order_id', $order->id)->count())->toBe(2);

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/complete', [
        'completion_summary' => 'Installed.',
        'failure_found' => false,
        'recommended_next_action' => 'close',
    ])->assertRedirect();
    $order->refresh();
    $invoice = app(CommercialDocuments::class)->invoiceWorkOrder($order);
    $invoice->setAttribute('status', ServiceInvoiceStatus::Sent);
    $invoice->save();

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/labor', [
        'technician_ulid' => $tech->ulid,
        'minutes' => 15,
        'billable' => true,
    ])->assertSessionHasErrors('entry');
    expect(WorkOrderLaborEntry::query()->where('work_order_id', $order->id)->count())->toBe(1);

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/labor', [
        'technician_ulid' => $tech->ulid,
        'minutes' => 15,
        'billable' => false,
        'adjustment_ulid' => $labor->ulid,
    ])->assertRedirect();
    expect(WorkOrderLaborEntry::query()->where('work_order_id', $order->id)->count())->toBe(2);
});

it('blocks assignment during time off when the company policy says block', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    app(SettingsResolver::class)->putCompany($company, 'work_orders.availability_policy', 'block');
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'first_name' => 'Off',
        'last_name' => 'Duty',
        'status' => 'active',
    ]);
    TechnicianTimeOff::query()->create([
        'technician_id' => $tech->id,
        'type' => TimeOffType::Vacation,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addDay(),
    ]);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Blocked visit',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Blocked visit')->firstOrFail();

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', [
        'technician_ulid' => $tech->ulid,
        'scheduled_start_at' => now()->addHour()->format('Y-m-d\TH:i'),
        'scheduled_end_at' => now()->addHours(3)->format('Y-m-d\TH:i'),
    ])->assertSessionHasErrors('technician');

    app(TenantContext::class)->set($company->id);
    $order->refresh();
    expect($order->status->value)->toBe('pending')
        ->and($order->technicians()->count())->toBe(0);
});

it('warns and still assigns when the availability policy is warn', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'first_name' => 'Away',
        'last_name' => 'Day',
        'status' => 'active',
    ]);
    TechnicianTimeOff::query()->create([
        'technician_id' => $tech->id,
        'type' => TimeOffType::Vacation,
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addDay(),
    ]);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Warned visit',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Warned visit')->firstOrFail();

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', [
        'technician_ulid' => $tech->ulid,
        'scheduled_start_at' => now()->addHour()->format('Y-m-d\TH:i'),
        'scheduled_end_at' => now()->addHours(3)->format('Y-m-d\TH:i'),
    ])->assertRedirect()->assertSessionHas('success');

    expect(session('success'))->toContain('time off');
    app(TenantContext::class)->set($company->id);
    $order->refresh();
    expect($order->status->value)->toBe('assigned');
});

it('limits each role to its work order actions', function () {
    [$admin, $company] = workspace();
    $dispatcher = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($dispatcher, RoleName::Dispatcher);
    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);
    $accountant = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($accountant, RoleName::Accountant);
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'user_id' => $technician->id,
        'first_name' => 'Field',
        'last_name' => 'Tech',
        'status' => 'active',
    ]);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Role job',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Role job')->firstOrFail();

    $this->flushSession();
    $this->actingAs($accountant)->get('/app/work-orders')->assertOk();
    $this->actingAs($accountant)->get('/app/work-orders/'.$order->ulid)->assertOk();
    $this->actingAs($accountant)->get('/app/work-orders/create')->assertForbidden();

    $this->flushSession();
    $this->actingAs($technician)->get('/app/work-orders/'.$order->ulid)->assertForbidden();
    $this->actingAs($technician)->post('/app/work-orders/'.$order->ulid.'/hold', ['reason' => 'No'])->assertForbidden();
    $this->actingAs($technician)->post('/app/work-orders/'.$order->ulid.'/cancel', ['reason' => 'No'])->assertForbidden();

    $this->flushSession();
    $this->actingAs($dispatcher)->get('/app/work-orders/create')->assertOk();
    $this->actingAs($dispatcher)->post('/app/work-orders/'.$order->ulid.'/assign', [
        'technician_ulid' => $tech->ulid,
    ])->assertRedirect();
    $this->actingAs($dispatcher)->post('/app/work-orders/'.$order->ulid.'/cancel', [
        'reason' => 'Dispatcher cannot cancel',
    ])->assertForbidden();

    $this->flushSession();
    $this->actingAs($technician)->get('/app/work-orders/'.$order->ulid)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('App/WorkOrders/Show')
            ->where('abilities.start', true)
            ->where('abilities.cancel', false)
            ->where('abilities.complete', true));
    $this->actingAs($technician)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();
    $this->actingAs($technician)->post('/app/work-orders/'.$order->ulid.'/complete', [
        'completion_summary' => 'Done in the field.',
        'failure_found' => false,
        'recommended_next_action' => 'close',
    ])->assertRedirect();
    $this->actingAs($technician)->post('/app/work-orders/'.$order->ulid.'/return')->assertForbidden();
    $this->actingAs($technician)->post('/app/work-orders/'.$order->ulid.'/close')->assertRedirect()->assertSessionHas('success', 'This job stays closed.');

    app(TenantContext::class)->set($company->id);
    expect($order->fresh()?->status->value)->toBe('completed');
});

it('returns not found for every work order endpoint outside the company', function () {
    [$admin, $company] = workspace();
    [$other] = workspace('Outside Mechanical');
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'maintenance')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'first_name' => 'In',
        'last_name' => 'House',
        'status' => 'active',
    ]);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Private job',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Private job')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', ['technician_ulid' => $tech->ulid])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();
    $item = WorkOrderChecklistItem::query()->where('label', 'Filters and belts')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/files', [
        'kind' => 'photo',
        'file' => UploadedFile::fake()->createWithContent('site.jpg', workOrderJpeg()),
    ])->assertRedirect();
    $file = WorkOrderFile::query()->where('work_order_id', $order->id)->firstOrFail();
    $second = app(WorkOrderFactory::class)->create(
        $company,
        $customer,
        $location,
        null,
        [],
        $type,
        $priority,
        'Second job',
        null,
        null,
        null,
        $admin,
    );
    $foreignItem = WorkOrderChecklistItem::query()
        ->whereIn('work_order_checklist_id', $second->checklists()->select('id'))
        ->firstOrFail();

    $this->actingAs($admin)
        ->post('/app/work-orders/'.$order->ulid.'/checklist/'.$foreignItem->ulid, ['value_check' => true])
        ->assertNotFound();

    $this->flushSession();
    app(TenantContext::class)->set($other->id);
    $payload = [
        'title' => 'Stolen',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ];
    $calls = [
        ['get', '/app/work-orders/'.$order->ulid, []],
        ['get', '/app/work-orders/'.$order->ulid.'/edit', []],
        ['put', '/app/work-orders/'.$order->ulid, $payload],
        ['post', '/app/work-orders/'.$order->ulid.'/assign', ['technician_ulid' => $tech->ulid]],
        ['post', '/app/work-orders/'.$order->ulid.'/start', []],
        ['post', '/app/work-orders/'.$order->ulid.'/hold', ['reason' => 'No']],
        ['post', '/app/work-orders/'.$order->ulid.'/cancel', ['reason' => 'No']],
        ['post', '/app/work-orders/'.$order->ulid.'/reopen', ['reason' => 'No']],
        ['post', '/app/work-orders/'.$order->ulid.'/complete', ['completion_summary' => 'No', 'failure_found' => false, 'recommended_next_action' => 'close']],
        ['post', '/app/work-orders/'.$order->ulid.'/notes', ['body' => 'No', 'visibility' => 'internal']],
        ['post', '/app/work-orders/'.$order->ulid.'/checklist/'.$item->ulid, ['value_check' => true]],
        ['post', '/app/work-orders/'.$order->ulid.'/labor', ['technician_ulid' => $tech->ulid, 'minutes' => 10, 'billable' => true]],
        ['post', '/app/work-orders/'.$order->ulid.'/materials', ['description' => 'No', 'quantity' => '1', 'unit_cost_cents' => 1, 'billable' => true, 'taxable' => false]],
        ['post', '/app/work-orders/'.$order->ulid.'/files', ['kind' => 'document', 'file' => UploadedFile::fake()->create('note.pdf', 10, 'application/pdf')]],
        ['get', '/app/work-orders/'.$order->ulid.'/files/'.$file->ulid, []],
        ['post', '/app/work-orders/'.$order->ulid.'/signature', ['signer_name' => 'No', 'file' => UploadedFile::fake()->createWithContent('signature.png', workOrderPng())]],
        ['post', '/app/work-orders/'.$order->ulid.'/return', []],
        ['post', '/app/work-orders/'.$order->ulid.'/close', []],
    ];

    foreach ($calls as [$method, $url, $body]) {
        $this->actingAs($other)->{$method}($url, $body)->assertNotFound();
    }

    app(TenantContext::class)->set($company->id);
    expect($order->fresh()?->status->value)->toBe('in_progress');
});

it('schedules one return visit and turns a failed write into a friendly flash', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'first_name' => 'Return',
        'last_name' => 'Tech',
        'status' => 'active',
    ]);
    $this->actingAs($admin)->post('/app/work-orders', [
        'title' => 'Needs a return',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'type_ulid' => $type->ulid,
        'priority_ulid' => $priority->ulid,
    ])->assertRedirect();
    $order = WorkOrder::query()->where('title', 'Needs a return')->firstOrFail();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/return')->assertSessionHasErrors('status');
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/assign', ['technician_ulid' => $tech->ulid])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/start')->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/complete', [
        'completion_summary' => 'Need another visit.',
        'failure_found' => false,
        'recommended_next_action' => 'schedule_return',
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/return')->assertRedirect();
    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/return')->assertRedirect();

    app(TenantContext::class)->set($company->id);
    expect(WorkOrder::query()->where('source_id', $order->id)->count())->toBe(1);

    Route::middleware(['web', 'auth', 'verified', 'active', 'tenant'])->post('/app/_work-order-boom', function (): void {
        throw new RuntimeException('SQLSTATE[HY000] select * from work_orders');
    });
    $logged = null;
    Log::listen(function ($message) use (&$logged): void {
        $logged = $message;
    });

    $this->actingAs($admin)->post('/app/_work-order-boom')->assertRedirect()->assertSessionHas('error');
    expect(session('error'))->toBe('We could not save your changes. Nothing was saved.')
        ->and(session('error'))->not->toContain('SQLSTATE')
        ->and(session('error_reference'))->toStartWith('ERR-')
        ->and($logged?->context['reference'] ?? null)->toBe(session('error_reference'));
});

it('loads the work order list and show page in a stable number of queries', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $order = app(WorkOrderFactory::class)->create($company, $customer, $location, null, [], $type, $priority, 'Counted', null, null, null, $admin);

    assertQueryCount(23, fn () => $this->actingAs($admin)->get('/app/work-orders')->assertOk());
    // Settings reads for the photo and signature limits, plus the linked project.
    assertQueryCount(28, fn () => $this->actingAs($admin)->get('/app/work-orders/'.$order->ulid)->assertOk());
});

function workOrderJpeg(): string
{
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagejpeg($image);
    $bytes = ob_get_clean();
    imagedestroy($image);

    return is_string($bytes) ? $bytes : '';
}

function workOrderPng(): string
{
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagepng($image);
    $bytes = ob_get_clean();
    imagedestroy($image);

    return is_string($bytes) ? $bytes : '';
}
