<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\CompanyNotification;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CompanyNotificationController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CompanyNotification::class);
        $status = $request->string('status')->toString();
        if (! in_array($status, ['all', 'sent', 'failed', 'queued', 'skipped'], true)) {
            $status = 'all';
        }

        $rows = CompanyNotification::query()
            ->select(['id', 'kind', 'recipient', 'status', 'error', 'created_at'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('App/Notifications/Index', [
            'notifications' => $rows->through(fn (CompanyNotification $row): array => [
                'kind' => $row->kind,
                'recipient' => $row->recipient,
                'status' => $row->status,
                'error' => $row->error,
                'at' => $row->created_at?->toIso8601String(),
            ]),
            'filters' => ['status' => $status],
        ]);
    }
}
