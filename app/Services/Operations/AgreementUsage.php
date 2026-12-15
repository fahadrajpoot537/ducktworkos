<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Models\Company;
use App\Models\ServiceAgreement;
use App\Services\SettingsResolver;
use Illuminate\Support\Facades\DB;

final class AgreementUsage
{
    public function __construct(private readonly SettingsResolver $settings) {}

    /**
     * @return array{labor_minutes: int, labor_hours: string, included_hours: string, material_cents: int, materials_cap_cents: int, labor_state: string, material_state: string}
     */
    public function forAgreement(ServiceAgreement $agreement): array
    {
        $company = Company::query()->find($agreement->company_id);
        $warn = $company instanceof Company ? $this->settings->integer($company, 'agreements.usage_warn_percent') : 80;
        $minutes = (int) DB::table('work_order_labor_entries')
            ->join('agreement_visits', function ($join): void {
                $join->on('agreement_visits.work_order_id', '=', 'work_order_labor_entries.work_order_id')
                    ->on('agreement_visits.company_id', '=', 'work_order_labor_entries.company_id');
            })
            ->where('agreement_visits.service_agreement_id', $agreement->id)
            ->whereNull('work_order_labor_entries.deleted_at')
            ->sum('work_order_labor_entries.minutes');
        $materials = (int) DB::table('work_order_material_entries')
            ->join('agreement_visits', function ($join): void {
                $join->on('agreement_visits.work_order_id', '=', 'work_order_material_entries.work_order_id')
                    ->on('agreement_visits.company_id', '=', 'work_order_material_entries.company_id');
            })
            ->where('agreement_visits.service_agreement_id', $agreement->id)
            ->whereNull('work_order_material_entries.deleted_at')
            ->selectRaw('coalesce(sum(round(quantity * unit_cost_cents)), 0) as total')
            ->value('total');
        $included = (string) $agreement->included_labor_hours;
        $hours = bcdiv((string) $minutes, '60', 2);

        return [
            'labor_minutes' => $minutes,
            'labor_hours' => $hours,
            'included_hours' => $included,
            'material_cents' => $materials,
            'materials_cap_cents' => $agreement->materials_cap_cents,
            'labor_state' => $this->state($hours, $included, $warn),
            'material_state' => $this->state((string) $materials, (string) $agreement->materials_cap_cents, $warn),
        ];
    }

    /**
     * @param  list<int>  $agreementIds
     * @return array<int, array{labor_state: string, material_state: string}>
     */
    public function statesFor(Company $company, array $agreementIds): array
    {
        if ($agreementIds === []) {
            return [];
        }

        $warn = $this->settings->integer($company, 'agreements.usage_warn_percent');
        $minutes = DB::table('work_order_labor_entries')
            ->join('agreement_visits', function ($join): void {
                $join->on('agreement_visits.work_order_id', '=', 'work_order_labor_entries.work_order_id')
                    ->on('agreement_visits.company_id', '=', 'work_order_labor_entries.company_id');
            })
            ->whereIn('agreement_visits.service_agreement_id', $agreementIds)
            ->whereNull('work_order_labor_entries.deleted_at')
            ->groupBy('agreement_visits.service_agreement_id')
            ->selectRaw('agreement_visits.service_agreement_id as agreement_id, coalesce(sum(work_order_labor_entries.minutes), 0) as minutes')
            ->pluck('minutes', 'agreement_id');
        $materials = DB::table('work_order_material_entries')
            ->join('agreement_visits', function ($join): void {
                $join->on('agreement_visits.work_order_id', '=', 'work_order_material_entries.work_order_id')
                    ->on('agreement_visits.company_id', '=', 'work_order_material_entries.company_id');
            })
            ->whereIn('agreement_visits.service_agreement_id', $agreementIds)
            ->whereNull('work_order_material_entries.deleted_at')
            ->groupBy('agreement_visits.service_agreement_id')
            ->selectRaw('agreement_visits.service_agreement_id as agreement_id, coalesce(sum(round(quantity * unit_cost_cents)), 0) as total')
            ->pluck('total', 'agreement_id');
        $caps = ServiceAgreement::query()->whereIn('id', $agreementIds)->get(['id', 'included_labor_hours', 'materials_cap_cents']);
        $states = [];

        foreach ($caps as $agreement) {
            $hours = bcdiv((string) (int) ($minutes[$agreement->id] ?? 0), '60', 2);
            $states[$agreement->id] = [
                'labor_state' => $this->state($hours, (string) $agreement->included_labor_hours, $warn),
                'material_state' => $this->state((string) (int) ($materials[$agreement->id] ?? 0), (string) $agreement->materials_cap_cents, $warn),
            ];
        }

        return $states;
    }

    private function state(string $used, string $cap, int $warnPercent): string
    {
        if (! is_numeric($used) || ! is_numeric($cap)) {
            return 'within';
        }

        if (bccomp($cap, '0', 2) !== 1) {
            return bccomp($used, '0', 2) === 1 ? 'over' : 'within';
        }

        if (bccomp($used, $cap, 2) === 1) {
            return 'over';
        }

        $limit = bcdiv(bcmul($cap, (string) $warnPercent, 2), '100', 2);

        return bccomp($used, $limit, 2) >= 0 ? 'near' : 'within';
    }
}
