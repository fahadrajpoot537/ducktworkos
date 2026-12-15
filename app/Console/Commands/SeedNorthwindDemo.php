<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Companies\ProvisionCompany;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Operations\CommercialDocuments;
use App\Services\Operations\FieldEntryWriter;
use App\Services\Operations\WorkOrderFactory;
use App\Services\Operations\WorkOrderStateMachine;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

final class SeedNorthwindDemo extends Command
{
    protected $signature = 'northwind:seed-demo';

    protected $description = 'Add demo jobs, a quote, and an invoice for the local Northwind company only.';

    public function handle(
        TenantContext $context,
        WorkOrderFactory $orders,
        WorkOrderStateMachine $machine,
        CommercialDocuments $documents,
        ProvisionCompany $provision,
        FieldEntryWriter $entries,
    ): int {
        $company = Company::query()->where('slug', 'northwind-mechanical')->first();

        if (! $company instanceof Company) {
            $this->info('No local Northwind company. Nothing was seeded.');

            return self::SUCCESS;
        }

        $context->set($company->id);
        Mail::fake();
        $actor = User::query()->where('email', 'admin@northwind.test')->first();

        if (! $actor instanceof User) {
            $this->error('Northwind has no admin@northwind.test user.');

            return self::FAILURE;
        }

        $this->accountant($provision);
        $customer = Customer::query()->orderBy('id')->first();
        $location = $customer instanceof Customer ? Location::query()->where('customer_id', $customer->id)->orderBy('id')->first() : null;
        $type = WorkOrderType::query()->where('slug', 'installation')->first();
        $priority = WorkOrderPriority::query()->where('slug', 'normal')->first();
        $technician = Technician::query()->where('status', 'active')->orderBy('id')->first();

        if (! $customer instanceof Customer || ! $location instanceof Location || ! $type instanceof WorkOrderType || ! $priority instanceof WorkOrderPriority || ! $technician instanceof Technician) {
            $this->error('Northwind is missing a customer, location, job type, or technician.');

            return self::FAILURE;
        }

        $start = CarbonImmutable::now($company->timezone)->addDay()->setTime(9, 0)->utc();
        $end = $start->addHour();
        $completed = null;

        foreach (WorkOrderStatus::cases() as $status) {
            $title = 'Demo '.$status->value;

            if (WorkOrder::query()->where('title', $title)->exists()) {
                $completed = WorkOrder::query()->where('title', 'Demo completed')->first() ?? $completed;

                continue;
            }

            $order = $orders->create($company, $customer, $location, null, [], $type, $priority, $title, 'Demo job.', $start, $end, $actor, 'demo');

            if ($status !== WorkOrderStatus::Pending) {
                $machine->assign($order, [$technician->id], $technician->id, $actor, $start, $end);
            }

            if (in_array($status, [WorkOrderStatus::InProgress, WorkOrderStatus::Completed], true)) {
                $machine->start($order, $actor);
            }

            if ($status === WorkOrderStatus::OnHold) {
                $machine->hold($order, $actor, 'Waiting on a part.');
            }

            if ($status === WorkOrderStatus::Completed) {
                $machine->complete($order, $actor, 'Demo completion.', false, 'close');
                $completed = $order->fresh();
            }

            if ($status === WorkOrderStatus::Canceled) {
                $machine->cancel($order, $actor, 'Demo cancellation.');
            }
        }

        if ($completed instanceof WorkOrder && $completed->quotes()->doesntExist()) {
            $quote = $documents->createQuote($completed, [[
                'description' => 'Demo replacement',
                'quantity' => '1',
                'unit_price_cents' => 125000,
            ]], now()->addDays(14)->toDateString());
            $documents->sendQuote($quote);
        }

        if ($completed instanceof WorkOrder && $completed->serviceInvoices()->doesntExist()) {
            if ($completed->laborEntries()->doesntExist()) {
                $entries->labor($completed, $technician->id, 60, 'Demo labor', true, 'demo-labor-'.$completed->id, null);
            }
            $documents->invoiceWorkOrder($completed->fresh() ?? $completed);
        }

        $this->info('Northwind demo jobs, quote, and invoice are ready.');

        return self::SUCCESS;
    }

    private function accountant(ProvisionCompany $provision): void
    {
        $existing = User::query()->where('email', 'accountant@northwind.test')->first();

        if ($existing instanceof User) {
            return;
        }

        $user = new User([
            'name' => 'Avery Accounts',
            'email' => 'accountant@northwind.test',
            'password' => 'Ductworkos-demo-1',
            'status' => UserStatus::Active,
            'locale' => 'en',
        ]);
        $user->setAttribute('email_verified_at', now());
        $user->save();
        $provision->assign($user, RoleName::Accountant);
    }
}
