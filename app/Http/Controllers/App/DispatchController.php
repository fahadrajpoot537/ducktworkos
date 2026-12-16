<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Team\EnsureInvitedTechnician;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\DispatchMoveRequest;
use App\Models\Company;
use App\Models\Technician;
use App\Models\TechnicianAvailabilityRule;
use App\Models\TechnicianTimeOff;
use App\Models\WorkOrder;
use App\Services\Operations\WorkOrderStateMachine;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DispatchController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewDispatch', WorkOrder::class);
        $company = Company::query()->find(app(TenantContext::class)->id());

        if (! $company instanceof Company) {
            abort(404);
        }

        app(EnsureInvitedTechnician::class)->syncCurrent();
        $view = $request->string('view')->toString() === 'week' ? 'week' : 'day';
        $date = $request->string('date')->toString();

        try {
            $day = $date === '' ? CarbonImmutable::now($company->timezone) : CarbonImmutable::parse($date, $company->timezone);
        } catch (InvalidFormatException) {
            $day = CarbonImmutable::now($company->timezone);
        }

        $rangeStart = ($view === 'week' ? $day->startOfWeek() : $day->startOfDay())->utc();
        $rangeEnd = ($view === 'week' ? $day->endOfWeek() : $day->endOfDay())->utc();
        $technicians = Technician::query()->where('status', 'active')->orderBy('last_name')->get(['id', 'ulid', 'first_name', 'last_name']);
        $technicianIds = $technicians->pluck('id')->all();
        $timeOff = $technicianIds === []
            ? collect()
            : TechnicianTimeOff::query()
                ->whereIn('technician_id', $technicianIds)
                ->where('starts_at', '<', $rangeEnd)
                ->where('ends_at', '>', $rangeStart)
                ->get(['technician_id', 'starts_at', 'ends_at']);
        $rules = $technicianIds === []
            ? collect()
            : TechnicianAvailabilityRule::query()
                ->whereIn('technician_id', $technicianIds)
                ->get(['technician_id', 'weekday', 'start_time', 'end_time']);
        $jobs = WorkOrder::query()
            ->select(['id', 'ulid', 'number', 'title', 'status', 'customer_id', 'scheduled_start_at', 'scheduled_end_at'])
            ->where('scheduled_start_at', '>=', $rangeStart)
            ->where('scheduled_start_at', '<', $rangeEnd)
            ->with([
                'customer:id,name',
                'technicians' => fn ($query) => $query->select('technicians.id', 'technicians.ulid')->wherePivot('is_primary', true),
            ])
            ->orderBy('scheduled_start_at')
            ->get();
        $unassigned = WorkOrder::query()
            ->select(['id', 'ulid', 'number', 'title', 'status', 'scheduled_start_at', 'scheduled_end_at'])
            ->whereDoesntHave('technicians')
            ->whereIn('status', ['pending', 'assigned'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return Inertia::render('App/Dispatch/Index', [
            'view' => $view,
            'date' => $day->toDateString(),
            'timezone' => $company->timezone,
            'technicians' => $technicians->map(function (Technician $technician) use ($timeOff, $rules): array {
                return [
                    'ulid' => $technician->ulid,
                    'name' => $technician->first_name.' '.$technician->last_name,
                    'time_off' => $timeOff->where('technician_id', $technician->id)->map(fn (TechnicianTimeOff $off): array => [
                        'starts_at' => $off->starts_at->toIso8601String(),
                        'ends_at' => $off->ends_at->toIso8601String(),
                    ])->values(),
                    'hours' => $rules->where('technician_id', $technician->id)->map(fn (TechnicianAvailabilityRule $rule): array => [
                        'weekday' => $rule->weekday,
                        'start' => substr((string) $rule->start_time, 0, 5),
                        'end' => substr((string) $rule->end_time, 0, 5),
                    ])->values(),
                ];
            })->values(),
            'jobs' => $jobs->map(fn (WorkOrder $order): array => [
                'ulid' => $order->ulid,
                'number' => $order->number,
                'title' => $order->title,
                'status' => $order->status->value,
                'customer' => $order->customer?->name,
                'technician_ulid' => $order->technicians->first()?->ulid,
                'scheduled_start_at' => $order->scheduled_start_at?->toIso8601String(),
                'scheduled_end_at' => $order->scheduled_end_at?->toIso8601String(),
            ])->values(),
            'unassigned' => $unassigned->map(fn (WorkOrder $order): array => [
                'ulid' => $order->ulid,
                'number' => $order->number,
                'title' => $order->title,
                'status' => $order->status->value,
            ])->values(),
        ]);
    }

    public function move(DispatchMoveRequest $request, WorkOrder $workOrder, WorkOrderStateMachine $machine): RedirectResponse
    {
        $company = Company::query()->find(app(TenantContext::class)->id());
        $technician = Technician::query()->where('ulid', $request->validated('technician_ulid'))->firstOrFail();
        $actor = $request->user();

        if (! $company instanceof Company || $actor === null) {
            abort(404);
        }

        $warning = $machine->assign(
            $workOrder,
            [$technician->id],
            $technician->id,
            $actor,
            CarbonImmutable::parse((string) $request->validated('scheduled_start_at'), $company->timezone)->utc(),
            CarbonImmutable::parse((string) $request->validated('scheduled_end_at'), $company->timezone)->utc(),
        );

        return back()->with('success', $warning !== '' ? 'Saved. '.$warning : 'Saved.');
    }
}
