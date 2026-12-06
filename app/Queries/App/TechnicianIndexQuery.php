<?php

declare(strict_types=1);

namespace App\Queries\App;

use App\Models\Technician;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class TechnicianIndexQuery
{
    /**
     * @return LengthAwarePaginator<int, Technician>
     */
    public function paginate(Request $request): LengthAwarePaginator
    {
        $search = $request->string('search')->trim()->toString();
        $sort = in_array($request->input('sort'), ['last_name', 'status', 'created_at'], true)
            ? (string) $request->input('sort')
            : 'last_name';
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        return Technician::query()
            ->select(['id', 'ulid', 'company_id', 'user_id', 'first_name', 'last_name', 'email', 'phone', 'employee_code', 'status', 'hired_at'])
            ->with('user:id,ulid,name')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('first_name', 'like', '%'.$search.'%')
                        ->orWhere('last_name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('employee_code', 'like', '%'.$search.'%');
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();
    }
}
