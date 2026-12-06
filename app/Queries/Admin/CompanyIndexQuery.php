<?php

declare(strict_types=1);

namespace App\Queries\Admin;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class CompanyIndexQuery
{
    /**
     * @return LengthAwarePaginator<int, Company>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        $search = $request->string('search')->trim()->toString();
        $sort = in_array($request->input('sort'), ['name', 'status', 'created_at'], true)
            ? (string) $request->input('sort')
            : 'created_at';
        $direction = $request->input('direction') === 'asc' ? 'asc' : 'desc';

        return Company::query()
            ->select(['id', 'ulid', 'name', 'slug', 'status', 'plan', 'trial_ends_at', 'created_at', 'deleted_at'])
            ->withCount('users')
            ->when($request->boolean('trashed'), fn ($query) => $query->onlyTrashed())
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();
    }
}
