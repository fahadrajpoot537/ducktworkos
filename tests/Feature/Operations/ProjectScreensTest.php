<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\Location;
use App\Models\Project;
use App\Models\ProjectBudgetAdjustment;
use App\Models\ProjectEstimate;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Billing\SubscriptionStateMachine;
use App\Services\Operations\ProjectWorkflow;
use App\Services\Operations\WorkOrderFactory;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('renders project pages for the allowed roles and refuses the others', function () {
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
    $workflow = app(ProjectWorkflow::class);
    $project = $workflow->createManual($company, $customer, null, 'Boiler', 'Replace it', null, null, $admin);
    $estimate = $workflow->addEstimate($project, [[
        'category' => 'labor',
        'description' => 'Labor',
        'quantity' => '1',
        'unit_cost_cents' => 1000,
        'unit_price_cents' => 1000,
        'markup_bps' => 0,
    ]], 0);

    $this->actingAs($admin)->get('/app/projects')->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Projects/Index')->has('customers'));
    $this->actingAs($admin)->get('/app/projects/create')->assertOk();
    $this->actingAs($admin)->get('/app/reports/jobs-losing-money')->assertOk();
    $this->actingAs($admin)->get('/app/settings/projects')->assertOk();
    $this->flushSession();
    $this->actingAs($dispatcher)->get('/app/projects/'.$project->ulid)->assertOk();
    $this->actingAs($dispatcher)->post('/app/projects/'.$project->ulid.'/estimates/'.$estimate->ulid.'/approve', [
        'approved_by_name' => 'Dana',
    ])->assertForbidden();
    $this->actingAs($dispatcher)->post('/app/projects', [
        'customer_ulid' => $customer->ulid,
        'title' => 'Dispatch project',
    ])->assertRedirect();
    $this->flushSession();
    $this->actingAs($accountant)->get('/app/projects/'.$project->ulid)->assertOk();
    $this->actingAs($accountant)->get('/app/reports/jobs-losing-money')->assertOk();
    $this->actingAs($accountant)->post('/app/projects', [
        'customer_ulid' => $customer->ulid,
        'title' => 'Books',
    ])->assertForbidden();
    $this->actingAs($accountant)->post('/app/projects/'.$project->ulid.'/status', ['status' => 'canceled'])->assertForbidden();
    $this->flushSession();
    $this->actingAs($technician)->get('/app/projects')->assertForbidden();
    $this->actingAs($technician)->get('/app/projects/'.$project->ulid)->assertForbidden();
    $this->actingAs($technician)->get('/app/reports/jobs-losing-money')->assertForbidden();
    $this->actingAs($technician)->post('/app/projects/'.$project->ulid.'/costs', [
        'category' => 'labor',
        'description' => 'Crew',
        'quantity' => '1',
        'unit_cost' => '10.00',
        'spent_on' => now()->toDateString(),
    ])->assertForbidden();
});

it('returns 404 for another company on each project endpoint', function () {
    [$admin, $company] = workspace();
    [$otherAdmin, $other] = workspace('Other Mechanical');
    app(TenantContext::class)->set($other->id);
    $customer = Customer::factory()->create();
    $project = app(ProjectWorkflow::class)->createManual($other, $customer, null, 'Foreign', null, null, null, $otherAdmin);
    $estimate = app(ProjectWorkflow::class)->addEstimate($project, [[
        'category' => 'labor',
        'description' => 'Labor',
        'quantity' => '1',
        'unit_cost_cents' => 1000,
        'unit_price_cents' => 1000,
        'markup_bps' => 0,
    ]], 0);

    app(TenantContext::class)->set($company->id);
    $this->actingAs($admin)->get('/app/projects/'.$project->ulid)->assertNotFound();
    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/status', ['status' => 'canceled'])->assertNotFound();
    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/estimates', [
        'category' => 'labor',
        'description' => 'More',
        'quantity' => '1',
        'unit_cost' => '1.00',
        'unit_price' => '1.00',
    ])->assertNotFound();
    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/estimates/'.$estimate->ulid.'/approve', [
        'approved_by_name' => 'Avery',
    ])->assertNotFound();
    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/costs', [
        'category' => 'labor',
        'description' => 'Crew',
        'quantity' => '1',
        'unit_cost' => '10.00',
        'spent_on' => now()->toDateString(),
    ])->assertNotFound();
    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/deposits', [
        'amount' => '10.00',
        'refundable' => true,
    ])->assertNotFound();
    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/invoices', [
        'type' => 'progress',
        'amount' => '10.00',
    ])->assertNotFound();
});

it('refuses an invalid project transition and leaves the status unchanged', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $project = app(ProjectWorkflow::class)->createManual($company, $customer, null, 'Boiler', null, null, null, $admin);

    $this->actingAs($admin)->from('/app/projects/'.$project->ulid)
        ->post('/app/projects/'.$project->ulid.'/status', ['status' => 'completed'])
        ->assertRedirect()
        ->assertSessionHasErrors('status');

    expect($project->fresh()?->status->value)->toBe('draft');
});

it('converts a completed job once and links the second attempt', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $order = app(WorkOrderFactory::class)->create($company, $customer, $location, null, [], $type, $priority, 'Bad compressor', 'Needs a new compressor.', null, null, $admin);
    $order->setAttribute('status', WorkOrderStatus::Completed);
    $order->setAttribute('completion_summary', 'Compressor is gone.');
    $order->save();

    $this->actingAs($admin)->post('/app/work-orders/'.$order->ulid.'/project')->assertRedirect();
    $project = Project::query()->firstOrFail();
    $this->actingAs($admin)->from('/app/work-orders/'.$order->ulid)
        ->post('/app/work-orders/'.$order->ulid.'/project')
        ->assertRedirect('/app/work-orders/'.$order->ulid)
        ->assertSessionHas('project', [
            'message' => 'This is already a project.',
            'href' => '/app/projects/'.$project->ulid,
            'number' => $project->number,
        ]);

    expect(Project::query()->count())->toBe(1)
        ->and($project->fresh()?->scope)->toContain('Needs a new compressor.');
});

it('converts a recommended unit once and records the reason', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create([
        'location_id' => $location->id,
        'customer_id' => $customer->id,
        'replacement_flag' => 'recommended',
        'replacement_reasons' => [['code' => 'AGE_EXCEEDED']],
    ]);

    $this->actingAs($admin)->post('/app/equipment/'.$equipment->ulid.'/project')->assertRedirect();
    $project = Project::query()->firstOrFail();

    expect($project->scope)->toContain('Older than its expected life')
        ->and(EquipmentServiceEvent::query()->where('equipment_id', $equipment->id)->where('source_type', 'project')->count())->toBe(1);

    $this->actingAs($admin)->from('/app/equipment/'.$equipment->ulid)
        ->post('/app/equipment/'.$equipment->ulid.'/project')
        ->assertSessionHas('project.href', '/app/projects/'.$project->ulid);
    expect(Project::query()->count())->toBe(1);
});

it('locks the baseline and keeps it when a change order is approved', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $project = app(ProjectWorkflow::class)->createManual($company, $customer, null, 'Boiler', null, null, null, $admin);

    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/estimates', [
        'category' => 'equipment',
        'description' => 'Boiler',
        'quantity' => '1',
        'unit_cost' => '80.00',
        'unit_price' => '100.00',
    ])->assertRedirect();
    $estimate = ProjectEstimate::query()->firstOrFail();
    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/estimates/'.$estimate->ulid.'/approve', [
        'approved_by_name' => 'Avery Cole',
    ])->assertRedirect();
    $baseline = (int) $project->fresh()?->approved_budget_cents;

    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/estimates', [
        'category' => 'labor',
        'description' => 'Extra',
        'quantity' => '1',
        'unit_cost' => '10.00',
        'unit_price' => '20.00',
    ])->assertRedirect();

    expect(ProjectEstimate::query()->count())->toBe(2)
        ->and($estimate->fresh()?->locked_at)->not->toBeNull()
        ->and($estimate->fresh()?->lines()->count())->toBe(1);

    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/change-orders', [
        'description' => 'Crane',
        'amount' => '20.00',
    ])->assertRedirect();
    $change = $project->changeOrders()->firstOrFail();
    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/change-orders/'.$change->ulid.'/approve', [
        'approved_by_name' => 'Avery Cole',
    ])->assertRedirect();

    expect($project->fresh()?->approved_budget_cents)->toBe($baseline)
        ->and(ProjectBudgetAdjustment::query()->count())->toBe(1)
        ->and(app(ProjectWorkflow::class)->currentBudget($project->fresh() ?? $project))->toBe($baseline + 2000);
});

it('refuses an invoice past the approved budget', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $workflow = app(ProjectWorkflow::class);
    $project = $workflow->createManual($company, $customer, null, 'Boiler', null, null, null, $admin);
    $estimate = $workflow->addEstimate($project, [[
        'category' => 'labor',
        'description' => 'Labor',
        'quantity' => '1',
        'unit_cost_cents' => 10000,
        'unit_price_cents' => 10000,
        'markup_bps' => 0,
    ]], 0);
    $workflow->approveEstimate($estimate, 'Avery Cole');

    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/invoices', [
        'type' => 'progress',
        'amount' => '100.00',
    ])->assertRedirect();
    $this->actingAs($admin)->from('/app/projects/'.$project->ulid.'?tab=invoices')
        ->post('/app/projects/'.$project->ulid.'/invoices', [
            'type' => 'final',
            'amount' => '1.00',
        ])->assertSessionHasErrors(['amount' => 'This invoice would bill more than the approved budget. Nothing was saved.']);
});

it('flags a project only after cost passes the threshold', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $workflow = app(ProjectWorkflow::class);
    $project = $workflow->createManual($company, $customer, null, 'Boiler', null, null, null, $admin);
    $estimate = $workflow->addEstimate($project, [[
        'category' => 'labor',
        'description' => 'Labor',
        'quantity' => '1',
        'unit_cost_cents' => 10000,
        'unit_price_cents' => 10000,
        'markup_bps' => 0,
    ]], 0);
    $workflow->approveEstimate($estimate, 'Avery Cole');
    $workflow->recordCost($project, 'labor', 'Crew', '1', 11000, now()->toDateString(), null, null);

    $this->actingAs($admin)->get('/app/projects/'.$project->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('project.over_budget', false)->where('profitability.over_budget', false));

    $workflow->recordCost($project, 'labor', 'Extra', '1', 1, now()->toDateString(), null, null);

    $this->actingAs($admin)->get('/app/projects/'.$project->ulid)
        ->assertInertia(fn (Assert $page) => $page->where('project.over_budget', true)->where('profitability.over_budget', true));
});

it('caches jobs losing money until a cost changes', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $workflow = app(ProjectWorkflow::class);
    $project = $workflow->createManual($company, $customer, null, 'Loss', null, null, null, $admin);
    $estimate = $workflow->addEstimate($project, [[
        'category' => 'labor',
        'description' => 'Labor',
        'quantity' => '1',
        'unit_cost_cents' => 5000,
        'unit_price_cents' => 5000,
        'markup_bps' => 0,
    ]], 0);
    $workflow->approveEstimate($estimate, 'Avery Cole');
    $workflow->recordCost($project, 'labor', 'Crew', '1', 8000, now()->toDateString(), null, null);

    $this->actingAs($admin)->get('/app/reports/jobs-losing-money')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.number', $project->number));

    $version = (int) Cache::get('company:'.$company->ulid.':jobs-losing-money-version', 1);
    Cache::put('company:'.$company->ulid.':jobs-losing-money-v'.$version, [[
        'kind' => 'project',
        'number' => 'CACHED',
        'title' => 'Cached',
        'customer' => 'Cached',
        'customer_ulid' => $customer->ulid,
        'href' => '/app/projects/'.$project->ulid,
        'loss_cents' => 1,
        'margin_percent' => -1,
    ]], 60);
    $this->actingAs($admin)->get('/app/reports/jobs-losing-money')
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.number', 'CACHED'));

    $workflow->recordCost($project, 'labor', 'More', '1', 100, now()->toDateString(), null, null);
    $this->actingAs($admin)->get('/app/reports/jobs-losing-money')
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.number', $project->number));
});

it('locks project routes when the subscription is suspended', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');

    $this->actingAs($admin)->get('/app/projects')->assertForbidden()->assertInertia(fn (Assert $page) => $page->component('App/SubscriptionLocked'));
    $this->actingAs($admin)->get('/app/projects/create')->assertForbidden();
    $this->actingAs($admin)->get('/app/reports/jobs-losing-money')->assertForbidden();
    $this->actingAs($admin)->get('/app/settings/projects')->assertForbidden();
});

it('keeps project list and show query counts flat', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $workflow = app(ProjectWorkflow::class);
    $project = $workflow->createManual($company, $customer, null, 'Boiler', 'Scope', null, null, $admin);
    $workflow->addEstimate($project, [[
        'category' => 'labor',
        'description' => 'Labor',
        'quantity' => '1',
        'unit_cost_cents' => 1000,
        'unit_price_cents' => 1500,
        'markup_bps' => 0,
    ]], 0);
    $workflow->addEstimateLine($project, [
        'category' => 'material',
        'description' => 'Copper',
        'quantity' => '2',
        'unit_cost_cents' => 500,
        'unit_price_cents' => 800,
        'markup_bps' => 0,
    ], 0);
    $workflow->addPhase($project, 'Rough in', 1, null, null, 1500, 'planned', 0);
    $second = Customer::factory()->create();
    $workflow->createManual($company, $second, null, 'Chiller', null, null, null, $admin);
    Cache::flush();

    assertQueryCount(17, fn () => $this->actingAs($admin)->get('/app/projects')->assertOk());
    Cache::flush();
    assertQueryCount(30, fn () => $this->actingAs($admin)->get('/app/projects/'.$project->ulid)->assertOk());
});

it('keeps project list filters in the url and ignores an unknown sort', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();
    $workflow = app(ProjectWorkflow::class);
    $early = $workflow->createManual($company, $customer, null, 'Alpha roof', null, '2026-01-01', null, $admin);
    $late = $workflow->createManual($company, $other, null, 'Zulu roof', null, '2026-06-01', null, $admin);

    $this->actingAs($admin)->get('/app/projects?date_from=2026-05-01&date_to=2026-12-31&customer='.$other->ulid)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.date_from', '2026-05-01')
            ->where('filters.date_to', '2026-12-31')
            ->where('filters.customer', $other->ulid)
            ->has('projects.data', 1)
            ->where('projects.data.0.number', $late->number));

    $this->actingAs($admin)->get('/app/projects?sort=title&direction=asc')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'title')
            ->where('filters.direction', 'asc')
            ->where('projects.data.0.number', $early->number));

    $this->actingAs($admin)->get('/app/projects?sort=id&direction=asc&date_from=not-a-date')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('filters.sort', '')->where('filters.date_from', ''));
});

it('includes a saved phase on the next read so a milestone can use it', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $project = app(ProjectWorkflow::class)->createManual($company, $customer, null, 'Phase', null, null, null, $admin);

    $this->actingAs($admin)->post('/app/projects/'.$project->ulid.'/phases', [
        'name' => 'Replacement',
        'sequence' => 1,
        'amount' => '100.00',
        'status' => 'planned',
        'completion_percent' => 0,
    ])->assertRedirect();

    $this->actingAs($admin)->get('/app/projects/'.$project->ulid.'?tab=phases')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('phases.0.name', 'Replacement')->where('phases.0.ulid', fn ($ulid) => is_string($ulid) && $ulid !== ''));
});
