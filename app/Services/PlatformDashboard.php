<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CompanyStatus;
use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TechnicianStatus;
use Illuminate\Support\Facades\DB;

final class PlatformDashboard
{
    /**
     * @return array{
     *     metrics: array{companies: int, active: int, trial: int, suspended: int, plans: int, subscriptions: int, open_invoices: int, open_cents: int, seats: int, users: int, trials_ending: int},
     *     subscriptions: array{trialing: int, active: int, past_due: int, grace: int, suspended: int, canceled: int},
     *     aging: list<array{label: string, cents: int}>,
     *     revenue: list<array{month: string, cents: int}>,
     *     attention: list<array{title: string, detail: string, href: string}>
     * }
     */
    public function present(): array
    {
        $companies = $this->companies();
        $subscriptions = $this->subscriptions();
        $invoices = $this->invoices();

        return [
            'metrics' => [
                'companies' => $companies['total'],
                'active' => $companies['active'],
                'trial' => $companies['trial'],
                'suspended' => $companies['suspended'],
                'plans' => $this->plans(),
                'subscriptions' => $subscriptions['trialing'] + $subscriptions['active'] + $subscriptions['past_due'] + $subscriptions['grace'] + $subscriptions['suspended'] + $subscriptions['canceled'],
                'open_invoices' => $invoices['open_count'],
                'open_cents' => $invoices['open_cents'],
                'seats' => $this->seats(),
                'users' => $this->users(),
                'trials_ending' => $subscriptions['trials_ending'],
            ],
            'subscriptions' => [
                'trialing' => $subscriptions['trialing'],
                'active' => $subscriptions['active'],
                'past_due' => $subscriptions['past_due'],
                'grace' => $subscriptions['grace'],
                'suspended' => $subscriptions['suspended'],
                'canceled' => $subscriptions['canceled'],
            ],
            'aging' => $invoices['aging'],
            'revenue' => $this->revenue(),
            'attention' => $this->attention($companies['suspended'], $subscriptions, $invoices['open_count']),
        ];
    }

    /**
     * @return array{total: int, active: int, trial: int, suspended: int}
     */
    private function companies(): array
    {
        $row = DB::table('companies')
            ->whereNull('deleted_at')
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as active', [CompanyStatus::Active->value])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as trial', [CompanyStatus::Trial->value])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as suspended', [CompanyStatus::Suspended->value])
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'active' => (int) ($row->active ?? 0),
            'trial' => (int) ($row->trial ?? 0),
            'suspended' => (int) ($row->suspended ?? 0),
        ];
    }

    private function plans(): int
    {
        return (int) DB::table('plans')->whereNull('deleted_at')->where('is_active', true)->count();
    }

    /**
     * @return array{trialing: int, active: int, past_due: int, grace: int, suspended: int, canceled: int, trials_ending: int}
     */
    private function subscriptions(): array
    {
        $row = DB::table('subscriptions')
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as trialing', [SubscriptionStatus::Trialing->value])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as active', [SubscriptionStatus::Active->value])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as past_due', [SubscriptionStatus::PastDue->value])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as grace', [SubscriptionStatus::Grace->value])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as suspended', [SubscriptionStatus::Suspended->value])
            ->selectRaw('sum(case when status = ? then 1 else 0 end) as canceled', [SubscriptionStatus::Canceled->value])
            ->selectRaw(
                'sum(case when status = ? and trial_ends_at is not null and trial_ends_at <= ? then 1 else 0 end) as trials_ending',
                [SubscriptionStatus::Trialing->value, now()->addDays(7)],
            )
            ->first();

        return [
            'trialing' => (int) ($row->trialing ?? 0),
            'active' => (int) ($row->active ?? 0),
            'past_due' => (int) ($row->past_due ?? 0),
            'grace' => (int) ($row->grace ?? 0),
            'suspended' => (int) ($row->suspended ?? 0),
            'canceled' => (int) ($row->canceled ?? 0),
            'trials_ending' => (int) ($row->trials_ending ?? 0),
        ];
    }

    /**
     * @return array{open_count: int, open_cents: int, aging: list<array{label: string, cents: int}>}
     */
    private function invoices(): array
    {
        $now = now();
        $row = DB::table('billing_invoices')
            ->whereIn('status', [InvoiceStatus::Open->value, InvoiceStatus::Uncollectible->value])
            ->selectRaw('count(*) as open_count')
            ->selectRaw('coalesce(sum(total_cents), 0) as open_cents')
            ->selectRaw('coalesce(sum(case when due_at is null or due_at >= ? then total_cents else 0 end), 0) as current_cents', [$now])
            ->selectRaw('coalesce(sum(case when due_at < ? and due_at >= ? then total_cents else 0 end), 0) as days_30', [$now, $now->copy()->subDays(30)])
            ->selectRaw('coalesce(sum(case when due_at < ? and due_at >= ? then total_cents else 0 end), 0) as days_60', [$now->copy()->subDays(30), $now->copy()->subDays(60)])
            ->selectRaw('coalesce(sum(case when due_at < ? then total_cents else 0 end), 0) as days_older', [$now->copy()->subDays(60)])
            ->first();

        return [
            'open_count' => (int) ($row->open_count ?? 0),
            'open_cents' => (int) ($row->open_cents ?? 0),
            'aging' => [
                ['label' => 'Current', 'cents' => (int) ($row->current_cents ?? 0)],
                ['label' => '1 to 30 days', 'cents' => (int) ($row->days_30 ?? 0)],
                ['label' => '31 to 60 days', 'cents' => (int) ($row->days_60 ?? 0)],
                ['label' => '60+ days', 'cents' => (int) ($row->days_older ?? 0)],
            ],
        ];
    }

    /**
     * @return list<array{month: string, cents: int}>
     */
    private function revenue(): array
    {
        $start = now()->startOfMonth()->subMonths(11);
        $month = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', paid_at)"
            : "date_format(paid_at, '%Y-%m')";

        $rows = DB::table('billing_invoices')
            ->where('status', InvoiceStatus::Paid->value)
            ->where('paid_at', '>=', $start)
            ->selectRaw($month.' as month, coalesce(sum(total_cents), 0) as cents')
            ->groupBy(DB::raw($month))
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row->month] = (int) $row->cents;
        }

        $series = [];

        for ($offset = 0; $offset < 12; $offset++) {
            $key = $start->copy()->addMonths($offset)->format('Y-m');
            $series[] = [
                'month' => $key,
                'cents' => $counts[$key] ?? 0,
            ];
        }

        return $series;
    }

    private function seats(): int
    {
        return (int) DB::table('technicians')
            ->whereNull('deleted_at')
            ->where('status', TechnicianStatus::Active->value)
            ->count();
    }

    private function users(): int
    {
        return (int) DB::table('users')
            ->whereNull('deleted_at')
            ->whereNotNull('company_id')
            ->count();
    }

    /**
     * @param  array{trialing: int, active: int, past_due: int, grace: int, suspended: int, canceled: int, trials_ending: int}  $subscriptions
     * @return list<array{title: string, detail: string, href: string}>
     */
    private function attention(int $suspendedCompanies, array $subscriptions, int $openInvoices): array
    {
        $items = [];

        if ($suspendedCompanies > 0) {
            $items[] = [
                'title' => $suspendedCompanies.' '.($suspendedCompanies === 1 ? 'company is' : 'companies are').' suspended',
                'detail' => 'Review the company before restoring access.',
                'href' => '/admin/companies',
            ];
        }

        if ($subscriptions['trials_ending'] > 0) {
            $ending = $subscriptions['trials_ending'];
            $items[] = [
                'title' => $ending.' '.($ending === 1 ? 'trial ends' : 'trials end').' within 7 days',
                'detail' => 'Extend the trial or move the subscription to active.',
                'href' => '/admin/subscriptions',
            ];
        }

        $waiting = $subscriptions['past_due'] + $subscriptions['grace'];

        if ($waiting > 0) {
            $items[] = [
                'title' => $waiting.' '.($waiting === 1 ? 'subscription is' : 'subscriptions are').' past due',
                'detail' => 'A full payment moves it back to active.',
                'href' => '/admin/subscriptions',
            ];
        }

        if ($subscriptions['suspended'] > 0) {
            $locked = $subscriptions['suspended'];
            $items[] = [
                'title' => $locked.' '.($locked === 1 ? 'subscription is' : 'subscriptions are').' suspended',
                'detail' => 'Those workspaces stay locked until reactivation.',
                'href' => '/admin/subscriptions',
            ];
        }

        if ($openInvoices > 0) {
            $items[] = [
                'title' => $openInvoices.' open '.($openInvoices === 1 ? 'invoice' : 'invoices'),
                'detail' => 'Subscription invoices still waiting for payment.',
                'href' => '/admin/subscriptions',
            ];
        }

        return $items;
    }
}
