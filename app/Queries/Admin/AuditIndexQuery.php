<?php

declare(strict_types=1);

namespace App\Queries\Admin;

use App\Models\Activity;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class AuditIndexQuery
{
    /**
     * @return LengthAwarePaginator<int, Activity>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        return Activity::query()
            ->select(['id', 'log_name', 'description', 'event', 'company_id', 'causer_id', 'causer_type', 'created_at'])
            ->when($request->filled('event'), fn ($query) => $query->where('event', $request->string('event')->toString()))
            ->when($request->filled('company_id'), fn ($query) => $query->where('company_id', $request->integer('company_id')))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('created_at', '>=', $request->string('from')->toString()))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('created_at', '<=', $request->string('to')->toString()))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();
    }
}
