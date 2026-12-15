<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\EquipmentStatus;
use App\Enums\RoleName;
use App\Enums\ServiceEventType;
use App\Enums\SubscriptionStatus;
use App\Enums\TechnicianStatus;
use App\Models\Activity;
use App\Models\Company;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Billing\SeatCalculator;
use App\Services\Equipment\WarrantyStatus;
use App\Services\Operations\LosingJobs;
use App\Support\Authorization\PermissionCache;
use App\Support\Billing\Money;
use App\Support\Dates\CalendarDate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class CompanyDashboard
{
    public function __construct(
        private readonly DashboardCache $cache,
        private readonly SeatCalculator $seats,
        private readonly PermissionCache $permissions,
        private readonly LosingJobs $losingJobs,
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
            'operations' => $allows('equipment.view') ? $this->operations($company, $allows) : null,
            'over_budget' => $allows('profitability.view') ? $this->losingJobs->overBudget($company) : null,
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
                    'title' => 'Trial ends '.CalendarDate::format($subscription->trial_ends_at),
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
                'href' => '/app/equipment?status=needs_service',
            ];
        }

        if ($allows('equipment.view') && $counts['warranty_expiring'] > 0) {
            $items[] = [
                'title' => $counts['warranty_expiring'].' '.($counts['warranty_expiring'] === 1 ? 'warranty expires' : 'warranties expire').' soon',
                'detail' => 'Open the equipment list and review the dates.',
                'href' => '/app/equipment?warranty=expiring_soon',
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
            'amount' => $this->money($subscription->currency, $quote['total_cents']),
            'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
            'trial_ends_on' => CalendarDate::format($subscription->trial_ends_at),
            'period_end' => $subscription->current_period_end?->toIso8601String(),
            'renews_on' => CalendarDate::format($subscription->current_period_end),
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
     * @return list<array{title: string, detail: string, href: string}>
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
                    'href' => '/app/equipment/'.$equipment->ulid,
                ];
            })
            ->all());
    }

    /**
     * @param  callable(string): bool  $allows
     * @return array<string, mixed>
     */
    private function operations(Company $company, callable $allows): array
    {
        return [
            'schedule' => $this->schedule($company, $allows),
            'statuses' => $this->statuses(),
            'visits' => $this->visits($company, $allows('work-orders.view') ? '/app/work-orders' : '/app/equipment'),
            'warranties' => $this->warranties($company),
            'failures' => $this->failures(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function schedule(Company $company, callable $allows): array
    {
        $linkTechnicians = $allows('technicians.view');
        $timezone = $company->timezone !== '' ? $company->timezone : 'UTC';
        $start = Carbon::now($timezone)->startOfDay()->utc();
        $end = Carbon::now($timezone)->endOfDay()->utc();
        $events = EquipmentServiceEvent::query()
            ->with([
                'equipment:id,ulid,manufacturer,model,unit_tag',
                'technician:id,ulid,first_name,last_name',
            ])
            ->whereBetween('occurred_at', [$start, $end])
            ->orderBy('occurred_at')
            ->limit(40)
            ->get();
        $jobIds = [];

        foreach ($events as $event) {
            if ($event->getAttribute('source_type') === 'work_order' && is_numeric($event->getAttribute('source_id'))) {
                $jobIds[] = (int) $event->getAttribute('source_id');
            }
        }

        $jobUlids = $jobIds === []
            ? []
            : WorkOrder::query()->whereIn('id', $jobIds)->pluck('ulid', 'id')->all();

        /** @var array<int, array{initials: string, name: string, href: string|null, jobs: string, events: list<array{title: string, when: string, tone: string, href: string|null}>}> $rows */
        $rows = [];

        foreach ($events as $event) {
            $technician = $event->technician;
            $key = $technician instanceof Technician ? $technician->id : 0;

            if (! isset($rows[$key])) {
                $name = $technician instanceof Technician
                    ? trim($technician->first_name.' '.$technician->last_name)
                    : 'Unassigned';
                $rows[$key] = [
                    'initials' => $this->initials($name),
                    'name' => $name,
                    'href' => $technician instanceof Technician && $linkTechnicians ? '/app/technicians/'.$technician->ulid : null,
                    'jobs' => '0 visits',
                    'events' => [],
                ];
            }

            $equipment = $event->equipment;
            $title = trim((string) $event->summary);
            if ($title === '' && $equipment instanceof Equipment) {
                $title = trim($equipment->manufacturer.' '.($equipment->model ?? ''));
            }
            $jobUlid = $jobUlids[(int) $event->getAttribute('source_id')] ?? null;
            $rows[$key]['events'][] = [
                'title' => $title !== '' ? $title : 'Service visit',
                'when' => $event->occurred_at->timezone($timezone)->format('g:i A').' · '.$this->eventLabel($event->event_type),
                'tone' => $event->is_failure ? 'progress' : ($event->event_type === ServiceEventType::Maintenance ? 'done' : 'assigned'),
                'href' => is_string($jobUlid) ? '/app/work-orders/'.$jobUlid : ($equipment instanceof Equipment ? '/app/equipment/'.$equipment->ulid : null),
            ];
        }

        if ($linkTechnicians) {
            $known = array_keys($rows);
            Technician::query()
                ->where('status', TechnicianStatus::Active)
                ->orderBy('first_name')
                ->limit(8)
                ->get(['id', 'ulid', 'first_name', 'last_name'])
                ->each(function (Technician $technician) use (&$rows, $known): void {
                    if (in_array($technician->id, $known, true) || isset($rows[$technician->id])) {
                        return;
                    }
                    $name = trim($technician->first_name.' '.$technician->last_name);
                    $rows[$technician->id] = [
                        'initials' => $this->initials($name),
                        'name' => $name,
                        'href' => '/app/technicians/'.$technician->ulid,
                        'jobs' => '0 visits',
                        'events' => [],
                    ];
                });
        }

        foreach ($rows as $key => $row) {
            $count = count($row['events']);
            $rows[$key]['jobs'] = $count.' '.($count === 1 ? 'visit' : 'visits');
        }

        $unassigned = isset($rows[0]) ? count($rows[0]['events']) : 0;

        return [
            'href' => $allows('dispatch.view') ? '/app/dispatch' : ($allows('work-orders.view') ? '/app/work-orders' : '/app/equipment'),
            'rows' => array_values(array_slice($rows, 0, 8, true)),
            'unassigned' => $unassigned,
        ];
    }

    /**
     * @return array{total: int, href: string, items: list<array{label: string, count: int, color: string, href: string}>}
     */
    private function statuses(): array
    {
        $colors = [
            EquipmentStatus::Active->value => '#011441',
            EquipmentStatus::NeedsService->value => '#FCCA14',
            EquipmentStatus::Inactive->value => '#5E6E82',
        ];
        $labels = [
            EquipmentStatus::Active->value => 'Active',
            EquipmentStatus::NeedsService->value => 'Needs service',
            EquipmentStatus::Inactive->value => 'Inactive',
            EquipmentStatus::Decommissioned->value => 'Decommissioned',
            EquipmentStatus::Replaced->value => 'Replaced',
            EquipmentStatus::Retired->value => 'Retired',
        ];
        $counts = [];
        foreach (Equipment::query()->selectRaw('status, count(*) as total')->groupBy('status')->get() as $row) {
            $status = $row->status->value;
            $counts[$status] = (int) $row->getAttribute('total');
        }
        $items = [];
        $total = 0;

        foreach (EquipmentStatus::cases() as $status) {
            $count = $counts[$status->value] ?? 0;
            $total += $count;
            if ($count === 0) {
                continue;
            }
            $items[] = [
                'label' => $labels[$status->value],
                'count' => $count,
                'color' => $colors[$status->value] ?? '#E2EAF4',
                'href' => '/app/equipment?status='.$status->value,
            ];
        }

        return [
            'total' => $total,
            'href' => '/app/equipment',
            'items' => $items,
        ];
    }

    /**
     * @return array{href: string, months: list<int>}
     */
    private function visits(Company $company, string $href): array
    {
        $timezone = $company->timezone !== '' ? $company->timezone : 'UTC';
        $start = Carbon::now($timezone)->startOfMonth()->subMonths(11);
        $index = [];
        $months = array_fill(0, 12, 0);

        for ($month = 0; $month < 12; $month++) {
            $index[$start->copy()->addMonths($month)->format('Y-m')] = $month;
        }

        EquipmentServiceEvent::query()
            ->where('occurred_at', '>=', $start->copy()->utc())
            ->get(['occurred_at'])
            ->each(function (EquipmentServiceEvent $event) use ($timezone, $index, &$months): void {
                $key = $event->occurred_at->timezone($timezone)->format('Y-m');
                if (isset($index[$key])) {
                    $months[$index[$key]]++;
                }
            });

        $series = [];

        for ($month = 0; $month < 12; $month++) {
            $series[] = $months[$month] ?? 0;
        }

        return [
            'href' => $href,
            'months' => $series,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function warranties(Company $company): array
    {
        $timezone = $company->timezone !== '' ? $company->timezone : 'UTC';
        $today = Carbon::now($timezone)->toDateString();
        $day30 = Carbon::now($timezone)->addDays(30)->toDateString();
        $day60 = Carbon::now($timezone)->addDays(60)->toDateString();
        $day90 = Carbon::now($timezone)->addDays(90)->toDateString();
        $later = app(WarrantyStatus::class)->laterExpression();
        $dated = Equipment::query()->whereRaw($later.' is not null');
        $count = function (string $sql, array $bindings) use ($dated): int {
            return (clone $dated)->whereRaw($sql, $bindings)->count();
        };

        return [
            'href' => '/app/equipment',
            'aging' => [
                ['label' => 'In force', 'count' => $count($later.' > ?', [$day30]), 'href' => '/app/equipment?warranty=active', 'yellow' => false],
                ['label' => 'Expiring in 30 days', 'count' => $count($later.' >= ? and '.$later.' <= ?', [$today, $day30]), 'href' => '/app/equipment?warranty=expiring_soon', 'yellow' => true],
                ['label' => 'Expiring in 31 to 60 days', 'count' => $count($later.' > ? and '.$later.' <= ?', [$day30, $day60]), 'href' => '/app/equipment?warranty=expiring_soon', 'yellow' => true],
                ['label' => 'Expired', 'count' => $count($later.' < ?', [$today]), 'href' => '/app/equipment?warranty=expired', 'yellow' => false],
            ],
            'windows' => [
                ['label' => '30 DAYS', 'count' => $count($later.' >= ? and '.$later.' <= ?', [$today, $day30]), 'href' => '/app/equipment?warranty=expiring_soon'],
                ['label' => '31–60', 'count' => $count($later.' > ? and '.$later.' <= ?', [$day30, $day60]), 'href' => '/app/equipment?warranty=expiring_soon'],
                ['label' => '61–90', 'count' => $count($later.' > ? and '.$later.' <= ?', [$day60, $day90]), 'href' => '/app/equipment?warranty=expiring_soon'],
            ],
            'visits' => EquipmentServiceEvent::query()->where('occurred_at', '>=', Carbon::now($timezone)->startOfMonth()->utc())->count(),
            'equipment' => Equipment::query()->count(),
        ];
    }

    /**
     * @return list<array{title: string, failures: int, href: string}>
     */
    private function failures(): array
    {
        return array_values(Equipment::query()
            ->withCount(['events as failures_count' => fn ($query) => $query->where('is_failure', true)])
            ->whereHas('events', fn ($query) => $query->where('is_failure', true))
            ->orderByDesc('failures_count')
            ->limit(5)
            ->get(['id', 'ulid', 'manufacturer', 'model', 'unit_tag'])
            ->map(function (Equipment $equipment): array {
                $name = trim(($equipment->unit_tag ? $equipment->unit_tag.' · ' : '').$equipment->manufacturer.' '.($equipment->model ?? ''));
                $failures = (int) $equipment->getAttribute('failures_count');

                return [
                    'title' => $name !== '' ? $name : 'Equipment',
                    'failures' => $failures,
                    'href' => '/app/equipment/'.$equipment->ulid,
                ];
            })
            ->all());
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = '';

        foreach ($parts as $part) {
            if ($part !== '') {
                $letters .= strtoupper(substr($part, 0, 1));
            }
        }

        return $letters !== '' ? substr($letters, 0, 2) : 'NA';
    }

    private function eventLabel(ServiceEventType $type): string
    {
        return match ($type) {
            ServiceEventType::Installed => 'Installed',
            ServiceEventType::Visit => 'Visit',
            ServiceEventType::Repair => 'Repair',
            ServiceEventType::Maintenance => 'Maintenance',
            ServiceEventType::RefrigerantLog => 'Refrigerant log',
            ServiceEventType::WarrantyClaim => 'Warranty claim',
            ServiceEventType::Note => 'Note',
            ServiceEventType::Moved => 'Moved',
            ServiceEventType::StatusChanged => 'Status changed',
            ServiceEventType::Replaced => 'Replaced',
            ServiceEventType::FlagChanged => 'Flag changed',
            ServiceEventType::Correction => 'Correction',
        };
    }

    private function money(string $currency, int $cents): string
    {
        return Money::ofCents($cents)->format(strtoupper($currency));
    }
}
