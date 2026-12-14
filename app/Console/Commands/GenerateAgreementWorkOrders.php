<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\ServiceAgreement;
use App\Models\User;
use App\Services\Operations\AgreementWorkflow;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

final class GenerateAgreementWorkOrders extends Command
{
    protected $signature = 'agreements:generate-work-orders';

    protected $description = 'Create work orders for agreement visits that are due, and mark overdue visits missed.';

    public function handle(AgreementWorkflow $workflow, TenantContext $context): int
    {
        $previous = $context->id();

        Company::query()->orderBy('id')->chunkById(50, function ($companies) use ($workflow, $context): void {
            foreach ($companies as $company) {
                $context->set($company->id);
                $actor = User::query()->where('company_id', $company->id)->orderBy('id')->first();

                if (! $actor instanceof User) {
                    continue;
                }

                ServiceAgreement::query()
                    ->where('status', 'active')
                    ->orderBy('id')
                    ->chunkById(50, function ($agreements) use ($workflow, $actor): void {
                        foreach ($agreements as $agreement) {
                            $workflow->generateDueWorkOrders($agreement, $actor);
                        }
                    });
            }
        });

        $context->set($previous);

        return self::SUCCESS;
    }
}
