<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\ServiceInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentType;
use App\Models\Location;
use App\Models\Quote;
use App\Models\ServiceInvoice;
use App\Models\ServicePayment;
use App\Models\Skill;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Billing\SubscriptionStateMachine;
use App\Services\Operations\AgreementWorkflow;
use App\Services\Operations\ProjectWorkflow;
use App\Services\Operations\WorkOrderFactory;
use App\Support\Authorization\PermissionRegistry;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('opens each company page for the role that may use it', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $users = [
        'admin' => $admin,
        'dispatcher' => User::factory()->forCompany($company)->create(),
        'technician' => User::factory()->forCompany($company)->create(),
        'accountant' => User::factory()->forCompany($company)->create(),
    ];
    $provision = app(ProvisionCompany::class);
    $provision->assign($users['dispatcher'], RoleName::Dispatcher);
    $provision->assign($users['technician'], RoleName::Technician);
    $provision->assign($users['accountant'], RoleName::Accountant);
    $customer = Customer::factory()->create(['name' => 'Coverage Co']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $invoice = new ServiceInvoice;
    $invoice->forceFill([
        'number' => 'INV-COV',
        'invoice_type' => 'service',
        'status' => ServiceInvoiceStatus::Draft,
        'subtotal_cents' => 1000,
        'tax_cents' => 0,
        'total_cents' => 1000,
        'amount_paid_cents' => 0,
        'currency' => 'USD',
        'customer_id' => $customer->id,
    ])->save();

    $pages = [
        ['/app/invoices/'.$invoice->ulid, 'service-invoices.view'],
        ['/app/customers/create', 'customers.create'],
        ['/app/equipment/create', 'equipment.create'],
        ['/app/work-orders/create', 'work-orders.create'],
        ['/app/quotes/create', 'quotes.create'],
        ['/app/agreements/create', 'agreements.create'],
        ['/app/projects/create', 'projects.create'],
        ['/app/scan', 'equipment.view'],
        ['/app/equipment/labels', 'equipment.view'],
        ['/app/my-day', 'work-orders.view'],
        ['/app/notifications', 'audit.view'],
        ['/app/reports/jobs-losing-money', 'profitability.view'],
        ['/app/settings/billing', 'subscription.view'],
    ];

    foreach ($users as $role => $user) {
        $this->flushSession();
        $permissions = $role === 'admin' ? PermissionRegistry::all() : PermissionRegistry::forRole(RoleName::from($role));

        foreach ($pages as [$path, $permission]) {
            $response = $this->actingAs($user)->get($path);
            $allowed = in_array($permission, $permissions, true);

            if ($allowed) {
                expect($response->status())->toBe(200, $role.' '.$path);

                continue;
            }

            $response->assertForbidden();
            $response->assertInertia(fn (Assert $page) => $page
                ->component('Errors/Show')
                ->where('status', 403)
                ->where('message', 'Your account does not have access to this part of Ductworkos.'));
        }
    }

    auth()->logout();
    $this->flushSession();
    $this->get('/login')->assertOk();
    $this->get('/register')->assertOk();
    $this->get('/forgot-password')->assertOk();
    $this->get('/admin/login')->assertOk();
});

it('renders create forms with the company choices for roles that may use them', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $dispatcher = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($dispatcher, RoleName::Dispatcher);
    $customer = Customer::factory()->create(['name' => 'Form Co']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    Equipment::factory()->create(['location_id' => $location->id]);

    foreach ([$admin, $dispatcher] as $user) {
        $this->flushSession();
        $this->actingAs($user)->get('/app/equipment/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Equipment/Form')
                ->has('locations', 1)
                ->has('types')
                ->has('refrigerants'));
        $this->actingAs($user)->get('/app/work-orders/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/WorkOrders/Form')
                ->has('customers', 1)
                ->has('types')
                ->has('priorities'));
        $this->actingAs($user)->get('/app/quotes/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Quotes/Form')
                ->has('customers', 1)
                ->has('locations', 1));
        $this->actingAs($user)->get('/app/agreements/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Agreements/Create')
                ->has('customers', 1));
        $this->actingAs($user)->get('/app/projects/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('App/Projects/Create')
                ->has('customers', 1)
                ->has('locations', 1));
    }
});

it('saves a valid customer, rejects a blank name, and hides the row from another company', function () {
    [$admin, $company] = workspace();
    [$other] = workspace('Other Coverage');
    app(TenantContext::class)->set($company->id);
    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);
    $before = Customer::query()->count();

    $this->actingAs($technician)->post('/app/customers', [
        'type' => 'commercial',
        'name' => 'Should not save',
    ])->assertForbidden();
    expect(Customer::query()->count())->toBe($before);

    $this->flushSession();
    $this->actingAs($admin)->post('/app/customers', [
        'type' => 'commercial',
        'name' => '',
    ])->assertSessionHasErrors('name');
    expect(Customer::query()->count())->toBe($before);

    $this->actingAs($admin)->post('/app/customers', [
        'type' => 'commercial',
        'name' => 'Saved Co',
        'email' => 'not-an-email',
    ])->assertSessionHasErrors('email');
    expect(Customer::query()->count())->toBe($before);

    $this->actingAs($admin)->post('/app/customers', [
        'type' => 'commercial',
        'name' => 'Saved Co',
    ])->assertRedirect();
    $saved = Customer::query()->where('name', 'Saved Co')->firstOrFail();
    expect(Customer::query()->count())->toBe($before + 1);

    $this->flushSession();
    app(TenantContext::class)->forget();
    $this->actingAs($other)->get('/app/customers/'.$saved->ulid)->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Errors/Show')
            ->where('message', 'The link may be out of date, or the record is not in this company.')
            ->where('auth.user.email', $other->email)
            ->has('branding.primary')
            ->has('flash'));
});

it('turns an unexpected save error into a reference and leaves no new row', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $before = Customer::query()->count();
    Route::middleware(['web', 'auth', 'verified', 'active', 'tenant'])->post('/app/_coverage-boom', function (): void {
        throw new RuntimeException('SQLSTATE[HY000] insert into customers');
    });
    $logged = null;
    Log::listen(function ($message) use (&$logged): void {
        $logged = $message;
    });

    $this->actingAs($admin)->post('/app/_coverage-boom')->assertRedirect()->assertSessionHas('error');

    expect(session('error'))->toBe('We could not save your changes. Nothing was saved.')
        ->and(session('error'))->not->toContain('SQLSTATE')
        ->and(session('error_reference'))->toStartWith('ERR-')
        ->and($logged?->context['reference'] ?? null)->toBe(session('error_reference'))
        ->and(Customer::query()->count())->toBe($before);
});

it('saves a location, a skill, and an equipment type, and refuses the same writes to a technician', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $technician = User::factory()->forCompany($company)->create();
    app(ProvisionCompany::class)->assign($technician, RoleName::Technician);
    $customer = Customer::factory()->create();
    $locations = Location::query()->count();
    $skills = Skill::query()->count();
    $types = EquipmentType::query()->count();

    $this->actingAs($technician)->post('/app/customers/'.$customer->ulid.'/locations', [
        'label' => 'Roof',
    ])->assertForbidden();
    $this->actingAs($technician)->post('/app/skills', ['name' => 'Brazing'])->assertForbidden();
    $this->actingAs($technician)->post('/app/settings/equipment-types', [
        'name' => 'Rooftop',
        'slug' => 'rooftop-unit',
        'failure_threshold_count' => 3,
        'failure_window_months' => 12,
    ])->assertForbidden();
    expect(Location::query()->count())->toBe($locations)
        ->and(Skill::query()->count())->toBe($skills)
        ->and(EquipmentType::query()->count())->toBe($types);

    $this->flushSession();
    $this->actingAs($admin)->post('/app/customers/'.$customer->ulid.'/locations', [
        'label' => '',
    ])->assertSessionHasErrors('label');
    $this->actingAs($admin)->post('/app/skills', ['name' => ''])->assertSessionHasErrors('name');
    $this->actingAs($admin)->post('/app/settings/equipment-types', [
        'name' => '',
        'slug' => '',
    ])->assertSessionHasErrors(['name', 'slug']);
    expect(Location::query()->count())->toBe($locations);

    $this->actingAs($admin)->post('/app/customers/'.$customer->ulid.'/locations', [
        'label' => 'Roof',
    ])->assertRedirect();
    $this->actingAs($admin)->post('/app/skills', ['name' => 'Brazing'])->assertRedirect();
    $this->actingAs($admin)->post('/app/settings/equipment-types', [
        'name' => 'Rooftop',
        'slug' => 'rooftop-unit',
        'failure_threshold_count' => 3,
        'failure_window_months' => 12,
        'is_active' => true,
    ])->assertRedirect();
    expect(Location::query()->where('label', 'Roof')->count())->toBe(1)
        ->and(Skill::query()->where('name', 'Brazing')->count())->toBe(1)
        ->and(EquipmentType::query()->where('slug', 'rooftop-unit')->count())->toBe(1);
});

it('locks every new invoice and quote route when the subscription is suspended', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create(['email' => 'locked@harbor.test']);
    $quote = new Quote;
    $quote->forceFill([
        'number' => 'Q-LOCK',
        'status' => 'draft',
        'subtotal_cents' => 1000,
        'tax_cents' => 0,
        'total_cents' => 1000,
        'currency' => 'USD',
        'customer_id' => $customer->id,
    ])->save();
    $invoice = new ServiceInvoice;
    $invoice->forceFill([
        'number' => 'INV-LOCK',
        'invoice_type' => 'service',
        'status' => ServiceInvoiceStatus::Sent,
        'subtotal_cents' => 1000,
        'tax_cents' => 0,
        'total_cents' => 1000,
        'amount_paid_cents' => 1000,
        'currency' => 'USD',
        'customer_id' => $customer->id,
    ])->save();
    $payment = new ServicePayment([
        'amount_cents' => 1000,
        'method' => 'cash',
    ]);
    $payment->setAttribute('service_invoice_id', $invoice->id);
    $payment->save();
    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');

    $paths = [
        ['get', '/app/invoices/'.$invoice->ulid],
        ['post', '/app/invoices/'.$invoice->ulid.'/discard'],
        ['post', '/app/invoices/'.$invoice->ulid.'/duplicate'],
        ['post', '/app/invoices/'.$invoice->ulid.'/payments/'.$payment->ulid.'/reverse'],
        ['post', '/app/quotes/'.$quote->ulid.'/duplicate'],
        ['get', '/app/quotes/'.$quote->ulid],
        ['get', '/app/projects'],
        ['get', '/app/agreements'],
        ['get', '/app/work-orders'],
        ['get', '/app/customers'],
        ['get', '/app/equipment'],
        ['get', '/app/dispatch'],
        ['get', '/app/my-day'],
        ['get', '/app/notifications'],
        ['get', '/app/reports/jobs-losing-money'],
        ['get', '/app/settings/projects'],
    ];

    foreach ($paths as [$method, $path]) {
        $this->actingAs($admin)->{$method}($path, ['reason' => 'Wrong payment'])
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('App/SubscriptionLocked'));
    }

    $this->actingAs($admin)->get('/app/settings/billing')->assertOk();
});

it('returns not found for invoice and quote copies outside the company', function () {
    [$admin, $company] = workspace();
    [$other] = workspace('Outside Coverage');
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $quote = new Quote;
    $quote->forceFill([
        'number' => 'Q-OUT',
        'status' => 'draft',
        'subtotal_cents' => 100,
        'tax_cents' => 0,
        'total_cents' => 100,
        'currency' => 'USD',
        'customer_id' => $customer->id,
    ])->save();
    $invoice = new ServiceInvoice;
    $invoice->forceFill([
        'number' => 'INV-OUT',
        'invoice_type' => 'service',
        'status' => ServiceInvoiceStatus::Draft,
        'subtotal_cents' => 100,
        'tax_cents' => 0,
        'total_cents' => 100,
        'amount_paid_cents' => 0,
        'currency' => 'USD',
        'customer_id' => $customer->id,
    ])->save();
    $payment = new ServicePayment(['amount_cents' => 100, 'method' => 'cash']);
    $payment->setAttribute('service_invoice_id', $invoice->id);
    $payment->save();

    $this->flushSession();
    app(TenantContext::class)->forget();
    $this->actingAs($other)->get('/app/invoices/'.$invoice->ulid)->assertNotFound();
    $this->actingAs($other)->post('/app/invoices/'.$invoice->ulid.'/discard')->assertNotFound();
    $this->actingAs($other)->post('/app/invoices/'.$invoice->ulid.'/duplicate')->assertNotFound();
    $this->actingAs($other)->post('/app/invoices/'.$invoice->ulid.'/payments/'.$payment->ulid.'/reverse', [
        'reason' => 'Wrong company',
    ])->assertNotFound();
    $this->actingAs($other)->post('/app/quotes/'.$quote->ulid.'/duplicate')->assertNotFound();
    app(TenantContext::class)->set($company->id);
    expect(ServiceInvoice::query()->count())->toBe(1)
        ->and(Quote::query()->count())->toBe(1);
});

it('keeps list and show query counts flat', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create(['name' => 'Counted Co']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create(['first_name' => 'Count', 'last_name' => 'Tech', 'status' => 'active']);
    $job = app(WorkOrderFactory::class)->create($company, $customer, $location, $equipment, [], $type, $priority, 'Counted job', null, CarbonImmutable::parse('2026-12-15 09:00'), CarbonImmutable::parse('2026-12-15 11:00'), $admin);
    $job->technicians()->sync([$tech->id => ['company_id' => $company->id, 'is_primary' => true]]);
    $project = app(ProjectWorkflow::class)->createManual($company, $customer, $location, 'Counted project', null, null, null, $admin);
    $agreement = app(AgreementWorkflow::class)->create($company, $customer, now()->toDateString(), now()->addYear()->toDateString(), 1000, 'annual', '1.00', 0, null, null, null, false, [[
        'equipment' => $equipment,
        'cadence' => 'annual',
        'interval_months' => 12,
    ]], null);
    $this->actingAs($admin)->post('/app/quotes', [
        'mode' => 'standalone',
        'customer_ulid' => $customer->ulid,
        'lines' => [['description' => 'Coil', 'quantity' => '1', 'unit_price_cents' => 1000]],
    ])->assertRedirect();
    $quote = Quote::query()->firstOrFail();
    $invoice = new ServiceInvoice;
    $invoice->forceFill([
        'number' => 'INV-COUNT',
        'invoice_type' => 'service',
        'status' => ServiceInvoiceStatus::Draft,
        'subtotal_cents' => 1000,
        'tax_cents' => 0,
        'total_cents' => 1000,
        'amount_paid_cents' => 0,
        'currency' => 'USD',
        'customer_id' => $customer->id,
    ])->save();

    $pages = [
        '/app/customers' => 10,
        '/app/customers/'.$customer->ulid => 14,
        '/app/locations/'.$location->ulid => 12,
        '/app/equipment' => 15,
        '/app/equipment/'.$equipment->ulid => 18,
        '/app/technicians' => 11,
        '/app/technicians/'.$tech->ulid => 12,
        '/app/users' => 15,
        '/app/roles' => 11,
        '/app/notifications' => 9,
        '/app/my-day' => 12,
        '/app/invoices' => 16,
        '/app/invoices/'.$invoice->ulid => 12,
        '/app/quotes' => 12,
        '/app/quotes/'.$quote->ulid => 15,
        '/app/agreements/renewals' => 12,
        '/app/agreements/health' => 16,
        '/app/reports/jobs-losing-money' => 12,
        '/app/scan' => 8,
        '/app/equipment/labels' => 9,
        '/app/settings/billing' => 17,
        '/app/settings/projects' => 11,
        '/app/projects/'.$project->ulid => 30,
        '/app/agreements/'.$agreement->ulid => 18,
        '/app/work-orders/'.$job->ulid => 31,
    ];

    $measured = [];

    foreach ($pages as $path => $expected) {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get($path)->assertOk();
        $measured[$path] = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($measured[$path])->toBe($expected, $path);
    }

    $second = Customer::factory()->create(['name' => 'Second Co']);
    $secondLocation = Location::factory()->create(['customer_id' => $second->id]);
    Equipment::factory()->create(['location_id' => $secondLocation->id]);
    Technician::query()->create(['first_name' => 'More', 'last_name' => 'Tech', 'status' => 'active']);
    $again = [];

    foreach (['/app/customers', '/app/equipment', '/app/technicians', '/app/invoices', '/app/quotes'] as $path) {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get($path)->assertOk();
        $again[$path] = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($again[$path])->toBe($measured[$path], $path.' grew with a second row');
    }
});
