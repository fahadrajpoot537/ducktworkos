<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Enums\AgreementStatus;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Enums\TechnicianStatus;
use App\Models\AgreementTemplate;
use App\Models\AgreementVisit;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\ServiceAgreement;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderMaterialEntry;
use App\Services\Billing\SubscriptionStateMachine;
use App\Services\Operations\AgreementScheduleGenerator;
use App\Services\Operations\AgreementUsage;
use App\Services\Operations\AgreementWorkflow;
use App\Services\SettingsResolver;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function agreementPayload(Customer $customer, Equipment $equipment, array $overrides = []): array
{
    return array_merge([
        'customer_ulid' => $customer->ulid,
        'template_ulid' => null,
        'equipment' => [$equipment->ulid],
        'cadence' => 'annual',
        'interval_months' => 12,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addYear()->toDateString(),
        'price' => '1800.00',
        'billing_frequency' => 'annual',
        'included_hours' => '1.00',
        'materials_cap' => '10.00',
        'exclusions' => null,
        'sla_hours' => 24,
        'auto_renew' => false,
        'notes' => 'Keep the filters',
    ], $overrides);
}

it('keeps quarterly month ends and company dates stable', function () {
    $generator = app(AgreementScheduleGenerator::class);

    expect($generator->dates('2026-01-31', '2026-08-01', 'quarterly', 3, 'America/Chicago'))
        ->toBe(['2026-01-31', '2026-04-30', '2026-07-31'])
        ->and($generator->dates('2026-01-31', '2026-08-01', 'quarterly', 3, 'Pacific/Auckland'))
        ->toBe(['2026-01-31', '2026-04-30', '2026-07-31']);
});

it('renders agreement pages for allowed roles and hides them from the others', function () {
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
    $agreement = app(AgreementWorkflow::class)->create($company, $customer, now()->toDateString(), now()->addYear()->toDateString(), 180000, 'annual', '1.00', 1000, null, null, null, false, [[
        'equipment' => $equipment,
        'cadence' => 'annual',
        'interval_months' => 12,
    ]], null);

    $this->actingAs($admin)->get('/app/agreements')->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Agreements/Index')->has('customers'));
    $this->flushSession();
    $this->actingAs($dispatcher)->get('/app/agreements/create')->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Agreements/Create')->has('customers'));
    $this->flushSession();
    $this->actingAs($accountant)->get('/app/agreements/'.$agreement->ulid)->assertOk();
    $this->actingAs($accountant)->get('/app/agreements/create')->assertForbidden();
    $this->actingAs($accountant)->post('/app/agreements/'.$agreement->ulid.'/activate')->assertForbidden();
    $this->flushSession();
    $this->actingAs($technician)->get('/app/agreements')->assertForbidden();
    $this->actingAs($technician)->get('/app/agreements/renewals')->assertForbidden();
    $this->actingAs($technician)->get('/app/agreements/health')->assertForbidden();
    $this->actingAs($technician)->get('/app/settings/agreements')->assertForbidden();
    $this->flushSession();
    $this->actingAs($dispatcher)->post('/app/agreements/'.$agreement->ulid.'/activate')->assertForbidden();
    $this->actingAs($dispatcher)->post('/app/agreements/'.$agreement->ulid.'/renew')->assertForbidden();
    $this->actingAs($dispatcher)->post('/app/agreements/'.$agreement->ulid.'/lost', ['reason' => 'No'])->assertForbidden();
});

it('returns 404 for another company agreement', function () {
    [$admin, $company] = workspace();
    [$otherAdmin, $other] = workspace('Other Agreements');
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $agreement = app(AgreementWorkflow::class)->create($company, $customer, now()->toDateString(), now()->addYear()->toDateString(), 100, 'annual', '1.00', 100, null, null, null, false, [[
        'equipment' => $equipment, 'cadence' => 'annual', 'interval_months' => 12,
    ]], null);
    app(AgreementWorkflow::class)->activate($agreement, $admin);
    $visit = AgreementVisit::query()->where('service_agreement_id', $agreement->id)->firstOrFail();
    app(TenantContext::class)->set($other->id);

    $this->actingAs($otherAdmin)->get('/app/agreements/'.$agreement->ulid)->assertNotFound();
    $this->actingAs($otherAdmin)->put('/app/agreements/'.$agreement->ulid, agreementPayload($customer, $equipment))->assertNotFound();
    $this->actingAs($otherAdmin)->post('/app/agreements/'.$agreement->ulid.'/activate')->assertNotFound();
    $this->actingAs($otherAdmin)->post('/app/agreements/'.$agreement->ulid.'/cancel', ['reason' => 'No'])->assertNotFound();
    $this->actingAs($otherAdmin)->post('/app/agreements/'.$agreement->ulid.'/lost', ['reason' => 'No'])->assertNotFound();
    $this->actingAs($otherAdmin)->post('/app/agreements/'.$agreement->ulid.'/renew')->assertNotFound();
    $this->actingAs($otherAdmin)->post('/app/agreements/'.$agreement->ulid.'/generate')->assertNotFound();
    $this->actingAs($otherAdmin)->get('/app/agreements/'.$agreement->ulid.'/visits/'.$visit->ulid.'/completion')->assertNotFound();
    $this->actingAs($otherAdmin)->get('/app/agreements/'.$agreement->ulid.'/visits/'.$visit->ulid.'/completion.pdf')->assertNotFound();
});

it('refuses an illegal status change without writing', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $created = $this->actingAs($admin)->post('/app/agreements', agreementPayload($customer, $equipment))->assertRedirect();
    $agreement = ServiceAgreement::query()->where('number', 'like', 'SA-%')->firstOrFail();
    expect($agreement->status)->toBe(AgreementStatus::Draft)->and($created->status())->toBe(302);

    $this->actingAs($admin)->put('/app/agreements/'.$agreement->ulid, agreementPayload($customer, $equipment, [
        'end_date' => now()->subDay()->toDateString(),
        'notes' => 'Should not stick',
    ]))->assertSessionHasErrors('end_date');

    expect($agreement->fresh()?->notes)->toBe('Keep the filters');

    $this->actingAs($admin)->post('/app/agreements/'.$agreement->ulid.'/renew')->assertSessionHasErrors('status');
    expect($agreement->fresh()?->status)->toBe(AgreementStatus::Draft);
});

it('marks a past visit missed once and creates one due work order', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $company->forceFill(['timezone' => 'America/Chicago'])->save();
    $customer = Customer::factory()->create(['email' => 'renew@example.com']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $start = CarbonImmutable::now('America/Chicago')->subDays(10)->toDateString();
    $agreement = app(AgreementWorkflow::class)->create($company, $customer, $start, CarbonImmutable::now('America/Chicago')->addYear()->toDateString(), 1000, 'annual', '1.00', 1000, null, null, null, false, [[
        'equipment' => $equipment, 'cadence' => 'monthly', 'interval_months' => 1,
    ]], null);
    app(AgreementWorkflow::class)->activate($agreement, $admin);
    $upcoming = AgreementVisit::query()->where('status', 'scheduled')->orderBy('due_date')->skip(1)->firstOrFail();
    $upcoming->setAttribute('due_date', CarbonImmutable::now('America/Chicago')->toDateString());
    $upcoming->save();

    $this->artisan('agreements:generate-work-orders')->assertSuccessful();
    $this->artisan('agreements:generate-work-orders')->assertSuccessful();

    expect(AgreementVisit::query()->where('status', 'missed')->count())->toBe(1)
        ->and(WorkOrder::query()->where('source_type', 'agreement_visit')->count())->toBeGreaterThan(0);
    $created = WorkOrder::query()->where('source_type', 'agreement_visit')->count();
    $this->artisan('agreements:generate-work-orders')->assertSuccessful();
    expect(WorkOrder::query()->where('source_type', 'agreement_visit')->count())->toBe($created)
        ->and(AgreementVisit::query()->where('status', 'missed')->count())->toBe(1);
});

it('warns near a cap and only flags usage that goes over it', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $agreement = app(AgreementWorkflow::class)->create($company, $customer, now()->toDateString(), now()->addYear()->toDateString(), 1000, 'annual', '1.00', 1000, null, null, null, false, [[
        'equipment' => $equipment, 'cadence' => 'annual', 'interval_months' => 12,
    ]], null);
    app(AgreementWorkflow::class)->activate($agreement, $admin);
    app(AgreementWorkflow::class)->generateDueWorkOrders($agreement->fresh() ?? $agreement, $admin);
    $visit = AgreementVisit::query()->where('status', 'work_order_created')->firstOrFail();
    $technician = new Technician([
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'status' => TechnicianStatus::Active,
    ]);
    $technician->save();
    $labor = new WorkOrderLaborEntry([
        'minutes' => 50,
        'hourly_rate_cents' => 6000,
        'billable' => true,
    ]);
    $labor->setAttribute('work_order_id', $visit->work_order_id);
    $labor->setAttribute('technician_id', $technician->id);
    $labor->save();
    $usage = app(AgreementUsage::class);
    expect($usage->forAgreement($agreement->fresh() ?? $agreement)['labor_state'])->toBe('near');

    $labor->forceFill(['minutes' => 61])->save();
    expect($usage->forAgreement($agreement->fresh() ?? $agreement)['labor_state'])->toBe('over');

    $material = new WorkOrderMaterialEntry([
        'description' => 'Belt',
        'quantity' => '1',
        'unit_cost_cents' => 1000,
        'unit_price_cents' => 1000,
    ]);
    $material->setAttribute('work_order_id', $visit->work_order_id);
    $material->save();
    expect($usage->forAgreement($agreement->fresh() ?? $agreement)['material_state'])->toBe('near');

    $material->forceFill(['unit_cost_cents' => 1001])->save();
    expect($usage->forAgreement($agreement->fresh() ?? $agreement)['material_state'])->toBe('over');
});

it('computes contract margin from an active agreement and its job costs', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $agreement = app(AgreementWorkflow::class)->create($company, $customer, now()->toDateString(), now()->addYear()->toDateString(), 10000, 'annual', '1.00', 1000, null, null, null, false, [[
        'equipment' => $equipment, 'cadence' => 'annual', 'interval_months' => 12,
    ]], null);
    app(AgreementWorkflow::class)->activate($agreement, $admin);
    app(AgreementWorkflow::class)->generateDueWorkOrders($agreement->fresh() ?? $agreement, $admin);
    $visit = AgreementVisit::query()->where('status', 'work_order_created')->firstOrFail();
    $technician = new Technician([
        'first_name' => 'Ada',
        'last_name' => 'Lovelace',
        'status' => TechnicianStatus::Active,
    ]);
    $technician->save();
    $labor = new WorkOrderLaborEntry([
        'minutes' => 60,
        'hourly_rate_cents' => 6000,
        'billable' => true,
    ]);
    $labor->setAttribute('work_order_id', $visit->work_order_id);
    $labor->setAttribute('technician_id', $technician->id);
    $labor->save();
    $material = new WorkOrderMaterialEntry([
        'description' => 'Belt',
        'quantity' => '1',
        'unit_cost_cents' => 1000,
        'unit_price_cents' => 1000,
    ]);
    $material->setAttribute('work_order_id', $visit->work_order_id);
    $material->save();
    Cache::flush();

    $this->actingAs($admin)->get('/app/agreements/health')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('health.value_cents', 10000)
            ->where('health.cost_cents', 7000)
            ->where('health.contract_margin_percent', 30));
});

it('places a renewal in the first matching bucket and caches health by company', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create(['email' => 'soon@example.com']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $end = now()->addDays(20)->toDateString();
    $agreement = app(AgreementWorkflow::class)->create($company, $customer, now()->subMonths(11)->toDateString(), $end, 500000, 'annual', '2.00', 0, null, null, null, false, [[
        'equipment' => $equipment, 'cadence' => 'annual', 'interval_months' => 12,
    ]], null);
    app(AgreementWorkflow::class)->activate($agreement, $admin);
    ServiceAgreement::query()->whereKey($agreement->id)->update(['renewal_date' => $end, 'status' => 'active']);

    $this->actingAs($admin)->get('/app/agreements/renewals')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('buckets.0.days', 30)
            ->where('buckets.0.agreements.0.number', $agreement->number)
            ->where('buckets.1.agreements', []));

    $this->actingAs($admin)->get('/app/agreements/health')->assertOk();
    expect(Cache::has('company:'.$company->ulid.':agreement-health-v1'))->toBeTrue();
    Cache::put('company:'.$company->ulid.':agreement-health-v1', ['scheduled' => 0, 'completed' => 0, 'completion_percent' => null, 'contract_margin_percent' => null, 'at_risk' => 99, 'value_cents' => 0, 'cost_cents' => 0], 60);
    $this->actingAs($admin)->get('/app/agreements/health')
        ->assertInertia(fn (Assert $page) => $page->where('health.at_risk', 99));
    $agreement->fresh()?->touch();
    $this->actingAs($admin)->get('/app/agreements/health')
        ->assertInertia(fn (Assert $page) => $page->where('health.at_risk', 1));
});

it('locks agreement routes when the subscription is suspended', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $subscription = Subscription::query()->where('company_id', $company->id)->firstOrFail();
    app(SubscriptionStateMachine::class)->transition($subscription, SubscriptionStatus::Suspended, 'unpaid');

    $this->actingAs($admin)->get('/app/agreements')->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('App/SubscriptionLocked'));
    $this->actingAs($admin)->get('/app/agreements/renewals')->assertForbidden();
    $this->actingAs($admin)->get('/app/agreements/health')->assertForbidden();
    $this->actingAs($admin)->get('/app/settings/agreements')->assertForbidden();
});

it('keeps agreement list and show query counts flat', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $agreement = app(AgreementWorkflow::class)->create($company, $customer, now()->toDateString(), now()->addYear()->toDateString(), 1000, 'annual', '1.00', 1000, null, null, null, false, [[
        'equipment' => $equipment, 'cadence' => 'annual', 'interval_months' => 12,
    ]], null);
    app(AgreementWorkflow::class)->activate($agreement, $admin);
    $second = Equipment::factory()->create(['location_id' => $location->id]);
    $agreement->equipment()->attach($second->id, [
        'company_id' => $company->id,
        'cadence' => 'annual',
        'interval_months' => 12,
    ]);
    $third = Equipment::factory()->create(['location_id' => $location->id]);
    $agreement->equipment()->attach($third->id, [
        'company_id' => $company->id,
        'cadence' => 'annual',
        'interval_months' => 12,
    ]);
    app(AgreementWorkflow::class)->generateVisits($agreement->fresh() ?? $agreement);
    Cache::flush();

    assertQueryCount(20, fn () => $this->actingAs($admin)->get('/app/agreements')->assertOk());
    Cache::flush();
    assertQueryCount(19, fn () => $this->actingAs($admin)->get('/app/agreements/'.$agreement->ulid)->assertOk());
});

it('saves agreement settings through the resolver', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);

    $this->actingAs($admin)->put('/app/settings/agreements', [
        'lead_days' => 10,
        'visit_window_days' => 3,
        'missed_grace_days' => 1,
        'reminder_offsets' => '45, 15',
        'renewal_buckets' => '15, 45, 75',
        'usage_warn_percent' => 70,
        'reminders_enabled' => true,
        'reminder_intro' => 'Renew soon.',
    ])->assertRedirect();

    $settings = app(SettingsResolver::class);
    expect($settings->integer($company, 'agreements.lead_days'))->toBe(10)
        ->and($settings->integerList($company, 'agreements.renewal_buckets'))->toBe([15, 45, 75]);

    $this->actingAs($admin)->post('/app/settings/agreements/templates', [
        'name' => 'RTU annual',
        'cadence' => 'annual',
        'interval_months' => 12,
        'visits_per_year' => 1,
        'included_hours' => '2.00',
        'materials_cap' => '25.00',
        'price' => '900.00',
        'sla_hours' => null,
        'exclusions' => null,
        'checklist_ulid' => null,
        'equipment_type_ulid' => null,
        'is_active' => true,
    ])->assertRedirect();

    expect(AgreementTemplate::query()->where('name', 'RTU annual')->exists())->toBeTrue();
});
