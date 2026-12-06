<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\EquipmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\LocationRequest;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class LocationController extends Controller
{
    public function store(LocationRequest $request, Customer $customer, AuditLogger $audit): RedirectResponse
    {
        $location = new Location($request->safe()->all());
        $location->customer_id = $customer->id;
        $location->save();
        $audit->log('locations.created', 'Created a location.', $location);

        return to_route('app.locations.show', $location)->with('success', 'Location created.');
    }

    public function show(Request $request, Location $location): Response
    {
        $this->authorize('view', $location);
        $notes = $request->user()?->can('viewAccessNotes', Location::class) === true ? $location->access_notes : null;
        $location->load('customer:id,ulid,name,company_id');

        $equipment = Equipment::query()
            ->select(['id', 'ulid', 'company_id', 'location_id', 'manufacturer', 'model', 'serial_number', 'tonnage', 'status'])
            ->where('location_id', $location->id)
            ->orderBy('manufacturer')
            ->paginate(15);

        return Inertia::render('App/Locations/Show', [
            'location' => [
                'ulid' => $location->ulid,
                'label' => $location->label,
                'address_line_1' => $location->address_line_1,
                'city' => $location->city,
                'region' => $location->region,
                'postal_code' => $location->postal_code,
                'access_notes' => $notes,
                'customer' => [
                    'ulid' => $location->customer?->ulid,
                    'name' => $location->customer?->name,
                ],
            ],
            'equipment' => $equipment->through(fn (Equipment $unit): array => [
                'ulid' => $unit->ulid,
                'manufacturer' => $unit->manufacturer,
                'model' => $unit->model,
                'serial_number' => $unit->serial_number,
                'tonnage' => $unit->tonnage,
                'status' => $unit->status->value,
            ]),
        ]);
    }

    public function update(LocationRequest $request, Location $location, AuditLogger $audit): RedirectResponse
    {
        $location->update($request->safe()->all());
        $audit->log('locations.updated', 'Updated a location.', $location);

        return back()->with('success', 'Location updated.');
    }

    public function destroy(Location $location, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('delete', $location);
        $active = Equipment::query()
            ->where('location_id', $location->id)
            ->whereNotIn('status', [
                EquipmentStatus::Inactive->value,
                EquipmentStatus::Decommissioned->value,
                EquipmentStatus::Replaced->value,
                EquipmentStatus::Retired->value,
            ])
            ->exists();

        if ($active) {
            throw ValidationException::withMessages([
                'location' => 'Move or decommission the active equipment before archiving this location.',
            ]);
        }

        $customerUlid = $location->customer()->value('ulid');
        $location->forceFill(['status' => 'archived'])->save();
        $audit->log('locations.archived', 'Archived a location.', $location);
        $location->delete();

        return to_route('app.customers.show', ['customer' => $customerUlid])->with('success', 'Location deleted.');
    }
}
