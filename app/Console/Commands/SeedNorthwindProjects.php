<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\WorkOrderStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Project;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Operations\CommercialDocuments;
use App\Services\Operations\ProjectWorkflow;
use App\Services\Operations\WorkOrderFactory;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

final class SeedNorthwindProjects extends Command
{
    protected $signature = 'projects:seed-northwind';

    protected $description = 'Seed one Northwind project and one losing job. Other companies are left alone.';

    public function handle(ProjectWorkflow $projects, WorkOrderFactory $orders, CommercialDocuments $documents): int
    {
        $company = Company::query()->where('slug', 'northwind-mechanical')->first();

        if (! $company instanceof Company) {
            $this->info('Northwind is not in this database.');

            return self::SUCCESS;
        }

        app(TenantContext::class)->set($company->id);
        $actor = User::query()->where('email', 'admin@northwind.test')->first();
        $customer = Customer::query()->orderBy('id')->first();
        $location = $customer instanceof Customer ? Location::query()->where('customer_id', $customer->id)->first() : null;

        if (! $actor instanceof User || ! $customer instanceof Customer || ! $location instanceof Location) {
            $this->error('Northwind is missing its admin, a customer, or a location.');

            return self::FAILURE;
        }

        if (! Project::query()->where('title', 'Rooftop replacement')->exists()) {
            $project = $projects->createManual($company, $customer, $location, 'Rooftop replacement', 'Replace the failed rooftop unit.', null, null, $actor);
            $estimate = $projects->addEstimate($project, [[
                'category' => 'equipment',
                'description' => 'Rooftop unit',
                'quantity' => '1',
                'unit_cost_cents' => 80000,
                'unit_price_cents' => 100000,
                'markup_bps' => 0,
            ]], 0);
            $projects->approveEstimate($estimate, 'Avery Cole');
            $phase = $projects->addPhase($project, 'Replacement', 1, now()->toDateString(), now()->addDays(14)->toDateString(), 100000, 'in_progress', 40);
            $projects->addMilestone($project, $phase, 'Unit set', 1, now()->addDays(7)->toDateString(), 60000, 'planned', 0, true);
            $deposit = $projects->requestDeposit($project, 20000, true);
            $projects->receiveDeposit($deposit, 'check', 'NW-DEP-1');
            $change = $projects->addChangeOrder($project, 'Crane day', 5000);
            $projects->approveChangeOrder($change, 'Avery Cole');
            $projects->recordCost($project, 'equipment', 'Unit and crane', '1', 120000, now()->toDateString(), null, null, $phase->id);
            $this->info('Created '.$project->number.'.');
        }

        if (! WorkOrder::query()->where('title', 'Losing repair')->exists()) {
            $type = WorkOrderType::query()->where('slug', 'repair')->first();
            $priority = WorkOrderPriority::query()->where('slug', 'normal')->first();
            $technician = Technician::query()->orderBy('id')->first();

            if (! $type instanceof WorkOrderType || ! $priority instanceof WorkOrderPriority || ! $technician instanceof Technician) {
                $this->error('Northwind is missing a repair type, a priority, or a technician.');

                return self::FAILURE;
            }

            $order = $orders->create($company, $customer, $location, null, [], $type, $priority, 'Losing repair', 'The return visit cost more than the bill.', null, null, $actor);
            $order->setAttribute('status', WorkOrderStatus::Completed);
            $order->save();
            $labor = new WorkOrderLaborEntry([
                'minutes' => 60,
                'hourly_rate_cents' => 15000,
                'billable' => false,
                'description' => 'Unbilled callback',
            ]);
            $labor->setAttribute('work_order_id', $order->id);
            $labor->setAttribute('technician_id', $technician->id);
            $labor->save();
            $billed = new WorkOrderLaborEntry([
                'minutes' => 30,
                'hourly_rate_cents' => 6000,
                'billable' => true,
                'description' => 'Short repair',
            ]);
            $billed->setAttribute('work_order_id', $order->id);
            $billed->setAttribute('technician_id', $technician->id);
            $billed->save();
            $documents->invoiceWorkOrder($order);
            $this->info('Created '.$order->number.'.');
        }

        return self::SUCCESS;
    }
}
