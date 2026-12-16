<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Team\EnsureInvitedTechnician;
use App\Enums\WorkOrderStatus;
use App\Http\Controllers\App\Concerns\RespondsForFieldSync;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\WorkOrderAssignRequest;
use App\Http\Requests\App\WorkOrderCompleteRequest;
use App\Http\Requests\App\WorkOrderNoteRequest;
use App\Http\Requests\App\WorkOrderReasonRequest;
use App\Http\Requests\App\WorkOrderRequest;
use App\Http\Requests\App\WorkOrderUpdateRequest;
use App\Mail\FieldNotice;
use App\Models\Company;
use App\Models\CompanyNotification;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\Project;
use App\Models\Quote;
use App\Models\RecommendedAction;
use App\Models\ServiceInvoice;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklist;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderFile;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderMaterialEntry;
use App\Models\WorkOrderNote;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderStatusEvent;
use App\Models\WorkOrderType;
use App\Services\Operations\CompanyNotifier;
use App\Services\Operations\FieldEntryWriter;
use App\Services\Operations\WorkOrderFactory;
use App\Services\Operations\WorkOrderStateMachine;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class WorkOrderController extends Controller
{
    use RespondsForFieldSync;

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', WorkOrder::class);
        app(EnsureInvitedTechnician::class)->syncCurrent();
        $user = $this->user($request);
        $company = $this->currentCompany();
        $search = addcslashes($request->string('search')->trim()->toString(), '%_\\');
        $sort = $request->string('sort')->toString();
        $direction = $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc';
        $column = in_array($sort, ['number', 'title', 'status', 'scheduled_start_at'], true) ? $sort : 'id';
        $status = $request->string('status')->toString();
        $statuses = array_map(static fn (WorkOrderStatus $case): string => $case->value, WorkOrderStatus::cases());

        if (! in_array($status, $statuses, true)) {
            $status = '';
        }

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
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($request->filled('customer'), fn ($query) => $query->whereHas('customer', fn ($customer) => $customer->where('ulid', $request->string('customer')->toString())))
            ->when($request->filled('type'), fn ($query) => $query->whereHas('type', fn ($type) => $type->where('ulid', $request->string('type')->toString())))
            ->when($request->filled('priority'), fn ($query) => $query->whereHas('priority', fn ($priority) => $priority->where('ulid', $request->string('priority')->toString())))
            ->when($request->filled('technician'), fn ($query) => $query->whereHas('technicians', fn ($technicians) => $technicians->where('technicians.ulid', $request->string('technician')->toString())))
            ->when($request->filled('date_from'), function ($query) use ($request, $company): void {
                $start = $this->dayBoundary($company, $request->string('date_from')->toString(), true);

                if ($start instanceof CarbonImmutable) {
                    $query->where('scheduled_start_at', '>=', $start);
                }
            })
            ->when($request->filled('date_to'), function ($query) use ($request, $company): void {
                $end = $this->dayBoundary($company, $request->string('date_to')->toString(), false);

                if ($end instanceof CarbonImmutable) {
                    $query->where('scheduled_start_at', '<=', $end);
                }
            })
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
                'status' => $status,
                'customer' => $request->string('customer')->toString(),
                'technician' => $request->string('technician')->toString(),
                'type' => $request->string('type')->toString(),
                'priority' => $request->string('priority')->toString(),
                'date_from' => $request->string('date_from')->toString(),
                'date_to' => $request->string('date_to')->toString(),
                'sort' => $column,
                'direction' => $direction,
            ],
            'statuses' => $statuses,
            'customers' => $this->options(Customer::class, 'name'),
            'technicians' => Technician::query()->where('status', 'active')->orderBy('first_name')->get(['ulid', 'first_name', 'last_name'])->map(fn (Technician $technician): array => [
                'ulid' => $technician->ulid,
                'name' => $technician->displayName(),
            ])->values(),
            'types' => $this->options(WorkOrderType::class, 'name'),
            'priorities' => $this->options(WorkOrderPriority::class, 'name'),
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', WorkOrder::class);

        return Inertia::render('App/WorkOrders/Form', $this->formProps($request));
    }

    public function edit(Request $request, WorkOrder $workOrder): Response|RedirectResponse
    {
        $this->authorize('update', $workOrder);

        if (in_array($workOrder->status, [WorkOrderStatus::Completed, WorkOrderStatus::Canceled], true)) {
            return to_route('app.work-orders.show', $workOrder)->withErrors([
                'title' => 'This job can no longer be edited. Nothing was saved.',
            ]);
        }
        $company = $this->currentCompany();
        $workOrder->load(['customer:id,ulid,company_id', 'location:id,ulid,company_id', 'equipment:id,ulid,company_id', 'type:id,ulid,company_id', 'priority:id,ulid,company_id']);

        return Inertia::render('App/WorkOrders/Form', [
            ...$this->formProps($request),
            'order' => [
                'ulid' => $workOrder->ulid,
                'title' => $workOrder->title,
                'description' => $workOrder->description ?? '',
                'customer_ulid' => $workOrder->customer instanceof Customer ? $workOrder->customer->ulid : '',
                'location_ulid' => $workOrder->location instanceof Location ? $workOrder->location->ulid : '',
                'equipment_ulid' => $workOrder->equipment instanceof Equipment ? $workOrder->equipment->ulid : '',
                'type_ulid' => $workOrder->type instanceof WorkOrderType ? $workOrder->type->ulid : '',
                'priority_ulid' => $workOrder->priority instanceof WorkOrderPriority ? $workOrder->priority->ulid : '',
                'scheduled_start_at' => $this->localTime($workOrder->scheduled_start_at, $company),
                'scheduled_end_at' => $this->localTime($workOrder->scheduled_end_at, $company),
            ],
        ]);
    }

    public function store(WorkOrderRequest $request, WorkOrderFactory $factory): RedirectResponse
    {
        $company = $this->currentCompany();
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

    public function update(WorkOrderUpdateRequest $request, WorkOrder $workOrder, AuditLogger $audit): RedirectResponse
    {
        if (in_array($workOrder->status, [WorkOrderStatus::Completed, WorkOrderStatus::Canceled], true)) {
            throw ValidationException::withMessages([
                'title' => 'This job can no longer be edited. Nothing was saved.',
            ]);
        }

        $company = $this->currentCompany();
        $customer = Customer::query()->where('ulid', $request->string('customer_ulid')->toString())->firstOrFail();
        $location = Location::query()->where('ulid', $request->string('location_ulid')->toString())->firstOrFail();
        $equipmentUlid = $request->string('equipment_ulid')->toString();
        $equipment = $equipmentUlid !== '' ? Equipment::query()->where('ulid', $equipmentUlid)->firstOrFail() : null;
        $type = WorkOrderType::query()->where('ulid', $request->string('type_ulid')->toString())->firstOrFail();
        $priority = WorkOrderPriority::query()->where('ulid', $request->string('priority_ulid')->toString())->firstOrFail();
        $ids = Equipment::query()->whereIn('ulid', $request->input('equipment_ulids', []))->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        if ($equipment instanceof Equipment) {
            $ids[] = $equipment->id;
        }

        DB::transaction(function () use ($workOrder, $customer, $location, $type, $priority, $request, $company, $equipment, $ids, $audit): void {
            if ((int) $location->customer_id !== (int) $customer->id) {
                throw ValidationException::withMessages(['location' => 'That location does not belong to this customer. Nothing was saved.']);
            }

            foreach (array_unique($ids) as $id) {
                $unit = Equipment::query()->find($id);

                if (! $unit instanceof Equipment || (int) $unit->location_id !== (int) $location->id || (int) $unit->getAttribute('customer_id') !== (int) $customer->id) {
                    throw ValidationException::withMessages(['equipment' => 'Every unit on a job must be at the selected location. Nothing was saved.']);
                }
            }

            $workOrder->title = $request->string('title')->toString();
            $workOrder->description = $request->string('description')->toString() ?: null;
            $workOrder->setAttribute('customer_id', $customer->id);
            $workOrder->setAttribute('location_id', $location->id);
            $workOrder->setAttribute('equipment_id', $equipment?->id);
            $workOrder->setAttribute('work_order_type_id', $type->id);
            $workOrder->setAttribute('work_order_priority_id', $priority->id);
            $workOrder->setAttribute('scheduled_start_at', $this->companyTime($company, $request->string('scheduled_start_at')->toString()));
            $workOrder->setAttribute('scheduled_end_at', $this->companyTime($company, $request->string('scheduled_end_at')->toString()));
            $workOrder->save();
            $sync = [];

            foreach (array_unique($ids) as $id) {
                $sync[$id] = ['company_id' => $company->id];
            }

            $workOrder->units()->sync($sync);
            $audit->log('work_orders.updated', 'Work order '.$workOrder->number.' was updated.', $workOrder);
        });

        return to_route('app.work-orders.show', $workOrder)->with('success', 'Saved.');
    }

    public function show(Request $request, WorkOrder $workOrder): Response
    {
        $this->authorize('view', $workOrder);
        app(EnsureInvitedTechnician::class)->syncCurrent();
        $workOrder->load([
            'customer:id,ulid,name,company_id',
            'location:id,ulid,label,company_id',
            'equipment:id,ulid,manufacturer,model,company_id',
            'type:id,ulid,name,company_id',
            'priority:id,ulid,name,company_id',
            'technicians:id,ulid,first_name,last_name,company_id',
            'units:id,ulid,manufacturer,model,company_id',
            'checklists.items',
            'notes',
            'laborEntries.technician:id,first_name,last_name,company_id',
            'materialEntries',
            'files',
            'quotes',
            'serviceInvoices',
            'statusEvents',
        ]);
        $company = $this->currentCompany();
        $user = $this->user($request);
        $files = $workOrder->files;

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
                'cancel_reason' => $workOrder->cancel_reason,
                'scheduled_start_at' => $this->localTime($workOrder->scheduled_start_at, $company),
                'scheduled_end_at' => $this->localTime($workOrder->scheduled_end_at, $company),
                'customer' => $workOrder->customer?->name,
                'customer_ulid' => $workOrder->customer?->ulid,
                'location' => $workOrder->location?->label,
                'location_ulid' => $workOrder->location?->ulid,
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
                    'items' => $list->items->sortBy(fn (WorkOrderChecklistItem $item): int => (int) $item->getAttribute('sort'))->values()->map(function (WorkOrderChecklistItem $item) use ($files): array {
                        return [
                            'ulid' => $item->ulid,
                            'label' => $item->label,
                            'type' => $item->item_type,
                            'required' => $item->is_required,
                            'done' => $this->itemDone($item, $files),
                            'value_check' => $item->value_check === true,
                            'value_number' => $item->value_number,
                            'value_text' => $item->value_text,
                            'signer_name' => $item->signer_name,
                        ];
                    })->values(),
                ])->values(),
                'labor' => $workOrder->laborEntries->map(fn (WorkOrderLaborEntry $entry): array => [
                    'ulid' => $entry->ulid,
                    'minutes' => $entry->minutes,
                    'hourly_rate_cents' => $entry->hourly_rate_cents,
                    'billable' => $entry->billable,
                    'description' => $entry->description,
                    'technician' => $entry->technician?->displayName(),
                ])->values(),
                'materials' => $workOrder->materialEntries->map(fn (WorkOrderMaterialEntry $entry): array => [
                    'ulid' => $entry->ulid,
                    'description' => $entry->description,
                    'quantity' => $entry->quantity,
                    'unit_cost_cents' => $entry->unit_cost_cents,
                    'unit_price_cents' => $entry->unit_price_cents,
                    'billable' => $entry->billable,
                ])->values(),
                'notes' => $workOrder->notes->map(fn (WorkOrderNote $note): array => [
                    'body' => $note->body,
                    'visibility' => $note->visibility,
                    'at' => $note->created_at instanceof Carbon ? $note->created_at->toIso8601String() : '',
                ])->values(),
                'files' => $files->map(fn (WorkOrderFile $file): array => [
                    'ulid' => $file->ulid,
                    'kind' => $file->kind,
                    'name' => $file->original_name,
                    'signer_name' => $file->signer_name,
                    'signed_at' => $file->signed_at?->toIso8601String(),
                ])->values(),
                'quotes' => $workOrder->quotes->map(fn (Quote $quote): array => [
                    'ulid' => $quote->ulid,
                    'number' => $quote->number,
                    'status' => $quote->status->value,
                    'total_cents' => $quote->total_cents,
                ])->values(),
                'invoices' => $workOrder->serviceInvoices->map(fn (ServiceInvoice $invoice): array => [
                    'ulid' => $invoice->ulid,
                    'number' => $invoice->number,
                    'status' => $invoice->status->value,
                    'total_cents' => $invoice->total_cents,
                ])->values(),
                'history' => $workOrder->statusEvents->map(fn (WorkOrderStatusEvent $event): array => [
                    'from' => $event->from_status,
                    'to' => $event->to_status,
                    'reason' => $event->reason,
                    'at' => $event->created_at?->toIso8601String(),
                ])->values(),
                'project' => $this->linkedProject($workOrder->id, 'source_work_order_id'),
            ],
            'entries_locked' => ServiceInvoice::query()
                ->where('work_order_id', $workOrder->id)
                ->whereNotIn('status', ['draft', 'void'])
                ->exists(),
            'technicians' => Technician::query()->where('status', 'active')->orderBy('first_name')->get(['ulid', 'first_name', 'last_name', 'user_id'])->map(fn (Technician $technician): array => [
                'ulid' => $technician->ulid,
                'name' => $technician->displayName(),
                'mine' => (int) $technician->user_id === (int) $user->id,
            ])->values(),
            'actions' => RecommendedAction::query()->where('is_active', true)->orderBy('sort')->get(['slug', 'name'])->map(fn (RecommendedAction $action): array => [
                'slug' => $action->slug,
                'name' => $action->name,
            ])->values(),
            'abilities' => [
                'update' => $user->can('update', $workOrder),
                'assign' => $user->can('assign', $workOrder),
                'start' => $user->can('start', $workOrder),
                'hold' => $user->can('hold', $workOrder),
                'cancel' => $user->can('cancel', $workOrder),
                'complete' => $user->can('complete', $workOrder),
                'reopen' => $user->can('reopen', $workOrder),
                'note' => $user->can('addNote', $workOrder),
                'entry' => $user->can('addEntry', $workOrder),
                'checklist' => $user->can('fillChecklist', $workOrder),
                'file' => $user->can('uploadFile', $workOrder),
                'return' => $user->can('scheduleReturn', $workOrder),
                'close' => $user->can('close', $workOrder),
                'quote' => $user->can('create', Quote::class),
            ],
        ]);
    }

    public function assign(WorkOrderAssignRequest $request, WorkOrder $workOrder, WorkOrderStateMachine $machine, CompanyNotifier $notifier): RedirectResponse
    {
        $technician = Technician::query()->where('ulid', $request->string('technician_ulid')->toString())->firstOrFail();
        $company = $this->currentCompany();
        $start = $request->string('scheduled_start_at')->toString();
        $warning = $machine->assign(
            $workOrder,
            [$technician->id],
            $technician->id,
            $this->user($request),
            $this->companyTime($company, $start),
            $this->companyTime($company, $request->string('scheduled_end_at')->toString()),
        );
        $technicianEmail = is_string($technician->email) && $technician->email !== '' ? $technician->email : null;
        $assignedKey = 'work_order:'.$workOrder->id.':assigned:'.$technician->id;
        $notifier->send(
            $company,
            $assignedKey,
            'job_assigned',
            $technicianEmail,
            new FieldNotice('Job assigned', 'Job '.$workOrder->number, 'You are assigned to '.$workOrder->number.'.'),
            true,
        );

        $scheduledKey = null;

        if ($start !== '') {
            $customer = Customer::query()->find($workOrder->customer_id);
            $billing = $customer?->getAttribute('billing_email');
            $fallback = $customer?->getAttribute('email');
            $customerEmail = is_string($billing) && $billing !== '' ? $billing : (is_string($fallback) ? $fallback : null);
            $scheduledKey = 'work_order:'.$workOrder->id.':scheduled:'.$start;
            $notifier->send(
                $company,
                $scheduledKey,
                'job_scheduled',
                $customerEmail,
                new FieldNotice('Job scheduled', 'Job '.$workOrder->number, $workOrder->number.' is scheduled.'),
                true,
            );
        }

        $notes = [];

        if ($this->mailWentOut($assignedKey) && is_string($technicianEmail)) {
            $notes[] = 'Assignment email sent to '.$technicianEmail.'.';
        }

        if (is_string($scheduledKey) && $this->mailWentOut($scheduledKey) && isset($customerEmail) && is_string($customerEmail) && $customerEmail !== '') {
            $notes[] = 'Schedule email sent to '.$customerEmail.'.';
        }

        $saved = $warning !== '' ? 'Saved. '.$warning : 'Saved.';

        return back()->with('success', trim($saved.' '.implode(' ', $notes)));
    }

    public function start(Request $request, WorkOrder $workOrder, WorkOrderStateMachine $machine): RedirectResponse
    {
        $this->authorize('start', $workOrder);
        $machine->start($workOrder, $this->user($request));

        return back()->with('success', 'Saved.');
    }

    public function hold(WorkOrderReasonRequest $request, WorkOrder $workOrder, WorkOrderStateMachine $machine): RedirectResponse
    {
        $machine->hold($workOrder, $this->user($request), $request->string('reason')->toString());

        return back()->with('success', 'Saved.');
    }

    public function cancel(WorkOrderReasonRequest $request, WorkOrder $workOrder, WorkOrderStateMachine $machine): RedirectResponse
    {
        $machine->cancel($workOrder, $this->user($request), $request->string('reason')->toString());

        return back()->with('success', 'Saved.');
    }

    public function reopen(WorkOrderReasonRequest $request, WorkOrder $workOrder, WorkOrderStateMachine $machine): RedirectResponse
    {
        $machine->reopen($workOrder, $this->user($request), $request->string('reason')->toString());

        return back()->with('success', 'Saved.');
    }

    public function complete(WorkOrderCompleteRequest $request, WorkOrder $workOrder, WorkOrderStateMachine $machine): RedirectResponse
    {
        $machine->complete(
            $workOrder,
            $this->user($request),
            $request->string('completion_summary')->toString(),
            $request->boolean('failure_found'),
            $request->string('recommended_next_action')->toString(),
        );

        return back()->with('success', 'Saved.');
    }

    public function note(WorkOrderNoteRequest $request, WorkOrder $workOrder, FieldEntryWriter $writer): RedirectResponse|JsonResponse
    {
        return $this->syncResult($request, $workOrder, fn () => $writer->note(
            $workOrder,
            $this->user($request),
            $request->string('body')->toString(),
            $request->string('visibility')->toString(),
            $request->string('client_uuid')->toString() ?: null,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(Request $request): array
    {
        $customer = $this->known(Customer::class, $request->string('customer')->toString());
        $location = $this->known(Location::class, $request->string('location')->toString());
        $equipment = $this->known(Equipment::class, $request->string('equipment')->toString());
        $unit = $equipment !== '' ? Equipment::query()->with('location.customer')->where('ulid', $equipment)->first() : null;

        if ($unit instanceof Equipment) {
            $place = $unit->location;
            $location = $place instanceof Location ? $place->ulid : '';
            $owner = $place instanceof Location ? $place->customer : null;
            $customer = $owner instanceof Customer ? $owner->ulid : '';
        } elseif ($location !== '') {
            $place = Location::query()->with('customer')->where('ulid', $location)->first();
            $owner = $place instanceof Location ? $place->customer : null;

            if ($customer === '' && $owner instanceof Customer) {
                $customer = $owner->ulid;
            }

            if ($owner instanceof Customer && $customer !== '' && $owner->ulid !== $customer) {
                $location = '';
            }
        }

        return [
            'customers' => Customer::query()->orderBy('name')->get(['ulid', 'name', 'company_id'])->map(fn (Customer $row): array => [
                'ulid' => $row->ulid,
                'name' => $row->name,
            ])->values(),
            'locations' => Location::query()->with('customer:id,ulid,company_id')->orderBy('label')->get(['id', 'ulid', 'label', 'customer_id', 'company_id'])->map(function (Location $row): array {
                $owner = $row->customer;

                return [
                    'ulid' => $row->ulid,
                    'label' => $row->label,
                    'customer_ulid' => $owner instanceof Customer ? $owner->ulid : '',
                ];
            })->values(),
            'units' => Equipment::query()->with('location:id,ulid,company_id')->orderBy('manufacturer')->get(['id', 'ulid', 'manufacturer', 'model', 'unit_tag', 'location_id', 'company_id'])->map(function (Equipment $row): array {
                $place = $row->location;

                return [
                    'ulid' => $row->ulid,
                    'label' => trim($row->manufacturer.' '.($row->model ?? '').' '.($row->getAttribute('unit_tag') ?? '')),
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
            'customer' => $customer,
            'location' => $location,
            'selected_equipment' => $unit instanceof Equipment ? $unit->ulid : $equipment,
            'order' => null,
        ];
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function known(string $model, string $ulid): string
    {
        if ($ulid === '') {
            return '';
        }

        $found = $model::query()->where('ulid', $ulid)->value('ulid');

        return is_string($found) ? $found : '';
    }

    /**
     * @param  class-string<Model>  $model
     * @return list<array{ulid: string, name: string}>
     */
    private function options(string $model, string $column): array
    {
        $rows = [];

        foreach ($model::query()->orderBy($column)->limit(200)->get(['ulid', $column]) as $row) {
            $name = $row->getAttribute($column);
            $rows[] = [
                'ulid' => (string) $row->getAttribute('ulid'),
                'name' => is_string($name) ? $name : '',
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, WorkOrderFile>  $files
     */
    private function itemDone(WorkOrderChecklistItem $item, Collection $files): bool
    {
        return match ($item->item_type) {
            'check' => $item->value_check === true,
            'number' => $item->value_number !== null && (string) $item->value_number !== '',
            'text' => is_string($item->value_text) && trim($item->value_text) !== '',
            'photo_required' => $files->contains(fn (WorkOrderFile $file): bool => (int) $file->getAttribute('checklist_item_id') === (int) $item->id && $file->kind === 'photo'),
            'signature_required' => $item->signed_at !== null && is_string($item->signer_name) && trim($item->signer_name) !== '',
            default => $item->completed_at !== null,
        };
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function currentCompany(): Company
    {
        $company = Company::query()->find(app(TenantContext::class)->id());

        if (! $company instanceof Company) {
            throw ValidationException::withMessages(['company' => 'Choose a company before continuing.']);
        }

        return $company;
    }

    private function mailWentOut(string $key): bool
    {
        return in_array(CompanyNotification::query()->where('event_key', $key)->value('status'), ['sent', 'queued'], true);
    }

    private function companyTime(Company $company, string $value): ?CarbonImmutable
    {
        if ($value === '') {
            return null;
        }

        return CarbonImmutable::parse($value, $company->timezone)->utc();
    }

    private function dayBoundary(Company $company, string $value, bool $start): ?CarbonImmutable
    {
        try {
            $day = CarbonImmutable::parse($value, $company->timezone);
        } catch (InvalidFormatException) {
            return null;
        }

        return ($start ? $day->startOfDay() : $day->endOfDay())->utc();
    }

    private function localTime(?Carbon $value, Company $company): string
    {
        return $value instanceof Carbon ? $value->timezone($company->timezone)->format('Y-m-d\TH:i') : '';
    }

    /**
     * @return array{ulid: string, number: string}|null
     */
    private function linkedProject(int $id, string $column): ?array
    {
        $project = Project::query()->where($column, $id)->first(['ulid', 'number']);

        return $project instanceof Project ? ['ulid' => $project->ulid, 'number' => $project->number] : null;
    }
}
