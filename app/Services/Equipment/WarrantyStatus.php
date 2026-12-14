<?php

declare(strict_types=1);

namespace App\Services\Equipment;

use App\Enums\WarrantyState;
use App\Models\Company;
use App\Services\SettingsResolver;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class WarrantyStatus
{
    public function forDates(?CarbonInterface $parts, ?CarbonInterface $labor, CarbonInterface $now, string $timezone, int $soonDays): WarrantyState
    {
        $end = $this->later($parts, $labor);

        if (! $end instanceof CarbonInterface) {
            return WarrantyState::None;
        }

        $today = Carbon::parse($now)->timezone($timezone)->startOfDay();
        $expiry = Carbon::parse($end->toDateString(), $timezone)->endOfDay();

        if ($today->greaterThan($expiry)) {
            return WarrantyState::Expired;
        }

        if ($today->greaterThanOrEqualTo($expiry->copy()->startOfDay()->subDays($soonDays))) {
            return WarrantyState::ExpiringSoon;
        }

        return WarrantyState::Active;
    }

    public function soonDays(Company $company): int
    {
        return app(SettingsResolver::class)->integer($company, 'equipment.warranty_expiring_days');
    }

    public function laterExpression(): string
    {
        $function = DB::connection()->getDriverName() === 'sqlite' ? 'max' : 'greatest';

        return $function.'(coalesce(warranty_parts_expires_on, warranty_labor_expires_on, warranty_expiry), coalesce(warranty_labor_expires_on, warranty_parts_expires_on, warranty_expiry))';
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function constrain(Builder $query, WarrantyState $state, string $today, string $until): void
    {
        $later = $this->laterExpression();

        if ($state === WarrantyState::None) {
            $query->whereRaw($later.' is null');

            return;
        }

        if ($state === WarrantyState::Expired) {
            $query->whereRaw($later.' < ?', [$today]);

            return;
        }

        if ($state === WarrantyState::ExpiringSoon) {
            $query->whereRaw($later.' >= ? and '.$later.' <= ?', [$today, $until]);

            return;
        }

        $query->whereRaw($later.' > ?', [$until]);
    }

    private function later(?CarbonInterface $left, ?CarbonInterface $right): ?CarbonInterface
    {
        if (! $left instanceof CarbonInterface) {
            return $right;
        }

        if (! $right instanceof CarbonInterface) {
            return $left;
        }

        return $left->greaterThan($right) ? $left : $right;
    }
}
