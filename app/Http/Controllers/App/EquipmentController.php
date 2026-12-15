<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\ServiceEventType;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\EquipmentCorrectRequest;
use App\Http\Requests\App\EquipmentRequest;
use App\Models\Company;
use App\Models\CustomerContact;
use App\Models\Equipment;
use App\Models\EquipmentFile;
use App\Models\EquipmentServiceEvent;
use App\Models\EquipmentType;
use App\Models\Location;
use App\Models\Project;
use App\Models\RefrigerantType;
use App\Queries\App\EquipmentIndexQuery;
use App\Queries\App\EquipmentTimelineQuery;
use App\Services\Equipment\WarrantyStatus;
use App\Support\Audit\AuditLogger;
use App\Support\Equipment\ReplacementReasonText;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

    public function create(Request $request): Response
    {
        $this->authorize('create', Equipment::class);
        $customerUlid = $request->string('customer')->toString();
        $locationUlid = $request->string('location')->toString();

        $locations = Location::query()
            ->with('customer:id,ulid,name,company_id')
            ->when($customerUlid !== '', function ($query) use ($customerUlid): void {
                $query->whereHas('customer', fn ($customer) => $customer->where('ulid', $customerUlid));
            })
            ->orderBy('label')
            ->get(['id', 'ulid', 'label', 'customer_id', 'company_id']);

        $known = $locations->contains(fn (Location $row): bool => $row->ulid === $locationUlid);

        return Inertia::render('App/Equipment/Form', [
            'locations' => $locations->map(fn (Location $location): array => [
                'ulid' => $location->ulid,
                'label' => $location->label,
                'customer' => $location->customer?->name,
            ])->values(),
            'types' => $this->typeOptions(),
            'refrigerants' => $this->refrigerantOptions(),
            'location' => $known ? $locationUlid : '',
        ]);
    }

    public function store(EquipmentRequest $request, Location $location, AuditLogger $audit): RedirectResponse
    {
        $equipment = new Equipment($request->safe()->except(['equipment_type_ulid', 'refrigerant_type_ulid']));
        $equipment->location_id = $location->id;
        $this->applyCatalog($equipment, $request);
        $equipment->save();
        $audit->log('equipment.created', 'Created equipment.', $equipment);

        return to_route('app.equipment.show', $equipment)->with('success', 'Saved.');
    }

    public function show(Request $request, Equipment $equipment, WarrantyStatus $warranty, EquipmentTimelineQuery $timeline): Response
    {
        $this->authorize('view', $equipment);
        $equipment->load([
            'location:id,ulid,label,name,company_id,customer_id',
            'location.customer:id,ulid,name,company_id',
            'equipmentType:id,ulid,name,company_id',
            'refrigerantType:id,ulid,name,company_id',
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
                'project' => $this->linkedProject($equipment->id),
                'equipment_type_ulid' => $equipment->equipmentType?->ulid,
                'refrigerant_type_ulid' => $equipment->refrigerantType?->ulid,
            ],
            'types' => $this->typeOptions(),
            'refrigerants' => $this->refrigerantOptions(),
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
            'can_correct' => $request->user()?->can('correct', $equipment) === true,
        ]);
    }

    public function update(EquipmentRequest $request, Equipment $equipment, AuditLogger $audit): RedirectResponse
    {
        $equipment->fill($request->safe()->except(['equipment_type_ulid', 'refrigerant_type_ulid']));
        $this->applyCatalog($equipment, $request);
        $equipment->save();
        $audit->log('equipment.updated', 'Updated equipment.', $equipment);

        return back()->with('success', 'Saved.');
    }

    public function correct(EquipmentCorrectRequest $request, Equipment $equipment, AuditLogger $audit): RedirectResponse
    {
        $data = $request->safe()->only(['manufacturer', 'model', 'serial_number', 'tonnage', 'notes']);
        $actorId = $request->user()?->getKey();

        DB::transaction(function () use ($equipment, $data, $audit, $actorId): void {
            $equipment->fill($data);
            $equipment->save();
            $event = new EquipmentServiceEvent([
                'event_type' => ServiceEventType::Note->value,
                'occurred_at' => now(),
                'summary' => 'Nameplate updated.',
                'is_failure' => false,
            ]);
            $event->equipment_id = $equipment->id;
            $event->setAttribute('recorded_by', is_numeric($actorId) ? (int) $actorId : null);
            $event->save();
            $audit->log('equipment.nameplate_updated', 'Updated nameplate data.', $equipment, [
                'fields' => array_keys($data),
            ]);
        });

        return back()->with('success', 'Saved.');
    }

    public function destroy(Equipment $equipment, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('delete', $equipment);
        $locationUlid = $equipment->location()->value('ulid');
        $audit->log('equipment.deleted', 'Deleted equipment.', $equipment);
        $equipment->delete();

        return to_route('app.locations.show', ['location' => $locationUlid])->with('success', 'Equipment deleted.');
    }

    /**
     * @return list<array{ulid: string, name: string}>
     */
    private function typeOptions(): array
    {
        return array_values(EquipmentType::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['ulid', 'name', 'company_id'])
            ->map(fn (EquipmentType $type): array => [
                'ulid' => $type->ulid,
                'name' => $type->name,
            ])->all());
    }

    /**
     * @return list<array{ulid: string, name: string}>
     */
    private function refrigerantOptions(): array
    {
        return array_values(RefrigerantType::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['ulid', 'name', 'company_id'])
            ->map(fn (RefrigerantType $type): array => [
                'ulid' => $type->ulid,
                'name' => $type->name,
            ])->all());
    }

    private function applyCatalog(Equipment $equipment, EquipmentRequest $request): void
    {
        $typeUlid = $request->string('equipment_type_ulid')->toString();
        $refrigerantUlid = $request->string('refrigerant_type_ulid')->toString();

        if ($typeUlid !== '') {
            $type = EquipmentType::query()->where('ulid', $typeUlid)->first();

            if ($type instanceof EquipmentType) {
                $equipment->setAttribute('equipment_type_id', $type->id);
            }
        }

        if ($refrigerantUlid !== '') {
            $refrigerant = RefrigerantType::query()->where('ulid', $refrigerantUlid)->first();

            if ($refrigerant instanceof RefrigerantType) {
                $equipment->setAttribute('refrigerant_type_id', $refrigerant->id);
                $equipment->refrigerant_type = $refrigerant->name;
            }
        }
    }

    /**
     * @return array{ulid: string, number: string}|null
     */
    private function linkedProject(int $id): ?array
    {
        $project = Project::query()->where('source_equipment_id', $id)->first(['ulid', 'number']);

        return $project instanceof Project ? ['ulid' => $project->ulid, 'number' => $project->number] : null;
    }
}
