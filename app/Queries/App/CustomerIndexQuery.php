<?php

declare(strict_types=1);

namespace App\Queries\App;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class CustomerIndexQuery
{
    /**
     * @return LengthAwarePaginator<int, Customer>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        $search = addcslashes($request->string('search')->trim()->toString(), '%_\\');
        $sort = in_array($request->input('sort'), ['name', 'email', 'created_at'], true)
            ? (string) $request->input('sort')
            : 'name';
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';
        $status = $request->string('status')->toString();

        $query = Customer::query()
            ->select(['id', 'ulid', 'company_id', 'type', 'name', 'company_name', 'email', 'phone', 'status', 'customer_number', 'created_at'])
            ->withCount('locations')
            ->when($search !== '', fn ($inner) => $inner->where('search_name', 'like', strtolower($search).'%'))
            ->when($request->filled('type'), fn ($inner) => $inner->where('type', $request->string('type')->toString()));

        if ($status === 'archived') {
            $query->onlyTrashed();
        }

        return $query
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();
    }
}
