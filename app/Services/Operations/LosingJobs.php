<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Models\Company;
use App\Services\SettingsResolver;
use App\Support\Billing\Cents;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class LosingJobs
{
    public function __construct(private readonly SettingsResolver $settings) {}

    /**
     * @return list<array{kind: string, number: string, title: string, customer: string, customer_ulid: string, href: string, loss_cents: int, margin_percent: float|null}>
     */
    public function rows(Company $company): array
    {
        $version = (int) Cache::get($this->versionKey($company), 1);

        /** @var list<array{kind: string, number: string, title: string, customer: string, customer_ulid: string, href: string, loss_cents: int, margin_percent: float|null}> $rows */
        $rows = Cache::remember($this->dataKey($company, $version), 60, fn (): array => $this->query($company));

        return $rows;
    }

    /**
     * @return array{count: int, rows: list<array{ulid: string, number: string, title: string}>}
     */
    public function overBudget(Company $company): array
    {
        $percent = max(0, min(100, $this->settings->integer($company, 'projects.over_budget_threshold_percent')));
        $factor = 100 + $percent;
        $adjustments = DB::table('project_budget_adjustments')
            ->select('project_id', DB::raw('SUM(amount_delta_cents) as delta'))
            ->where('company_id', $company->id)
            ->groupBy('project_id');
        $costs = DB::table('project_cost_entries')
            ->select('project_id', DB::raw('SUM(total_cents) as total'))
            ->where('company_id', $company->id)
            ->whereNull('deleted_at')
            ->groupBy('project_id');
        $budget = '(projects.approved_budget_cents + COALESCE(adj.delta, 0))';
        $base = DB::table('projects')
            ->leftJoinSub($adjustments, 'adj', 'adj.project_id', '=', 'projects.id')
            ->leftJoinSub($costs, 'costs', 'costs.project_id', '=', 'projects.id')
            ->where('projects.company_id', $company->id)
            ->whereNull('projects.deleted_at')
            ->whereRaw($budget.' > 0')
            ->whereRaw('COALESCE(costs.total, 0) > ('.$budget.' * '.$factor.') / 100');
        $rows = (clone $base)->orderByDesc('projects.id')->limit(5)->get(['projects.ulid', 'projects.number', 'projects.title']);

        return [
            'count' => (clone $base)->count(),
            'rows' => array_values($rows->map(fn (object $row): array => [
                'ulid' => (string) $row->ulid,
                'number' => (string) $row->number,
                'title' => (string) $row->title,
            ])->all()),
        ];
    }

    public function forget(int $companyId): void
    {
        $ulid = Company::query()->whereKey($companyId)->value('ulid');

        if (! is_string($ulid) || $ulid === '') {
            return;
        }

        $key = 'company:'.$ulid.':jobs-losing-money-version';

        if (! Cache::has($key)) {
            Cache::forever($key, 2);

            return;
        }

        Cache::increment($key);
    }

    /**
     * @return list<array{kind: string, number: string, title: string, customer: string, customer_ulid: string, href: string, loss_cents: int, margin_percent: float|null}>
     */
    private function query(Company $company): array
    {
        $rows = array_merge($this->projects($company->id), $this->workOrders($company->id));
        usort($rows, static fn (array $left, array $right): int => $right['loss_cents'] <=> $left['loss_cents']);

        return $rows;
    }

    /**
     * @return list<array{kind: string, number: string, title: string, customer: string, customer_ulid: string, href: string, loss_cents: int, margin_percent: float|null}>
     */
    private function projects(int $companyId): array
    {
        $adjustments = DB::table('project_budget_adjustments')
            ->select('project_id', DB::raw('SUM(amount_delta_cents) as delta'))
            ->where('company_id', $companyId)
            ->groupBy('project_id');
        $costs = DB::table('project_cost_entries')
            ->select('project_id', DB::raw('SUM(total_cents) as total'))
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->groupBy('project_id');
        $billed = DB::table('service_invoices')
            ->select('project_id', DB::raw('SUM(total_cents) as billed'))
            ->where('company_id', $companyId)
            ->whereNotNull('project_id')
            ->where('status', '!=', 'void')
            ->groupBy('project_id');
        $basis = 'CASE WHEN COALESCE(billed.billed, 0) > 0 THEN billed.billed ELSE (projects.approved_budget_cents + COALESCE(adj.delta, 0)) END';
        $found = DB::table('projects')
            ->leftJoinSub($adjustments, 'adj', 'adj.project_id', '=', 'projects.id')
            ->leftJoinSub($costs, 'costs', 'costs.project_id', '=', 'projects.id')
            ->leftJoinSub($billed, 'billed', 'billed.project_id', '=', 'projects.id')
            ->join('customers', 'customers.id', '=', 'projects.customer_id')
            ->where('projects.company_id', $companyId)
            ->whereNull('projects.deleted_at')
            ->whereRaw($basis.' > 0')
            ->whereRaw('COALESCE(costs.total, 0) > '.$basis)
            ->get([
                'projects.ulid',
                'projects.number',
                'projects.title',
                'customers.name as customer',
                'customers.ulid as customer_ulid',
                DB::raw('COALESCE(costs.total, 0) as cost_cents'),
                DB::raw($basis.' as basis_cents'),
            ]);

        return array_values($found->map(function (object $row): array {
            $basis = (int) $row->basis_cents;
            $cost = (int) $row->cost_cents;

            return [
                'kind' => 'project',
                'number' => (string) $row->number,
                'title' => (string) $row->title,
                'customer' => (string) $row->customer,
                'customer_ulid' => (string) $row->customer_ulid,
                'href' => '/app/projects/'.$row->ulid,
                'loss_cents' => $cost - $basis,
                'margin_percent' => Cents::marginPercent($basis, $cost),
            ];
        })->all());
    }

    /**
     * @return list<array{kind: string, number: string, title: string, customer: string, customer_ulid: string, href: string, loss_cents: int, margin_percent: float|null}>
     */
    private function workOrders(int $companyId): array
    {
        $product = '(minutes * hourly_rate_cents)';
        $div = DB::getDriverName() === 'sqlite' ? $product.' / 60' : $product.' DIV 60';
        $labor = DB::table('work_order_labor_entries')
            ->select('work_order_id', DB::raw('SUM('.$div.' + CASE WHEN ('.$product.' % 60) >= 30 THEN 1 ELSE 0 END) as cost'))
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->groupBy('work_order_id');
        $cast = DB::getDriverName() === 'sqlite' ? 'INTEGER' : 'SIGNED';
        $materials = DB::table('work_order_material_entries')
            ->select('work_order_id', DB::raw('SUM(CAST(ROUND(unit_cost_cents * quantity) AS '.$cast.')) as cost'))
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->groupBy('work_order_id');
        $billed = DB::table('service_invoices')
            ->select('work_order_id', DB::raw('SUM(total_cents) as billed'))
            ->where('company_id', $companyId)
            ->whereNotNull('work_order_id')
            ->where('status', '!=', 'void')
            ->groupBy('work_order_id');
        $found = DB::table('work_orders')
            ->leftJoinSub($labor, 'labor', 'labor.work_order_id', '=', 'work_orders.id')
            ->leftJoinSub($materials, 'materials', 'materials.work_order_id', '=', 'work_orders.id')
            ->leftJoinSub($billed, 'billed', 'billed.work_order_id', '=', 'work_orders.id')
            ->join('customers', 'customers.id', '=', 'work_orders.customer_id')
            ->where('work_orders.company_id', $companyId)
            ->whereNull('work_orders.deleted_at')
            ->whereRaw('COALESCE(billed.billed, 0) > 0')
            ->whereRaw('(COALESCE(labor.cost, 0) + COALESCE(materials.cost, 0)) > COALESCE(billed.billed, 0)')
            ->get([
                'work_orders.ulid',
                'work_orders.number',
                'work_orders.title',
                'customers.name as customer',
                'customers.ulid as customer_ulid',
                DB::raw('(COALESCE(labor.cost, 0) + COALESCE(materials.cost, 0)) as cost_cents'),
                DB::raw('COALESCE(billed.billed, 0) as basis_cents'),
            ]);

        return array_values($found->map(function (object $row): array {
            $basis = (int) $row->basis_cents;
            $cost = (int) $row->cost_cents;

            return [
                'kind' => 'work_order',
                'number' => (string) $row->number,
                'title' => (string) $row->title,
                'customer' => (string) $row->customer,
                'customer_ulid' => (string) $row->customer_ulid,
                'href' => '/app/work-orders/'.$row->ulid,
                'loss_cents' => $cost - $basis,
                'margin_percent' => Cents::marginPercent($basis, $cost),
            ];
        })->all());
    }

    private function versionKey(Company $company): string
    {
        return 'company:'.$company->ulid.':jobs-losing-money-version';
    }

    private function dataKey(Company $company, int $version): string
    {
        return 'company:'.$company->ulid.':jobs-losing-money-v'.$version;
    }
}
