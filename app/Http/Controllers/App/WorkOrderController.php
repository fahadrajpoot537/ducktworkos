<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\WorkOrderRequest;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklist;
use App\Models\WorkOrderNote;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Operations\FieldEntryWriter;
use App\Services\Operations\WorkOrderFactory;
use App\Services\Operations\WorkOrderStateMachine;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class WorkOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', WorkOrder::class);
        $user = $this->user($request);
        $search = addcslashes($request->string('search')->trim()->toString(), '%_\\');
        $sort = $request->string('sort')->toString();
        $direction = $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc';
        $column = in_array($sort, ['number', 'status', 'scheduled_start_at'], true) ? $sort : 'id';

        $orders = WorkOrder::query()
            ->select(['id', 'ulid', 'number', 'title', 'status', 'scheduled_start_at', 'customer_id', 'work_order_type_id', 'work_order_priority_id', 'company_id'])
            ->with([
                'customer:id,name,company_id',
                'type:id,name,company_id',
                'priority:id,name,company_id',
            ])
            ->when(! $user->can('work-orders.view-all'), function ($query) use ($user): void {
                $query->whereHas('technicians', fn ($technicians) => $technicians->where('technicians.user_id', $user->id));
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('customer'), fn ($query) => $query->whereHas('customer', fn ($customer) => $customer->where('ulid', $request->string('customer')->toString())))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('number', 'like', $search.'%')
                        ->orWhere('title', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', '%'.$search.'%'));
                });
            })
            ->orderBy($column, $direction)
            ->paginate(25)
            ->withQueryString()
            ->through(fn (WorkOrder $order): array => [
                'ulid' => $order->ulid,
                'number' => $order->number,
                'title' => $order->title,
                'status' => $order->status->value,
                'scheduled_start_at' => $order->scheduled_start_at?->toIso8601String(),
                'customer' => $order->customer?->name,
                'type' => $order->type?->name,
                'priority' => $order->priority?->name,
            ]);

        return Inertia::render('App/WorkOrders/Index', [
            'orders' => $orders,
            'filters' => [
                'search' => $request->string('search')->toString(),
                'status' => $request->string('status')->toString(),
                'customer' => $request->string('customer')->toString(),
                'sort' => $column,
                'direction' => $direction,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', WorkOrder::class);

        return Inertia::render('App/WorkOrders/Form', [
            'customers' => Customer::query()->orderBy('name')->get(['ulid', 'name', 'company_id'])->map(fn (Customer $customer): array => [
                'ulid' => $customer->ulid,
                'name' => $customer->name,
            ])->values(),
            'locations' => Location::query()->with('customer:id,ulid,company_id')->orderBy('label')->get(['id', 'ulid', 'label', 'customer_id', 'company_id'])->map(function (Location $location): array {
                $owner = $location->customer;

                return [
                    'ulid' => $location->ulid,
                    'label' => $location->label,
                    'customer_ulid' => $owner instanceof Customer ? $owner->ulid : '',
                ];
            })->values(),
            'units' => Equipment::query()->with('location:id,ulid,company_id')->orderBy('manufacturer')->get(['id', 'ulid', 'manufacturer', 'model', 'unit_tag', 'location_id', 'company_id'])->map(function (Equipment $unit): array {
                $place = $unit->location;

                return [
                    'ulid' => $unit->ulid,
                    'label' => trim($unit->manufacturer.' '.($unit->model ?? '').' '.($unit->getAttribute('unit_tag') ?? '')),
                    'location_ulid' => $place instanceof Location ? $place->ulid : '',
                ];
            })->values(),
            'types' => WorkOrderType::query()->where('is_active', true)->orderBy('name')->get(['ulid', 'name'])->map(fn (WorkOrderType $type): array => [
                'ulid' => $type->ulid,
                'name' => $type->name,
            ])->values(),
            'priorities' => WorkOrderPriority::query()->where('is_active', true)->orderBy('rank')->get(['ulid', 'name'])->map(fn (WorkOrderPriority $priority): array => [
                'ulid' => $priority->ulid,
                'name' => $priority->name,
            ])->values(),
            'customer' => $request->string('customer')->toString(),
            'location' => $request->string('location')->toString(),
            'selected_equipment' => $request->string('equipment')->toString(),
        ]);
    }

    public function store(WorkOrderRequest $request, WorkOrderFactory $factory): RedirectResponse
    {
        $company = Company::query()->findOrFail(app(TenantContext::class)->id());
        $customer = Customer::query()->where('ulid', $request->string('customer_ulid')->toString())->firstOrFail();
        $location = Location::query()->where('ulid', $request->string('location_ulid')->toString())->firstOrFail();
        $equipmentUlid = $request->string('equipment_ulid')->toString();
        $equipment = $equipmentUlid !== '' ? Equipment::query()->where('ulid', $equipmentUlid)->firstOrFail() : null;
        $type = WorkOrderType::query()->where('ulid', $request->string('type_ulid')->toString())->firstOrFail();
        $priority = WorkOrderPriority::query()->where('ulid', $request->string('priority_ulid')->toString())->firstOrFail();
        $extra = Equipment::query()->whereIn('ulid', $request->input('equipment_ulids', []))->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        $order = $factory->create(
            $company,
            $customer,
            $location,
            $equipment,
            array_values($extra),
            $type,
            $priority,
            $request->string('title')->toString(),
            $request->string('description')->toString() ?: null,
            $this->companyTime($company, $request->string('scheduled_start_at')->toString()),
            $this->companyTime($company, $request->string('scheduled_end_at')->toString()),
            $this->user($request),
        );

        return to_route('app.work-orders.show', $order)->with('success', 'Saved.');
    }

    public function show(WorkOrder $workOrder): Response
    {
        $this->authorize('view', $workOrder);
        $workOrder->load([
            'customer:id,ulid,name,company_id',
            'location:id,ulid,label,company_id',
            'type:id,name,company_id',
            'priority:id,name,company_id',
            'technicians:id,ulid,first_name,last_name,company_id',
            'units:id,ulid,manufacturer,model,company_id',
            'checklists.items',
            'notes',
            'laborEntries',
            'materialEntries',
        ]);

        return Inertia::render('App/WorkOrders/Show', [
            'order' => [
                'ulid' => $workOrder->ulid,
                'number' => $workOrder->number,
                'title' => $workOrder->title,
                'description' => $workOrder->description,
                'status' => $workOrder->status->value,
                'summary' => $workOrder->completion_summary,
                'failure_found' => $workOrder->failure_found,
                'next_action' => $workOrder->recommended_next_action,
                'customer' => $workOrder->customer?->name,
                'location' => $workOrder->location?->label,
                'type' => $workOrder->type?->name,
                'priority' => $workOrder->priority?->name,
                'technicians' => $workOrder->technicians->map(function (Technician $technician): array {
                    $pivot = $technician->getRelation('pivot');

                    return [
                        'ulid' => $technician->ulid,
                        'name' => $technician->displayName(),
                        'primary' => $pivot instanceof Pivot && (bool) $pivot->getAttribute('is_primary'),
                    ];
                })->values(),
                'units' => $workOrder->units->map(fn (Equipment $unit): array => [
                    'ulid' => $unit->ulid,
                    'label' => trim($unit->manufacturer.' '.($unit->model ?? '')),
                ])->values(),
                'checklists' => $workOrder->checklists->map(fn (WorkOrderChecklist $list): array => [
                    'name' => $list->name,
                    'items' => $list->items->map(fn ($item): array => [
                        'ulid' => $item->ulid,
                        'label' => $item->label,
                        'type' => $item->item_type,
                        'required' => $item->is_required,
                        'done' => $item->completed_at !== null,
                    ])->values(),
                ])->values(),
                'notes' => $workOrder->notes->map(fn (WorkOrderNote $note): array => [
                    'body' => $note->body,
                    'visibility' => $note->visibility,
                    'at' => $note->created_at instanceof \Illuminate\Support\Carbon ? $note->created_at->toIso8601String() : '',
                ])->values(),
            ],
            'technicians' => Technician::query()->where('status', 'active')->orderBy('first_name')->get(['ulid', 'first_name', 'last_name'])->map(fn (Technician $technician): array => [
                'ulid' => $technician->ulid,
                'name' => $technician->displayName(),
            ])->values(),
            'actions' => \App\Models\RecommendedAction::query()->where('is_active', true)->orderBy('sort')->get(['slug', 'name'])->map(fn ($action): array => [
                'slug' => $action->slug,
                'name' => $action->name,
            ])->values(),
        ]);
    }

    public function assign(Request $request, WorkOrder $workOrder, WorkOrderStateMachine $machine): RedirectResponse
    {
        $this->authorize('assign', $workOrder);
        $data = $request->validate([
            'technician_ulid' => ['required', 'string', 'size:26'],
            'scheduled_start_at' => ['nullable', 'date'],
            'scheduled_end_at' => ['nullable', 'date'],
        ]);
        $technician = Technician::query()->where('ulid', $data['technician_ulid'])->firstOrFail();
        $company = Company::query()->findOrFail($workOrder->company_id);
        $warning = $machine->assign(
            $workOrder,
            [$technician->id],
            $technician->id,
            $this->user($request),
            $this->companyTime($company, (string) ($data['scheduled_start_at'] ?? '')),
            $this->companyTime($company, (string) ($data['scheduled_end_at'] ?? '')),
        );

        return back()->with('success', $warning !== '' ? 'Saved. '.$warning : 'Saved.');
    }

    public function start(Request $request, WorkOrder $workOrder, WorkOrderStateMachine $machine): RedirectResponse
    {
        $this->authorize('start', $workOrder);
        $machine->start($workOrder, $this->user($request));

        return back()->with('success', 'Saved.');
    }

    public function complete(Request $request, WorkOrder $workOrder, WorkOrderStateMachine $machine): RedirectResponse
    {
        $this->authorize('complete', $workOrder);
        $data = $request->validate([
            'completion_summary' => ['required', 'string', 'max:5000'],
            'failure_found' => ['required', 'boolean'],
            'recommended_next_action' => ['required', 'string', 'max:40'],
        ]);
        $machine->complete($workOrder, $this->user($request), $data['completion_summary'], (bool) $data['failure_found'], $data['recommended_next_action']);

        return back()->with('success', 'Saved.');
    }

    public function note(Request $request, WorkOrder $workOrder, FieldEntryWriter $writer): RedirectResponse
    {
        $this->authorize('addNote', $workOrder);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'visibility' => ['required', 'string', 'max:20'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);
        $writer->note($workOrder, $this->user($request), $data['body'], $data['visibility'], $data['client_uuid'] ?? null);

        return back()->with('success', 'Saved.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function companyTime(Company $company, string $value): ?CarbonImmutable
    {
        if ($value === '') {
            return null;
        }

        return CarbonImmutable::parse($value, $company->timezone)->utc();
    }
}
