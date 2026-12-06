<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EquipmentLabelController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $this->authorize('viewAny', Equipment::class);
        $ulids = array_slice(array_filter(explode(',', $request->string('ids')->toString())), 0, 50);
        $units = Equipment::query()
            ->select(['id', 'ulid', 'company_id', 'customer_id', 'location_id', 'unit_tag', 'manufacturer', 'model', 'qr_token'])
            ->with(['customer:id,name,company_id', 'location:id,label,company_id'])
            ->whereIn('ulid', $ulids)
            ->orderBy('manufacturer')
            ->get()
            ->map(fn (Equipment $unit): array => [
                'ulid' => $unit->ulid,
                'unit_tag' => $unit->getAttribute('unit_tag'),
                'manufacturer' => $unit->manufacturer,
                'model' => $unit->model,
                'customer' => $unit->customer?->name,
                'location' => $unit->location?->label,
                'code' => substr($unit->qr_token, 0, 8),
            ]);

        return Inertia::render('App/Equipment/Labels', [
            'labels' => $units,
        ]);
    }
}
