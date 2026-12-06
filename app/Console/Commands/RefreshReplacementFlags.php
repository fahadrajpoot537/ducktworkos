<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Equipment;
use App\Services\Equipment\ReplacementFlagRefresher;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

final class RefreshReplacementFlags extends Command
{
    protected $signature = 'equipment:refresh-flags';

    protected $description = 'Recompute replacement flags after equipment ages.';

    public function handle(ReplacementFlagRefresher $refresher, TenantContext $context): int
    {
        Equipment::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->chunkById(100, function ($units) use ($refresher, $context): void {
                foreach ($units as $unit) {
                    $companyId = $unit->getAttributes()['company_id'] ?? null;

                    if (! is_numeric($companyId)) {
                        continue;
                    }

                    $context->set((int) $companyId);
                    $refresher->refresh($unit);
                }
            });

        $context->forget();
        $this->info('Replacement flags refreshed.');

        return self::SUCCESS;
    }
}
