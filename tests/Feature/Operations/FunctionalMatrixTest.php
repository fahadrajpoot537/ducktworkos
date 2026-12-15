<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\Quote;
use App\Models\ServiceAgreement;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Operations\ProjectWorkflow;
use App\Services\Operations\WorkOrderFactory;
use App\Support\Authorization\PermissionRegistry;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('opens every company page for the role that may use it and refuses the others', function () {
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

    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'user_id' => $users['technician']->id,
        'first_name' => 'Terry',
        'last_name' => 'Tech',
        'status' => 'active',
    ]);
    $factory = app(WorkOrderFactory::class);
    $ownJob = $factory->create($company, $customer, $location, $equipment, [], $type, $priority, 'Own job', null, CarbonImmutable::parse('2026-12-15 09:00'), CarbonImmutable::parse('2026-12-15 11:00'), $admin);
    $ownJob->technicians()->sync([$tech->id => ['company_id' => $company->id, 'is_primary' => true]]);
    $otherJob = $factory->create($company, $customer, $location, null, [], $type, $priority, 'Other job', null, null, null, $admin);
    $project = app(ProjectWorkflow::class)->createManual($company, $customer, $location, 'Boiler', null, null, null, $admin);

    $this->actingAs($admin)->post('/app/quotes', [
        'mode' => 'standalone',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'valid_until' => '2026-12-31',
        'lines' => [['description' => 'Coil', 'quantity' => '1', 'unit_price_cents' => 10000]],
    ])->assertRedirect();
    $quote = Quote::query()->firstOrFail();

    $this->actingAs($admin)->post('/app/agreements', [
        'customer_ulid' => $customer->ulid,
        'equipment' => [$equipment->ulid],
        'cadence' => 'annual',
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
        'price' => '100.00',
        'billing_frequency' => 'annual',
        'included_hours' => '1',
        'materials_cap' => '0.00',
        'auto_renew' => false,
    ])->assertRedirect();
    $agreement = ServiceAgreement::query()->firstOrFail();

    $pages = [
        ['/app', null, 'inertia'],
        ['/app/search?q=ha', null, 'json'],
        ['/app/customers', 'customers.view', 'inertia'],
        ['/app/customers/create', 'customers.create', 'inertia'],
        ['/app/customers/'.$customer->ulid, 'customers.view', 'inertia'],
        ['/app/customers/'.$customer->ulid.'/edit', 'customers.update', 'inertia'],
        ['/app/locations/'.$location->ulid, 'locations.view', 'inertia'],
        ['/app/equipment', 'equipment.view', 'inertia'],
        ['/app/equipment/create', 'equipment.create', 'inertia'],
        ['/app/equipment/labels', 'equipment.view', 'inertia'],
        ['/app/equipment/'.$equipment->ulid, 'equipment.view', 'inertia'],
        ['/app/equipment/'.$equipment->ulid.'/qr', 'equipment.view', 'svg'],
        ['/app/scan', 'equipment.view', 'inertia'],
        ['/app/work-orders', 'work-orders.view', 'inertia'],
        ['/app/work-orders/create', 'work-orders.create', 'inertia'],
        ['/app/work-orders/'.$ownJob->ulid, 'own-job', 'inertia'],
        ['/app/work-orders/'.$otherJob->ulid, 'other-job', 'inertia'],
        ['/app/work-orders/'.$ownJob->ulid.'/edit', 'work-orders.update', 'inertia'],
        ['/app/my-day', 'work-orders.view', 'inertia'],
        ['/app/dispatch', 'dispatch.view', 'inertia'],
        ['/app/quotes', 'quotes.view', 'inertia'],
        ['/app/quotes/create', 'quotes.create', 'inertia'],
        ['/app/quotes/'.$quote->ulid, 'quotes.view', 'inertia'],
        ['/app/invoices', 'service-invoices.view', 'inertia'],
        ['/app/agreements', 'agreements.view', 'inertia'],
        ['/app/agreements/create', 'agreements.create', 'inertia'],
        ['/app/agreements/renewals', 'agreements.view', 'inertia'],
        ['/app/agreements/health', 'agreements.view', 'inertia'],
        ['/app/agreements/'.$agreement->ulid, 'agreements.view', 'inertia'],
        ['/app/agreements/'.$agreement->ulid.'/edit', 'agreements.update', 'inertia'],
        ['/app/projects', 'projects.view', 'inertia'],
        ['/app/projects/create', 'projects.create', 'inertia'],
        ['/app/projects/'.$project->ulid, 'projects.view', 'inertia'],
        ['/app/reports/jobs-losing-money', 'profitability.view', 'inertia'],
        ['/app/notifications', 'audit.view', 'inertia'],
        ['/app/technicians', 'technicians.view', 'inertia'],
        ['/app/technicians/'.$tech->ulid, 'technicians.view', 'inertia'],
        ['/app/users', 'users.manage', 'inertia'],
        ['/app/roles', 'roles.manage', 'inertia'],
        ['/app/settings/profile', 'company.update', 'inertia'],
        ['/app/settings/workspace', 'settings.update', 'inertia'],
        ['/app/settings/billing', 'subscription.view', 'inertia'],
        ['/app/settings/work-orders', 'work-order-types.manage', 'inertia'],
        ['/app/settings/agreements', 'agreement-templates.manage', 'inertia'],
        ['/app/settings/projects', 'settings.update', 'inertia'],
        ['/app/settings/equipment-types', 'equipment-types.manage', 'inertia'],
        ['/app/settings/refrigerants', 'refrigerant-types.manage', 'inertia'],
        ['/app/settings/branding', 'branding.update', 'inertia'],
    ];

    $failures = [];

    foreach ($users as $role => $user) {
        $this->flushSession();
        $permissions = $role === 'admin'
            ? PermissionRegistry::all()
            : PermissionRegistry::forRole(RoleName::from($role));

        foreach ($pages as [$path, $permission, $kind]) {
            $expected = matrixStatus($role, $permission, $permissions);
            $response = $this->actingAs($user)->get($path);
            $failures = array_merge($failures, matrixCheck($response, $role, 'GET', $path, $expected, $kind));

            if ($path === '/app' && $expected === 200 && $response->status() === 200) {
                $can = $response->inertiaPage()['props']['auth']['can'] ?? null;
                $actual = is_array($can) ? $can : [];
                $wanted = $permissions;
                sort($actual);
                sort($wanted);

                if ($actual !== $wanted) {
                    $failures[] = $role.' menu permissions missing '.implode(',', array_diff($wanted, $actual)).' extra '.implode(',', array_diff($actual, $wanted));
                }
            }
        }
    }

    expect($failures)->toBe([]);
});

it('lets an allowed role reach each write and refuses the others before anything is saved', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $dispatcher = User::factory()->forCompany($company)->create();
    $technician = User::factory()->forCompany($company)->create();
    $accountant = User::factory()->forCompany($company)->create();
    $provision = app(ProvisionCompany::class);
    $provision->assign($dispatcher, RoleName::Dispatcher);
    $provision->assign($technician, RoleName::Technician);
    $provision->assign($accountant, RoleName::Accountant);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $tech = Technician::query()->create([
        'user_id' => $technician->id,
        'first_name' => 'Terry',
        'last_name' => 'Tech',
        'status' => 'active',
    ]);
    $job = app(WorkOrderFactory::class)->create($company, $customer, $location, $equipment, [], $type, $priority, 'Matrix job', null, CarbonImmutable::parse('2026-12-15 09:00'), CarbonImmutable::parse('2026-12-15 11:00'), $admin);
    $job->technicians()->sync([
        $tech->id => ['company_id' => $company->id, 'is_primary' => true],
    ]);
    $project = app(ProjectWorkflow::class)->createManual($company, $customer, $location, 'Matrix project', null, null, null, $admin);
    $this->actingAs($admin)->post('/app/quotes', [
        'mode' => 'standalone',
        'customer_ulid' => $customer->ulid,
        'location_ulid' => $location->ulid,
        'valid_until' => '2026-12-31',
        'lines' => [['description' => 'Coil', 'quantity' => '1', 'unit_price_cents' => 10000]],
    ])->assertRedirect();
    $quote = Quote::query()->firstOrFail();
    $this->actingAs($admin)->post('/app/agreements', [
        'customer_ulid' => $customer->ulid,
        'equipment' => [$equipment->ulid],
        'name' => 'Matrix agreement',
        'cadence' => 'annual',
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
        'price' => '100.00',
        'billing_frequency' => 'annual',
        'included_hours' => '1',
        'materials_cap' => '0.00',
        'auto_renew' => false,
    ])->assertRedirect();
    $agreement = ServiceAgreement::query()->firstOrFail();
    $this->flushSession();
    $users = compact('admin', 'dispatcher', 'technician', 'accountant');

    $writes = [
        ['post', '/app/customers', [], 'customers.create'],
        ['put', '/app/locations/'.$location->ulid, [], 'locations.update'],
        ['put', '/app/equipment/'.$equipment->ulid, [], 'equipment.update'],
        ['post', '/app/work-orders', [], 'work-orders.create'],
        ['post', '/app/quotes', [], 'quotes.create'],
        ['post', '/app/invoices', [], 'service-invoices.create'],
        ['post', '/app/agreements', [], 'agreements.create'],
        ['post', '/app/projects', [], 'projects.create'],
        ['post', '/app/technicians', [], 'technicians.create'],
        ['post', '/app/skills', [], 'skills.manage'],
        ['post', '/app/users/invitations', [], 'users.invite'],
        ['post', '/app/roles', [], 'roles.manage'],
        ['put', '/app/settings/workspace', [], 'settings.update'],
        ['post', '/app/settings/branding', [], 'branding.update'],
        ['post', '/app/settings/equipment-types', [], 'equipment-types.manage'],
        ['post', '/app/settings/refrigerants', [], 'refrigerant-types.manage'],
        ['put', '/app/settings/work-orders/settings', [], 'work-order-types.manage'],
        ['put', '/app/settings/agreements', [], 'agreement-templates.manage'],
        ['put', '/app/settings/projects', [], 'settings.update'],
        ['post', '/app/settings/billing/plan', [], 'subscription.manage-billing'],
        ['post', '/app/equipment/'.$equipment->ulid.'/move', [], 'equipment.move'],
        ['post', '/app/equipment/'.$equipment->ulid.'/decommission', [], 'equipment.decommission'],
        ['post', '/app/equipment/'.$equipment->ulid.'/replace', [], 'equipment.replace'],
        ['post', '/app/equipment/'.$equipment->ulid.'/flag', [], 'equipment.dismiss-flag'],
        ['post', '/app/equipment/'.$equipment->ulid.'/events', [], 'equipment.history.add'],
        ['post', '/app/equipment/'.$equipment->ulid.'/files', [], 'equipment.files.upload'],
        ['put', '/app/equipment/'.$equipment->ulid.'/nameplate', [], 'technician.can_edit_equipment'],
        ['post', '/app/work-orders/'.$job->ulid.'/assign', [], 'work-orders.assign'],
        ['post', '/app/work-orders/'.$job->ulid.'/start', [], 'work-orders.start'],
        ['post', '/app/work-orders/'.$job->ulid.'/hold', [], 'work-orders.update'],
        ['post', '/app/work-orders/'.$job->ulid.'/complete', [], 'work-orders.complete'],
        ['post', '/app/work-orders/'.$job->ulid.'/cancel', [], 'work-orders.cancel'],
        ['post', '/app/work-orders/'.$job->ulid.'/reopen', [], 'work-orders.reopen'],
        ['post', '/app/work-orders/'.$job->ulid.'/notes', [], 'work-order-notes.add'],
        ['post', '/app/work-orders/'.$job->ulid.'/labor', [], 'work-order-entries.add'],
        ['post', '/app/work-orders/'.$job->ulid.'/materials', [], 'work-order-entries.add'],
        ['post', '/app/work-orders/'.$job->ulid.'/files', [], ['checklists.fill', 'work-orders.update']],
        ['post', '/app/work-orders/'.$job->ulid.'/signature', [], 'work-orders.complete'],
        ['post', '/app/quotes/'.$quote->ulid.'/send', [], 'quotes.send'],
        ['post', '/app/quotes/'.$quote->ulid.'/work-order', [], 'work-orders.create'],
        ['post', '/app/agreements/'.$agreement->ulid.'/activate', [], 'agreements.activate'],
        ['post', '/app/agreements/'.$agreement->ulid.'/cancel', [], 'agreements.cancel'],
        ['post', '/app/agreements/'.$agreement->ulid.'/lost', [], 'agreements.cancel'],
        ['post', '/app/agreements/'.$agreement->ulid.'/renew', [], 'agreements.renew'],
        ['post', '/app/projects/'.$project->ulid.'/status', ['status' => 'estimating'], 'projects.update'],
        ['post', '/app/projects/'.$project->ulid.'/estimates', [], 'project-estimates.manage'],
        ['post', '/app/projects/'.$project->ulid.'/costs', [], 'project-costs.add'],
        ['post', '/app/projects/'.$project->ulid.'/change-orders', [], 'change-orders.manage'],
        ['post', '/app/projects/'.$project->ulid.'/deposits', [], 'project-deposits.manage'],
        ['post', '/app/technicians/'.$tech->ulid.'/deactivate', [], 'technicians.deactivate'],
        ['post', '/app/dispatch/'.$job->ulid.'/move', [], 'dispatch.manage'],
    ];

    $failures = [];

    foreach ($users as $role => $user) {
        $this->flushSession();
        $permissions = $role === 'admin'
            ? PermissionRegistry::all()
            : PermissionRegistry::forRole(RoleName::from($role));

        foreach ($writes as [$method, $path, $payload, $permission]) {
            $names = is_array($permission) ? $permission : [$permission];
            $allowed = array_intersect($names, $permissions) !== [];
            $response = $this->actingAs($user)->{$method}($path, $payload);

            if (! $allowed) {
                $failures = array_merge($failures, matrixCheck($response, $role, strtoupper($method), $path, 403, 'inertia'));

                continue;
            }

            if ($response->status() >= 500) {
                $failures[] = $role.' '.strtoupper($method).' '.$path.' returned '.$response->status();
            }

            if ($response->status() !== 302 && $response->status() !== 422) {
                $failures[] = $role.' '.strtoupper($method).' '.$path.' should validate, got '.$response->status();
            }
        }
    }

    expect($failures)->toBe([]);
});

it('hides the platform console from a company user and opens it for a super admin', function () {
    [$admin, $company] = workspace();
    $super = platformAdmin();
    $pages = [
        '/admin',
        '/admin/companies',
        '/admin/companies/'.$company->ulid,
        '/admin/settings',
        '/admin/roles',
        '/admin/users',
        '/admin/audit',
        '/admin/plans',
        '/admin/plans/create',
        '/admin/subscriptions',
        '/admin/subscriptions/'.$company->ulid,
    ];
    $failures = [];

    foreach ($pages as $path) {
        $this->flushSession();
        $failures = array_merge($failures, matrixCheck($this->actingAs($admin)->get($path), 'admin', 'GET', $path, 404, 'inertia'));
        $this->flushSession();
        $failures = array_merge($failures, matrixCheck($this->actingAs($super)->get($path), 'super', 'GET', $path, 200, 'inertia'));
    }

    $this->flushSession();
    $failures = array_merge($failures, matrixCheck($this->actingAs($super)->get('/app'), 'super', 'GET', '/app', 404, 'inertia'));

    foreach ([['put', '/admin/settings'], ['post', '/admin/settings/mail-test'], ['post', '/admin/plans']] as [$method, $path]) {
        $this->flushSession();
        $failures = array_merge($failures, matrixCheck($this->actingAs($admin)->{$method}($path, []), 'admin', strtoupper($method), $path, 404, 'inertia'));
        $this->flushSession();
        $response = $this->actingAs($super)->{$method}($path, []);

        if ($response->status() >= 500 || ! in_array($response->status(), [302, 422], true)) {
            $detail = $response->exception instanceof Throwable ? $response->exception->getMessage() : '';
            $failures[] = 'super '.strtoupper($method).' '.$path.' should validate, got '.$response->status().' '.$detail;
        }
    }

    app(TenantContext::class)->forget();
    [$otherAdmin] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $this->flushSession();
    $failures = array_merge($failures, matrixCheck(
        $this->actingAs($otherAdmin)->get('/app/customers/'.$customer->ulid),
        'other',
        'GET',
        '/app/customers/'.$customer->ulid,
        404,
        'inertia',
    ));

    expect($failures)->toBe([]);
});

/**
 * @param  list<string>  $permissions
 */
function matrixStatus(string $role, ?string $permission, array $permissions): int
{
    if ($permission === null || in_array($permission, $permissions, true)) {
        return 200;
    }

    if ($permission === 'own-job') {
        return 200;
    }

    if ($permission === 'other-job') {
        return $role === 'technician' ? 403 : (in_array('work-orders.view-all', $permissions, true) || in_array('work-orders.view', $permissions, true) ? 200 : 403);
    }

    return 403;
}

/**
 * @return list<string>
 */
function matrixCheck(TestResponse $response, string $role, string $method, string $path, int $expected, string $kind): array
{
    if ($response->status() !== $expected) {
        $detail = $response->exception instanceof Throwable ? $response->exception->getMessage() : '';

        return [$role.' '.$method.' '.$path.' expected '.$expected.' got '.$response->status().' '.$detail];
    }

    if ($kind === 'inertia' && in_array($expected, [403, 404], true)) {
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Errors/Show')
            ->where('status', $expected)
            ->where('message', $expected === 403
                ? 'Your account does not have access to this part of Ductworkos.'
                : 'The link may be out of date, or the record is not in this company.'));
    }

    return [];
}
