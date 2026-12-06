<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Services\PlatformDashboard;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function __invoke(PlatformDashboard $dashboard): Response
    {
        return Inertia::render('Admin/Dashboard', [
            ...$dashboard->present(),
            'registrations' => Inertia::defer(function (): array {
                $rows = DB::table('companies')
                    ->selectRaw('date(created_at) as day, count(*) as total')
                    ->where('created_at', '>=', now()->subDays(29)->startOfDay())
                    ->whereNull('deleted_at')
                    ->groupBy('day')
                    ->orderBy('day')
                    ->get();

                $counts = [];

                foreach ($rows as $row) {
                    $counts[(string) $row->day] = (int) $row->total;
                }

                $series = [];
                $start = now()->startOfDay()->subDays(29);

                for ($offset = 0; $offset < 30; $offset++) {
                    $day = $start->copy()->addDays($offset)->toDateString();
                    $series[] = [
                        'day' => $day,
                        'total' => $counts[$day] ?? 0,
                    ];
                }

                return $series;
            }),
            'activity' => Inertia::defer(fn (): array => Activity::query()
                ->select(['id', 'event', 'description', 'created_at'])
                ->latest('id')
                ->limit(8)
                ->get()
                ->map(fn (Activity $record): array => [
                    'event' => $record->event,
                    'description' => $record->description,
                    'created_at' => $record->created_at?->toIso8601String(),
                ])->all()),
        ]);
    }
}
