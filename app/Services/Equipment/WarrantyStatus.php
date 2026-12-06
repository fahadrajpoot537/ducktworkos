<?php

declare(strict_types=1);

namespace App\Services\Equipment;

use App\Enums\WarrantyState;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\PlatformSetting;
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
        $companyId = $company->getAttributes()['id'] ?? null;
        $override = is_numeric($companyId)
            ? CompanySetting::query()->withoutGlobalScopes()->where('company_id', (int) $companyId)->where('key', 'equipment.warranty_expiring_days')->first()
            : null;
        $raw = $override instanceof CompanySetting ? $override->getAttribute('value') : null;
        $days = is_string($raw) ? json_decode($raw, true) : $raw;

        if (is_array($days) && array_key_exists('days', $days) && is_numeric($days['days'])) {
            return (int) $days['days'];
        }

        return (int) PlatformSetting::get('equipment.warranty_expiring_days', '60');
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
