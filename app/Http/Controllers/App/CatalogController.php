<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\EquipmentTypeRequest;
use App\Http\Requests\App\RefrigerantTypeRequest;
use App\Models\EquipmentType;
use App\Models\RefrigerantType;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class CatalogController extends Controller
{
    public function equipmentTypes(): Response
    {
        $this->authorize('viewAny', EquipmentType::class);

        return Inertia::render('App/Settings/EquipmentTypes', [
            'types' => EquipmentType::query()
                ->orderBy('name')
                ->get(['ulid', 'name', 'slug', 'default_life_years', 'failure_threshold_count', 'failure_window_months', 'is_active'])
                ->map(fn (EquipmentType $type): array => [
                    'ulid' => $type->ulid,
                    'name' => $type->name,
                    'slug' => $type->slug,
                    'default_life_years' => $type->default_life_years,
                    'failure_threshold_count' => $type->failure_threshold_count,
                    'failure_window_months' => $type->failure_window_months,
                    'is_active' => $type->is_active,
                ]),
        ]);
    }

    public function storeEquipmentType(EquipmentTypeRequest $request, AuditLogger $audit): RedirectResponse
    {
        $type = EquipmentType::query()->create($request->safe()->except(['company_id']));
        $audit->log('equipment_types.created', 'Added an equipment type.', $type);

        return back()->with('success', 'Saved.');
    }

    public function updateEquipmentType(EquipmentTypeRequest $request, EquipmentType $equipmentType, AuditLogger $audit): RedirectResponse
    {
        $equipmentType->update($request->safe()->except(['company_id']));
        $audit->log('equipment_types.updated', 'Updated an equipment type.', $equipmentType);

        return back()->with('success', 'Saved.');
    }

    public function refrigerants(): Response
    {
        $this->authorize('viewAny', RefrigerantType::class);

        return Inertia::render('App/Settings/Refrigerants', [
            'types' => RefrigerantType::query()
                ->orderBy('name')
                ->get(['ulid', 'name', 'slug', 'is_phased_out', 'is_active'])
                ->map(fn (RefrigerantType $type): array => [
                    'ulid' => $type->ulid,
                    'name' => $type->name,
                    'slug' => $type->slug,
                    'is_phased_out' => $type->is_phased_out,
                    'is_active' => $type->is_active,
                ]),
        ]);
    }

    public function storeRefrigerant(RefrigerantTypeRequest $request, AuditLogger $audit): RedirectResponse
    {
        $type = RefrigerantType::query()->create($request->safe()->except(['company_id']));
        $audit->log('refrigerant_types.created', 'Added a refrigerant type.', $type);

        return back()->with('success', 'Saved.');
    }

    public function updateRefrigerant(RefrigerantTypeRequest $request, RefrigerantType $refrigerantType, AuditLogger $audit): RedirectResponse
    {
        $refrigerantType->update($request->safe()->except(['company_id']));
        $audit->log('refrigerant_types.updated', 'Updated a refrigerant type.', $refrigerantType);

        return back()->with('success', 'Saved.');
    }
}
