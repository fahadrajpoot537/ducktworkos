<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MyDayController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', WorkOrder::class);
        $user = $request->user();
        $company = $user instanceof User ? Company::query()->find($user->company_id) : null;

        if (! $user instanceof User || ! $company instanceof Company) {
            abort(404);
        }

        $start = CarbonImmutable::now($company->timezone)->startOfDay()->utc();
        $end = CarbonImmutable::now($company->timezone)->endOfDay()->utc();
        $query = WorkOrder::query()
            ->select(['id', 'ulid', 'number', 'title', 'status', 'scheduled_start_at', 'scheduled_end_at', 'customer_id'])
            ->with(['customer:id,name'])
            ->where('scheduled_start_at', '>=', $start)
            ->whereNotIn('status', ['canceled'])
            ->when(! $user->can('work-orders.view-all'), function ($jobs) use ($user): void {
                $jobs->whereHas('technicians', fn ($technicians) => $technicians->where('technicians.user_id', $user->id));
            })
            ->orderBy('scheduled_start_at');

        $today = (clone $query)->where('scheduled_start_at', '<', $end)->limit(50)->get();
        $upcoming = (clone $query)->where('scheduled_start_at', '>=', $end)->limit(20)->get();
        $map = fn (WorkOrder $order): array => [
            'ulid' => $order->ulid,
            'number' => $order->number,
            'title' => $order->title,
            'status' => $order->status->value,
            'customer' => $order->customer?->name,
            'scheduled_start_at' => $order->scheduled_start_at?->toIso8601String(),
        ];

        return Inertia::render('App/MyDay/Index', [
            'today' => $today->map($map)->values(),
            'upcoming' => $upcoming->map($map)->values(),
            'scan' => '/app/scan',
            'timezone' => $company->timezone,
        ]);
    }
}
