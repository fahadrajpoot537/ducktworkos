<?php

declare(strict_types=1);

namespace App\Queries\App;

use App\Enums\EquipmentStatus;
use App\Enums\ReplacementFlag;
use App\Enums\WarrantyState;
use App\Models\Company;
use App\Models\Equipment;
use App\Services\Equipment\WarrantyStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

final class EquipmentIndexQuery
{
    public function __construct(private readonly WarrantyStatus $warranty) {}

    /**
     * @return LengthAwarePaginator<int, Equipment>
     */
    public function paginate(Request $request, Company $company): LengthAwarePaginator
    {
        $search = $this->escape($request->string('search')->trim()->toString());
        $sort = in_array($request->input('sort'), ['manufacturer', 'unit_tag', 'install_date', 'created_at'], true)
            ? (string) $request->input('sort')
            : 'manufacturer';
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';
        $today = Carbon::now($company->timezone)->toDateString();
        $until = Carbon::now($company->timezone)->addDays($this->warranty->soonDays($company))->toDateString();

        return Equipment::query()
            ->select([
                'id', 'ulid', 'company_id', 'customer_id', 'location_id', 'equipment_type_id',
                'unit_tag', 'manufacturer', 'model', 'serial_number', 'status', 'install_date',
                'warranty_expiry', 'warranty_parts_expires_on', 'warranty_labor_expires_on',
                'replacement_flag', 'replacement_reasons',
            ])
            ->with([
                'customer:id,ulid,name,company_id',
                'location:id,ulid,label,name,company_id',
                'equipmentType:id,name,company_id',
            ])
            ->withCount('files')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('serial_number', 'like', $search.'%')
                        ->orWhere('model', 'like', $search.'%')
                        ->orWhere('unit_tag', 'like', $search.'%')
                        ->orWhereHas('customer', fn (Builder $customer) => $customer->where('search_name', 'like', strtolower($search).'%'));
                });
            })
            ->when($request->filled('type'), fn (Builder $query) => $query->whereHas(
                'equipmentType',
                fn (Builder $type) => $type->where('ulid', $request->string('type')->toString()),
            ))
            ->when(
                $request->filled('status') && EquipmentStatus::tryFrom($request->string('status')->toString()) instanceof EquipmentStatus,
                fn (Builder $query) => $query->where('status', $request->string('status')->toString()),
            )
            ->when(
                $request->filled('flag') && ReplacementFlag::tryFrom($request->string('flag')->toString()) instanceof ReplacementFlag,
                fn (Builder $query) => $query->where('replacement_flag', $request->string('flag')->toString()),
            )
            ->when($request->filled('manufacturer'), fn (Builder $query) => $query->where('manufacturer', 'like', $this->escape($request->string('manufacturer')->trim()->toString()).'%'))
            ->when(
                WarrantyState::tryFrom($request->string('warranty')->toString()) instanceof WarrantyState,
                fn (Builder $query) => $this->warranty->constrain(
                    $query,
                    WarrantyState::from($request->string('warranty')->toString()),
                    $today,
                    $until,
                ),
            )
            ->orderBy($sort, $direction)
            ->paginate(15)
            ->withQueryString();
    }

    private function escape(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
