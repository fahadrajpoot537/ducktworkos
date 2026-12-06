<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Services\Equipment\WarrantyStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class DashboardCache
{
    /**
     * @return array{customers: int, locations: int, equipment: int, flagged: int, warranty_expiring: int, users: int, technicians: int, invitations: int}
     */
    public function counts(Company $company): array
    {
        /** @var array{customers: int, locations: int, equipment: int, flagged: int, warranty_expiring: int, users: int, technicians: int, invitations: int} $counts */
        $counts = Cache::remember($this->key($company), 60, function () use ($company): array {
            $warranty = app(WarrantyStatus::class);
            $today = Carbon::now($company->timezone)->toDateString();
            $until = Carbon::now($company->timezone)->addDays($warranty->soonDays($company))->toDateString();
            $later = $warranty->laterExpression();
            $row = DB::table('companies')
                ->where('id', $company->id)
                ->selectRaw(
                    '(select count(*) from customers where company_id = companies.id and deleted_at is null) as customers,
                    (select count(*) from locations where company_id = companies.id and deleted_at is null) as locations,
                    (select count(*) from equipment where company_id = companies.id and deleted_at is null) as equipment,
                    (select count(*) from equipment where company_id = companies.id and deleted_at is null and status = \'needs_service\') as flagged,
                    (select count(*) from equipment where company_id = companies.id and deleted_at is null and '.$later.' >= ? and '.$later.' <= ?) as warranty_expiring,
                    (select count(*) from users where company_id = companies.id and deleted_at is null) as users,
                    (select count(*) from technicians where company_id = companies.id and deleted_at is null and status = \'active\') as technicians,
                    (select count(*) from invitations where company_id = companies.id and accepted_at is null and revoked_at is null and expires_at > ?) as invitations',
                    [$today, $until, now()],
                )
                ->first();

            return [
                'customers' => (int) ($row->customers ?? 0),
                'locations' => (int) ($row->locations ?? 0),
                'equipment' => (int) ($row->equipment ?? 0),
                'flagged' => (int) ($row->flagged ?? 0),
                'warranty_expiring' => (int) ($row->warranty_expiring ?? 0),
                'users' => (int) ($row->users ?? 0),
                'technicians' => (int) ($row->technicians ?? 0),
                'invitations' => (int) ($row->invitations ?? 0),
            ];
        });

        return $counts;
    }

    public function forget(int $companyId): void
    {
        Cache::forget('company:'.$companyId.':dashboard-counts-v2');
        $ulid = Company::query()->whereKey($companyId)->value('ulid');

        if (is_string($ulid) && $ulid !== '') {
            Cache::forget('company:'.$ulid.':dashboard-counts-v3');
        }
    }

    private function key(Company $company): string
    {
        return 'company:'.$company->ulid.':dashboard-counts-v3';
    }
}
