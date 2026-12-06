<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\TechnicianStatus;
use App\Models\Company;
use App\Models\PlatformSetting;
use App\Models\Scopes\CompanyScope;
use App\Models\Subscription;
use App\Models\Technician;
use App\Support\Billing\Money;
use Illuminate\Support\Facades\Cache;

final class SeatCalculator
{
    public function activeCount(Company $company): int
    {
        if (PlatformSetting::get('billing.seat_source', 'technicians') !== 'technicians') {
            return 0;
        }

        $key = 'company:'.$company->ulid.':seats';
        $cached = Cache::get($key);

        if (is_int($cached)) {
            return $cached;
        }

        $count = $this->countFromDatabase($company->id);
        Cache::put($key, $count, now()->addMinutes(10));

        return $count;
    }

    public function countFromDatabase(int $companyId): int
    {
        return Technician::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)
            ->where('status', TechnicianStatus::Active)
            ->count();
    }

    public function forget(Company $company): void
    {
        Cache::forget('company:'.$company->ulid.':seats');
    }

    /**
     * @return array{active: int, billable: int, total_cents: int, cap: int|null}
     */
    public function quote(Subscription $subscription, int $activeSeats): array
    {
        $billable = max($activeSeats, $subscription->min_seats_snapshot);
        $total = Money::ofCents($subscription->price_per_seat_cents_snapshot)->multiply($billable);

        return [
            'active' => $activeSeats,
            'billable' => $billable,
            'total_cents' => $total->cents,
            'cap' => $subscription->seatCap(),
        ];
    }
}
