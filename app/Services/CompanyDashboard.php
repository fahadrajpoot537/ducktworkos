<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EquipmentStatus;
use App\Enums\RoleName;
use App\Enums\SubscriptionStatus;
use App\Models\Activity;
use App\Models\Company;
use App\Models\Equipment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\SeatCalculator;
use App\Support\Authorization\PermissionCache;
use Illuminate\Support\Facades\DB;

final class CompanyDashboard
{
    public function __construct(
        private readonly DashboardCache $cache,
        private readonly SeatCalculator $seats,
        private readonly PermissionCache $permissions,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(User $user, Company $company): array
    {
        $allowed = $this->permissions->namesFor($user);
        $allows = static fn (string $permission): bool => in_array($permission, $allowed, true);
        $counts = $this->cache->counts($company);

        return [
            'counts' => [
                'customers' => $allows('customers.view') ? $counts['customers'] : null,
                'locations' => $allows('locations.view') ? $counts['locations'] : null,
                'equipment' => $allows('equipment.view') ? $counts['equipment'] : null,
                'flagged' => $allows('equipment.view') ? $counts['flagged'] : null,
                'warranty_expiring' => $allows('equipment.view') ? $counts['warranty_expiring'] : null,
                'users' => $allows('users.manage') ? $counts['users'] : null,
                'technicians' => $allows('technicians.view') ? $counts['technicians'] : null,
                'invitations' => $allows('users.invite') ? $counts['invitations'] : null,
            ],
            'actions' => [
                'customer' => $allows('customers.create'),
                'technician' => $allows('technicians.create'),
                'invite' => $allows('users.invite'),
            ],
            'subscription' => $allows('subscription.view') ? $this->subscription($company) : null,
            'team' => $allows('users.manage') ? $this->team($company) : null,
            'activity' => $allows('audit.view') ? $this->activity($company) : null,
            'flags' => $allows('equipment.view') ? $this->flags() : null,
            'attention' => $this->attention($allows, $counts),
        ];
    }

    /**
     * @param  callable(string): bool  $allows
     * @param  array{customers: int, locations: int, equipment: int, flagged: int, warranty_expiring: int, users: int, technicians: int, invitations: int}  $counts
     * @return list<array{title: string, detail: string, href: string}>
     */
    private function attention(callable $allows, array $counts): array
    {
        $items = [];

        if ($allows('subscription.view')) {
            $subscription = Subscription::query()->latest('id')->first();

            if ($subscription instanceof Subscription && $subscription->status === SubscriptionStatus::Trialing && $subscription->trial_ends_at !== null) {
                $items[] = [
                    'title' => 'Trial ends '.$subscription->trial_ends_at->toDateString(),
                    'detail' => 'Request a plan to continue.',
                    'href' => '/app/settings/billing',
                ];
            }
        }

        if ($allows('users.invite') && $counts['invitations'] > 0) {
            $items[] = [
                'title' => $counts['invitations'].' open '.($counts['invitations'] === 1 ? 'invitation' : 'invitations'),
                'detail' => 'Waiting to be accepted.',
                'href' => '/app/users',
            ];
        }

        if ($allows('equipment.view') && $counts['flagged'] > 0) {
            $items[] = [
                'title' => $counts['flagged'].' equipment '.($counts['flagged'] === 1 ? 'record needs' : 'records need').' service',
                'detail' => 'Review the flagged equipment.',
                'href' => '/app/customers',
            ];
        }

        return $items;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function subscription(Company $company): ?array
    {
        $subscription = Subscription::query()->with('plan:id,name')->latest('id')->first();

        if (! $subscription instanceof Subscription) {
            return null;
        }

        $quote = $this->seats->quote($subscription, $this->seats->activeCount($company));

        return [
            'status' => $subscription->status->value,
            'plan' => $subscription->plan?->name,
            'currency' => $subscription->currency,
            'interval' => $subscription->interval->value,
            'total_cents' => $quote['total_cents'],
            'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
            'period_end' => $subscription->current_period_end?->toIso8601String(),
            'seats' => $quote,
        ];
    }

    /**
     * @return list<array{role: string, count: int}>
     */
    private function team(Company $company): array
    {
        $roles = config('permission.table_names.roles');
        $pivot = config('permission.table_names.model_has_roles');
        $teamKey = config('permission.column_names.team_foreign_key');
        $totals = [];

        if (is_string($roles) && is_string($pivot) && is_string($teamKey)) {
            $rows = DB::table($pivot)
                ->join($roles, $roles.'.id', '=', $pivot.'.role_id')
                ->where($pivot.'.'.$teamKey, $company->id)
                ->where($pivot.'.model_type', User::class)
                ->groupBy($roles.'.name')
                ->selectRaw($roles.'.name as name, count(*) as total')
                ->get();

            foreach ($rows as $row) {
                if (is_string($row->name ?? null)) {
                    $totals[$row->name] = (int) $row->total;
                }
            }
        }

        return array_map(fn (RoleName $role): array => [
            'role' => $role->label(),
            'count' => $totals[$role->value] ?? 0,
        ], RoleName::cases());
    }

    /**
     * @return list<array{description: string, created_at: string|null}>
     */
    private function activity(Company $company): array
    {
        return array_values(Activity::query()
            ->where('company_id', $company->id)
            ->latest('id')
            ->limit(5)
            ->get(['description', 'created_at'])
            ->map(fn (Activity $record): array => [
                'description' => (string) $record->description,
                'created_at' => $record->created_at?->toIso8601String(),
            ])
            ->all());
    }

    /**
     * @return list<array{title: string, detail: string}>
     */
    private function flags(): array
    {
        return array_values(Equipment::query()
            ->with('location:id,label')
            ->where(function ($query): void {
                $query->where('status', EquipmentStatus::NeedsService)
                    ->orWhereBetween('warranty_expiry', [now()->toDateString(), now()->addDays(45)->toDateString()]);
            })
            ->latest('id')
            ->limit(4)
            ->get()
            ->map(function (Equipment $equipment): array {
                $place = $equipment->location?->label;
                $name = trim($equipment->manufacturer.' '.($equipment->model ?? ''));
                $detail = $equipment->status === EquipmentStatus::NeedsService
                    ? 'Needs service.'
                    : 'Warranty expires '.($equipment->warranty_expiry?->toDateString() ?? 'soon').'.';

                return [
                    'title' => $place !== null && $place !== '' ? $name.' at '.$place : $name,
                    'detail' => $detail,
                ];
            })
            ->all());
    }
}
