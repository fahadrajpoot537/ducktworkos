<?php

declare(strict_types=1);

use App\Enums\AgreementStatus;
use App\Enums\TechnicianStatus;
use App\Models\AgreementVisit;
use App\Models\CompanyNotification;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\Location;
use App\Models\Project;
use App\Models\ProjectBudgetAdjustment;
use App\Models\ServiceAgreement;
use App\Models\Technician;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Mail\FieldNotice;
use App\Services\Operations\AgreementScheduleGenerator;
use App\Services\Operations\AgreementWorkflow;
use App\Services\Operations\CommercialDocuments;
use App\Services\Operations\FieldEntryWriter;
use App\Services\Operations\ProjectWorkflow;
use App\Services\Operations\WorkOrderFactory;
use App\Services\Operations\WorkOrderStateMachine;
use App\Support\Billing\Cents;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(RefreshDatabase::class);

it('keeps month-end visit dates inside the month', function () {
    $dates = app(AgreementScheduleGenerator::class)->dates('2026-01-31', '2026-04-30', 'monthly', 1, 'America/Chicago');

    expect($dates)->toBe(['2026-01-31', '2026-02-28', '2026-03-31']);
    expect(app(AgreementScheduleGenerator::class)->dates('2026-01-31', '2026-05-01', 'monthly', 1, 'America/Chicago'))
        ->toBe(['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30']);
});

it('rounds labor and tax in integer cents and treats a zero contract as no margin', function () {
    expect(Cents::labor(1, 9500))->toBe(158)
        ->and(Cents::tax(100, 100))->toBe(1)
        ->and(Cents::marginPercent(0, 50))->toBeNull()
        ->and(Cents::line(10, '1.005'))->toBe(10);
});

it('moves a work order through the allowed states and writes service history once', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $technician = new Technician([
        'first_name' => 'Miles',
        'last_name' => 'Okada',
        'status' => TechnicianStatus::Active,
        'user_id' => $admin->id,
    ]);
    $technician->save();
    $type = WorkOrderType::query()->where('slug', 'installation')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $order = app(WorkOrderFactory::class)->create(
        $company,
        $customer,
        $location,
        $equipment,
        [],
        $type,
        $priority,
        'Install a new rooftop unit',
        null,
        null,
        null,
        $admin,
    );

    expect(fn () => app(WorkOrderStateMachine::class)->complete($order, $admin, 'Done', false, 'close'))
        ->toThrow(ValidationException::class);

    app(WorkOrderStateMachine::class)->assign($order, [$technician->id], $technician->id, $admin, null, null);
    app(WorkOrderStateMachine::class)->start($order->fresh() ?? $order, $admin);
    app(WorkOrderStateMachine::class)->complete($order->fresh() ?? $order, $admin, 'Installed and tested.', false, 'close');

    expect(EquipmentServiceEvent::query()->where('source_type', 'work_order')->where('source_id', $order->id)->count())->toBe(1);

    expect(fn () => app(WorkOrderStateMachine::class)->complete($order->fresh() ?? $order, $admin, 'Again', false, 'close'))
        ->toThrow(ValidationException::class);

    expect(EquipmentServiceEvent::query()->where('source_id', $order->id)->count())->toBe(1);
});

it('refuses to complete a job while a required checklist item is open', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'maintenance')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $order = app(WorkOrderFactory::class)->create($company, $customer, $location, null, [], $type, $priority, 'PM', null, null, null, $admin);
    $technician = new Technician(['first_name' => 'Lena', 'last_name' => 'Brooks', 'status' => TechnicianStatus::Active]);
    $technician->save();
    app(WorkOrderStateMachine::class)->assign($order, [$technician->id], $technician->id, $admin, null, null);
    app(WorkOrderStateMachine::class)->start($order->fresh() ?? $order, $admin);

    expect(WorkOrderChecklistItem::query()->where('is_required', true)->count())->toBeGreaterThan(0);
    expect(fn () => app(WorkOrderStateMachine::class)->complete($order->fresh() ?? $order, $admin, 'Done', false, 'close'))
        ->toThrow(ValidationException::class);
});

it('rejects an inactive technician', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'high')->firstOrFail();
    $order = app(WorkOrderFactory::class)->create($company, $customer, $location, null, [], $type, $priority, 'No cool', null, null, null, $admin);
    $technician = new Technician(['first_name' => 'Idle', 'last_name' => 'Tech', 'status' => TechnicianStatus::Inactive]);
    $technician->save();

    expect(fn () => app(WorkOrderStateMachine::class)->assign($order, [$technician->id], $technician->id, $admin, null, null))
        ->toThrow(ValidationException::class);
});

it('returns the same note when an offline client uuid is replayed', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $order = app(WorkOrderFactory::class)->create($company, $customer, $location, null, [], $type, $priority, 'Note job', null, null, null, $admin);
    $writer = app(FieldEntryWriter::class);
    $first = $writer->note($order, $admin, 'Filter was packed.', 'internal', '11111111-1111-1111-1111-111111111111');
    $second = $writer->note($order, $admin, 'A different body', 'internal', '11111111-1111-1111-1111-111111111111');

    expect($second->id)->toBe($first->id)
        ->and($order->notes()->count())->toBe(1);
});

it('creates one work order when agreement generation runs twice', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $company->forceFill(['timezone' => 'America/Chicago'])->save();
    $customer = Customer::factory()->create(['email' => 'owner@example.com']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $equipment = Equipment::factory()->create(['location_id' => $location->id]);
    $today = now()->timezone('America/Chicago')->toDateString();
    $end = now()->timezone('America/Chicago')->addYear()->toDateString();
    $workflow = app(AgreementWorkflow::class);
    $agreement = $workflow->create(
        $company,
        $customer,
        $today,
        $end,
        180000,
        'annual',
        '4.00',
        15000,
        null,
        24,
        null,
        false,
        [['equipment' => $equipment, 'cadence' => 'annual', 'interval_months' => 12]],
        null,
    );
    $workflow->activate($agreement, $admin);

    expect(AgreementVisit::query()->where('service_agreement_id', $agreement->id)->count())->toBe(1);

    $workflow->generateDueWorkOrders($agreement->fresh() ?? $agreement, $admin);
    $workflow->generateDueWorkOrders($agreement->fresh() ?? $agreement, $admin);
    $this->artisan('agreements:generate-work-orders')->assertSuccessful();

    expect(WorkOrder::query()->where('source_type', 'agreement_visit')->count())->toBe(1)
        ->and(AgreementVisit::query()->where('status', 'work_order_created')->count())->toBe(1)
        ->and($agreement->fresh()?->status)->toBe(AgreementStatus::Active);
});

it('converts a job once, locks the baseline, and caps invoices at the budget', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $order = app(WorkOrderFactory::class)->create($company, $customer, $location, null, [], $type, $priority, 'Bad compressor', 'Needs a new compressor.', null, null, $admin);
    $projects = app(ProjectWorkflow::class);
    $first = $projects->convertFromWorkOrder($order, $admin, 'Compressor replacement');
    $second = $projects->convertFromWorkOrder($order, $admin, 'Again');

    expect($second->id)->toBe($first->id)
        ->and(Project::query()->count())->toBe(1);

    $estimate = $projects->addEstimate($first, [[
        'category' => 'equipment',
        'description' => 'Compressor',
        'quantity' => '1',
        'unit_cost_cents' => 8000,
        'unit_price_cents' => 10000,
        'markup_bps' => 0,
    ]], 0);
    $projects->approveEstimate($estimate, 'Avery Cole');
    $baseline = (int) $first->fresh()?->approved_budget_cents;

    expect(fn () => $projects->approveEstimate($estimate->fresh() ?? $estimate, 'Avery Cole'))
        ->toThrow(ValidationException::class);

    $change = $projects->addChangeOrder($first->fresh() ?? $first, 'Extra crane', 2000);
    $projects->approveChangeOrder($change, 'Avery Cole');

    expect($first->fresh()?->approved_budget_cents)->toBe($baseline)
        ->and(ProjectBudgetAdjustment::query()->count())->toBe(1)
        ->and($projects->currentBudget($first->fresh() ?? $first))->toBe($baseline + 2000);

    $docs = app(CommercialDocuments::class);
    $docs->invoiceProject($first->fresh() ?? $first, [[
        'description' => 'Progress',
        'quantity' => '1',
        'unit_price_cents' => 10000,
    ]], 'progress');

    expect(fn () => $docs->invoiceProject($first->fresh() ?? $first, [[
        'description' => 'Too much',
        'quantity' => '1',
        'unit_price_cents' => 3000,
    ]], 'progress'))->toThrow(ValidationException::class);
});

it('flags a project only after cost passes the configured over-budget percent', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $order = app(WorkOrderFactory::class)->create($company, $customer, $location, null, [], $type, $priority, 'Loss', null, null, null, $admin);
    $projects = app(ProjectWorkflow::class);
    $project = $projects->convertFromWorkOrder($order, $admin, 'Loss job');
    $estimate = $projects->addEstimate($project, [[
        'category' => 'labor',
        'description' => 'Labor',
        'quantity' => '1',
        'unit_cost_cents' => 10000,
        'unit_price_cents' => 10000,
        'markup_bps' => 0,
    ]], 0);
    $projects->approveEstimate($estimate, 'Avery Cole');
    $projects->recordCost($project, 'labor', 'Crew', '1', 11000, now()->toDateString(), null, null);

    expect($projects->profitability($project->fresh() ?? $project)['over_budget'])->toBeFalse();

    $projects->recordCost($project, 'labor', 'Extra', '1', 1, now()->toDateString(), null, null);

    expect($projects->profitability($project->fresh() ?? $project)['over_budget'])->toBeTrue();
});

it('hides a quote whose public token is wrong or expired', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $customer = Customer::factory()->create();
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $type = WorkOrderType::query()->where('slug', 'repair')->firstOrFail();
    $priority = WorkOrderPriority::query()->where('slug', 'normal')->firstOrFail();
    $order = app(WorkOrderFactory::class)->create($company, $customer, $location, null, [], $type, $priority, 'Quote me', null, null, null, $admin);
    $docs = app(CommercialDocuments::class);
    $quote = $docs->createQuote($order, [[
        'description' => 'Repair',
        'quantity' => '1',
        'unit_price_cents' => 15000,
    ]], now()->addDays(10)->toDateString());
    $sent = $docs->sendQuote($quote);

    expect($docs->findByToken($sent['token'])->id)->toBe($quote->id);
    expect(fn () => $docs->findByToken($sent['token'].'tampered'))->toThrow(NotFoundHttpException::class);

    $sent['quote']->forceFill(['public_token_expires_at' => now()->subMinute()])->save();

    expect($docs->findByToken($sent['token'])->id)->toBe($quote->id);
    $this->get('/quote/'.$sent['token'])->assertOk()->assertSee('"expired":true', false);
});

it('sends each renewal reminder once', function () {
    [$admin, $company] = workspace();
    app(TenantContext::class)->set($company->id);
    $company->forceFill(['timezone' => 'America/Chicago'])->save();
    $customer = Customer::factory()->create(['email' => 'renew@example.com']);
    $location = Location::factory()->create(['customer_id' => $customer->id]);
    $workflow = app(AgreementWorkflow::class);
    $start = now()->timezone('America/Chicago')->subMonths(11)->toDateString();
    $keys = [];

    foreach ([90, 60, 30, 120] as $offset) {
        $equipment = Equipment::factory()->create(['location_id' => $location->id]);
        $end = now()->timezone('America/Chicago')->addDays($offset)->toDateString();
        $agreement = $workflow->create($company, $customer, $start, $end, 100000, 'annual', '2', 0, null, null, null, false, [[
            'equipment' => $equipment,
            'cadence' => 'annual',
            'interval_months' => 12,
        ]], null);
        $workflow->activate($agreement, $admin);
        ServiceAgreement::query()->whereKey($agreement->id)->update(['renewal_date' => $end]);
        $keys[$offset] = $agreement->id;
    }

    $this->artisan('agreements:send-reminders')->assertSuccessful();
    $this->artisan('agreements:send-reminders')->assertSuccessful();

    Mail::assertSent(FieldNotice::class, 3);
    expect(DB::table('notification_logs')->where('dedupe_key', 'agreement:'.$keys[90].':reminder:90')->where('status', 'sent')->count())->toBe(1)
        ->and(DB::table('notification_logs')->where('dedupe_key', 'agreement:'.$keys[60].':reminder:60')->where('status', 'sent')->count())->toBe(1)
        ->and(DB::table('notification_logs')->where('dedupe_key', 'agreement:'.$keys[30].':reminder:30')->where('status', 'sent')->count())->toBe(1)
        ->and(DB::table('notification_logs')->where('dedupe_key', 'like', 'agreement:'.$keys[120].':reminder:%')->count())->toBe(0)
        ->and(CompanyNotification::query()->where('kind', 'agreement_renewal')->count())->toBe(3);
});
