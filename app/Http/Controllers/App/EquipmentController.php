<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\EquipmentRequest;
use App\Models\Company;
use App\Models\CustomerContact;
use App\Models\Equipment;
use App\Models\EquipmentFile;
use App\Models\Location;
use App\Queries\App\EquipmentIndexQuery;
use App\Queries\App\EquipmentTimelineQuery;
use App\Services\Equipment\WarrantyStatus;
use App\Support\Audit\AuditLogger;
use App\Support\Equipment\ReplacementReasonText;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

final class EquipmentController extends Controller
{
    public function index(Request $request, EquipmentIndexQuery $query, WarrantyStatus $warranty): Response
    {
        $this->authorize('viewAny', Equipment::class);
        $company = Company::query()->findOrFail(app(TenantContext::class)->id());
        $page = $query->paginate($request, $company);
        $soon = $warranty->soonDays($company);
        $now = Carbon::now($company->timezone);

        return Inertia::render('App/Equipment/Index', [
            'equipment' => $page->through(function (Equipment $unit) use ($warranty, $now, $company, $soon): array {
                $state = $warranty->forDates($unit->warranty_parts_expires_on ?? $unit->warranty_expiry, $unit->warranty_labor_expires_on, $now, $company->timezone, $soon);

                return [
                    'ulid' => $unit->ulid,
                    'unit_tag' => $unit->getAttribute('unit_tag'),
                    'manufacturer' => $unit->manufacturer,
                    'model' => $unit->model,
                    'serial_number' => $unit->serial_number,
                    'status' => $unit->status->value,
                    'replacement_flag' => (string) ($unit->getAttribute('replacement_flag') ?? 'none'),
                    'reasons' => ReplacementReasonText::lines(is_array($unit->replacement_reasons) ? $unit->replacement_reasons : []),
                    'warranty' => $state->value,
                    'customer' => $unit->customer?->name,
                    'location' => $unit->location?->label,
                    'type' => $unit->equipmentType?->name,
                    'files_count' => $unit->files_count,
                ];
            }),
            'filters' => [
                'search' => $request->string('search')->toString(),
                'status' => $request->string('status')->toString(),
                'flag' => $request->string('flag')->toString(),
                'warranty' => $request->string('warranty')->toString(),
                'type' => $request->string('type')->toString(),
                'manufacturer' => $request->string('manufacturer')->toString(),
            ],
        ]);
    }

    public function store(EquipmentRequest $request, Location $location, AuditLogger $audit): RedirectResponse
    {
        $equipment = new Equipment($request->safe()->all());
        $equipment->location_id = $location->id;
        $equipment->save();
        $audit->log('equipment.created', 'Created equipment.', $equipment);

        return to_route('app.equipment.show', $equipment)->with('success', 'Equipment added.');
    }

    public function show(Request $request, Equipment $equipment, WarrantyStatus $warranty, EquipmentTimelineQuery $timeline): Response
    {
        $this->authorize('view', $equipment);
        $equipment->load([
            'location:id,ulid,label,name,company_id,customer_id',
            'location.customer:id,ulid,name,company_id',
            'equipmentType:id,ulid,name,company_id',
        ]);
        $company = Company::query()->find($equipment->getAttributes()['company_id'] ?? null);
        $timezone = $company instanceof Company ? $company->timezone : 'UTC';
        $soon = $company instanceof Company ? $warranty->soonDays($company) : 60;
        $state = $warranty->forDates(
            $equipment->warranty_parts_expires_on ?? $equipment->warranty_expiry,
            $equipment->warranty_labor_expires_on,
            Carbon::now($timezone),
            $timezone,
            $soon,
        );

        return Inertia::render('App/Equipment/Show', [
            'equipment' => [
                'ulid' => $equipment->ulid,
                'unit_tag' => $equipment->getAttribute('unit_tag'),
                'manufacturer' => $equipment->manufacturer,
                'model' => $equipment->model,
                'serial_number' => $equipment->serial_number,
                'tonnage' => $equipment->tonnage,
                'refrigerant_type' => $equipment->refrigerant_type,
                'install_date' => $equipment->install_date?->toDateString(),
                'warranty_expiry' => $equipment->warranty_expiry?->toDateString(),
                'warranty_parts_expires_on' => $equipment->warranty_parts_expires_on?->toDateString(),
                'warranty_labor_expires_on' => $equipment->warranty_labor_expires_on?->toDateString(),
                'warranty' => $state->value,
                'qr_token' => $equipment->qr_token,
                'status' => $equipment->status->value,
                'replacement_flag' => (string) ($equipment->getAttribute('replacement_flag') ?? 'none'),
                'reasons' => ReplacementReasonText::lines(is_array($equipment->replacement_reasons) ? $equipment->replacement_reasons : []),
                'dismissed_until' => $equipment->flag_dismissed_until?->toDateString(),
                'notes' => $equipment->getAttribute('notes'),
                'location' => [
                    'ulid' => $equipment->location?->ulid,
                    'label' => $equipment->location?->label,
                ],
                'customer' => [
                    'ulid' => $equipment->location?->customer?->ulid,
                    'name' => $equipment->location?->customer?->name,
                ],
                'type' => $equipment->equipmentType?->name,
            ],
            'timeline' => Inertia::defer(fn (): array => $timeline->page($equipment, $request)),
            'files' => Inertia::defer(fn () => EquipmentFile::query()
                ->where('equipment_id', $equipment->id)
                ->get(['id', 'ulid', 'equipment_id', 'company_id', 'kind', 'original_name', 'mime', 'size_bytes'])
                ->map(fn (EquipmentFile $file): array => [
                    'ulid' => $file->ulid,
                    'kind' => $file->kind,
                    'original_name' => $file->original_name,
                    'mime' => $file->getAttribute('mime'),
                    'size_bytes' => $file->getAttribute('size_bytes'),
                ])->values()),
            'contacts' => Inertia::defer(function () use ($equipment) {
                $customerId = $equipment->getAttribute('customer_id') ?? $equipment->location?->customer_id;

                if (! is_numeric($customerId)) {
                    return [];
                }

                return CustomerContact::query()
                    ->where('customer_id', (int) $customerId)
                    ->get(['ulid', 'name', 'email', 'phone', 'is_billing_contact', 'primary_for_customer_id'])
                    ->map(fn (CustomerContact $contact): array => [
                        'ulid' => $contact->ulid,
                        'name' => $contact->name,
                        'email' => $contact->email,
                        'phone' => $contact->phone,
                        'primary' => $contact->getAttribute('primary_for_customer_id') !== null,
                    ])->values();
            }),
        ]);
    }

    public function update(EquipmentRequest $request, Equipment $equipment, AuditLogger $audit): RedirectResponse
    {
        $equipment->update($request->safe()->all());
        $audit->log('equipment.updated', 'Updated equipment.', $equipment);

        return back()->with('success', 'Equipment updated.');
    }

    public function destroy(Equipment $equipment, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('delete', $equipment);
        $locationUlid = $equipment->location()->value('ulid');
        $audit->log('equipment.deleted', 'Deleted equipment.', $equipment);
        $equipment->delete();

        return to_route('app.locations.show', ['location' => $locationUlid])->with('success', 'Equipment deleted.');
    }
}
