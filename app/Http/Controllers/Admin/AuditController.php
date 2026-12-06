<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Queries\Admin\AuditIndexQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AuditController extends Controller
{
    public function __invoke(Request $request, AuditIndexQuery $query): Response
    {
        return Inertia::render('Admin/Audit/Index', [
            'entries' => $query->paginate($request)->through(fn (Activity $record): array => [
                'event' => $record->event,
                'description' => $record->description,
                'created_at' => $record->created_at?->toIso8601String(),
            ]),
            'filters' => [
                'event' => $request->string('event')->toString(),
                'from' => $request->string('from')->toString(),
                'to' => $request->string('to')->toString(),
            ],
        ]);
    }
}
