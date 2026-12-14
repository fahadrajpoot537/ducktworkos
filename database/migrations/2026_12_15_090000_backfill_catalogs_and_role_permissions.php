<?php

declare(strict_types=1);

use App\Actions\Companies\ProvisionCompany;
use App\Models\Company;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $provision = app(ProvisionCompany::class);

        Company::withTrashed()->orderBy('id')->each(function (Company $company) use ($provision): void {
            $provision->ensureRolePermissions($company);
            $provision->backfillCatalogs($company);
        });
    }

    public function down(): void
    {
        // Catalog rows and granted permissions stay. Removing them would empty companies that already use them.
    }
};
