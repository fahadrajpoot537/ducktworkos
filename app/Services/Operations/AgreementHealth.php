<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Models\Company;
use App\Services\SettingsResolver;
use App\Support\Billing\Cents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class AgreementHealth
{
    public function __construct(private readonly SettingsResolver $settings) {}

    /**
     * @return array{scheduled: int, completed: int, completion_percent: float|null, contract_margin_percent: float|null, at_risk: int, value_cents: int, cost_cents: int}
     */
    public function forCompany(Company $company): array
    {
        /** @var array{scheduled: int, completed: int, completion_percent: float|null, contract_margin_percent: float|null, at_risk: int, value_cents: int, cost_cents: int} $payload */
        $payload = Cache::remember($this->key($company), 60, function () use ($company): array {
            return $this->calculate($company);
        });

        return $payload;
    }

    public function forget(int $companyId): void
    {
        $ulid = Company::query()->whereKey($companyId)->value('ulid');

        if (is_string($ulid) && $ulid !== '') {
            Cache::forget('company:'.$ulid.':agreement-health-v1');
        }
    }

    /**
     * @return array{scheduled: int, completed: int, completion_percent: float|null, contract_margin_percent: float|null, at_risk: int, value_cents: int, cost_cents: int}
     */
    private function calculate(Company $company): array
    {
        $visits = DB::table('agreement_visits')
            ->where('company_id', $company->id)
            ->selectRaw("sum(case when status = 'scheduled' then 1 else 0 end) as scheduled")
            ->selectRaw("sum(case when status = 'completed' then 1 else 0 end) as completed")
            ->selectRaw('count(*) as total')
            ->first();
        $scheduled = (int) ($visits->scheduled ?? 0);
        $completed = (int) ($visits->completed ?? 0);
        $total = (int) ($visits->total ?? 0);
        $value = (int) DB::table('service_agreements')
            ->where('company_id', $company->id)
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->sum('arr_cents');
        $labor = (int) DB::table('work_order_labor_entries')
            ->join('agreement_visits', function ($join): void {
                $join->on('agreement_visits.work_order_id', '=', 'work_order_labor_entries.work_order_id')
                    ->on('agreement_visits.company_id', '=', 'work_order_labor_entries.company_id');
            })
            ->join('service_agreements', 'service_agreements.id', '=', 'agreement_visits.service_agreement_id')
            ->where('agreement_visits.company_id', $company->id)
            ->where('service_agreements.status', 'active')
            ->whereNull('service_agreements.deleted_at')
            ->whereNull('work_order_labor_entries.deleted_at')
            ->selectRaw('coalesce(sum(round(minutes * hourly_rate_cents / 60)), 0) as total')
            ->value('total');
        $materials = (int) DB::table('work_order_material_entries')
            ->join('agreement_visits', function ($join): void {
                $join->on('agreement_visits.work_order_id', '=', 'work_order_material_entries.work_order_id')
                    ->on('agreement_visits.company_id', '=', 'work_order_material_entries.company_id');
            })
            ->join('service_agreements', 'service_agreements.id', '=', 'agreement_visits.service_agreement_id')
            ->where('agreement_visits.company_id', $company->id)
            ->where('service_agreements.status', 'active')
            ->whereNull('service_agreements.deleted_at')
            ->whereNull('work_order_material_entries.deleted_at')
            ->selectRaw('coalesce(sum(round(quantity * unit_cost_cents)), 0) as total')
            ->value('total');
        $buckets = $this->settings->integerList($company, 'agreements.renewal_buckets');
        $window = $buckets === [] ? 30 : min($buckets);
        $until = CarbonImmutable::now($company->timezone)->addDays($window)->toDateString();
        $today = CarbonImmutable::now($company->timezone)->toDateString();
        $atRisk = (int) DB::table('service_agreements')
            ->where('company_id', $company->id)
            ->whereNull('deleted_at')
            ->whereIn('status', ['active', 'expiring'])
            ->whereNotNull('renewal_date')
            ->whereDate('renewal_date', '>=', $today)
            ->whereDate('renewal_date', '<=', $until)
            ->count();

        return [
            'scheduled' => $scheduled,
            'completed' => $completed,
            'completion_percent' => $total === 0 ? null : round(($completed / $total) * 100, 1),
            'contract_margin_percent' => Cents::marginPercent($value, $labor + $materials),
            'at_risk' => $atRisk,
            'value_cents' => $value,
            'cost_cents' => $labor + $materials,
        ];
    }

    private function key(Company $company): string
    {
        return 'company:'.$company->ulid.':agreement-health-v1';
    }
}
