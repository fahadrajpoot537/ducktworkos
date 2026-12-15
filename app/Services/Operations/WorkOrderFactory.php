<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\WorkOrderStatus;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateItem;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklist;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Numbering\SequenceNumberer;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkOrderFactory
{
    public function __construct(
        private readonly SequenceNumberer $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<int>  $equipmentIds
     */
    public function create(
        Company $company,
        Customer $customer,
        Location $location,
        ?Equipment $equipment,
        array $equipmentIds,
        WorkOrderType $type,
        WorkOrderPriority $priority,
        string $title,
        ?string $description,
        ?CarbonImmutable $start,
        ?CarbonImmutable $end,
        User $actor,
        string $source = 'manual',
        ?string $sourceType = null,
        ?int $sourceId = null,
        ?int $templateId = null,
    ): WorkOrder {
        if ($location->customer_id !== $customer->id) {
            throw ValidationException::withMessages(['location' => 'That location does not belong to this customer.']);
        }

        if ($equipment instanceof Equipment && $equipment->location_id !== $location->id) {
            throw ValidationException::withMessages(['equipment' => 'That equipment is not at this location.']);
        }

        if ($sourceType !== null && $sourceId !== null) {
            $existing = WorkOrder::query()->where('source_type', $sourceType)->where('source_id', $sourceId)->first();

            if ($existing instanceof WorkOrder) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($company, $customer, $location, $equipment, $equipmentIds, $type, $priority, $title, $description, $start, $end, $actor, $source, $sourceType, $sourceId, $templateId): WorkOrder {
                $order = new WorkOrder([
                    'title' => $title,
                    'description' => $description,
                    'source' => $source,
                ]);
                $order->setAttribute('number', $this->numbers->next($company->id, 'work_order', 'WO-'));
                $order->setAttribute('customer_id', $customer->id);
                $order->setAttribute('location_id', $location->id);
                $order->setAttribute('equipment_id', $equipment?->id);
                $order->setAttribute('work_order_type_id', $type->id);
                $order->setAttribute('work_order_priority_id', $priority->id);
                $order->setAttribute('status', WorkOrderStatus::Pending);
                $order->setAttribute('scheduled_start_at', $start);
                $order->setAttribute('scheduled_end_at', $end);
                $order->setAttribute('source_type', $sourceType);
                $order->setAttribute('source_id', $sourceId);
                $order->setAttribute('created_by', $actor->company_id === $company->id ? $actor->id : null);
                $order->save();

                $ids = $equipmentIds;

                if ($equipment instanceof Equipment) {
                    $ids[] = $equipment->id;
                }

                foreach (array_unique($ids) as $id) {
                    $unit = Equipment::query()->find($id);

                    if (! $unit instanceof Equipment || $unit->location_id !== $location->id || $unit->customer_id !== $customer->id) {
                        throw ValidationException::withMessages(['equipment' => 'Every unit on a job must be at the selected location.']);
                    }

                    $order->units()->attach($unit->id, ['company_id' => $company->id]);
                }

                $this->snapshotChecklist($order, $type, $equipment, $templateId);
                $this->audit->log('work_orders.created', 'Work order '.$order->number.' was created.', $order);

                return $order;
            });
        } catch (QueryException $exception) {
            $existing = $sourceType !== null && $sourceId !== null
                ? WorkOrder::query()->where('source_type', $sourceType)->where('source_id', $sourceId)->first()
                : null;

            if ($existing instanceof WorkOrder) {
                return $existing;
            }

            throw $exception;
        }
    }

    public function scheduleReturn(WorkOrder $order, User $actor): WorkOrder
    {
        $customer = Customer::query()->find($order->customer_id);
        $location = Location::query()->find($order->location_id);
        $type = WorkOrderType::query()->find($order->getAttribute('work_order_type_id'));
        $priority = WorkOrderPriority::query()->find($order->getAttribute('work_order_priority_id'));
        $company = Company::query()->find($order->company_id);

        if (! $customer instanceof Customer || ! $location instanceof Location || ! $type instanceof WorkOrderType || ! $priority instanceof WorkOrderPriority || ! $company instanceof Company) {
            throw ValidationException::withMessages(['work_order' => 'This job is missing the details needed for a return visit.']);
        }

        $callback = WorkOrderType::query()->where('slug', 'callback')->where('is_active', true)->first() ?? $type;

        return $this->create(
            $company,
            $customer,
            $location,
            is_numeric($order->equipment_id) ? Equipment::query()->find($order->equipment_id) : null,
            array_values(array_map(static fn (mixed $id): int => (int) $id, $order->units()->pluck('equipment.id')->all())),
            $callback,
            $priority,
            'Return visit: '.$order->title,
            $order->completion_summary,
            null,
            null,
            $actor,
            'callback',
            'work_order',
            $order->id,
        );
    }

    public function attachMissingChecklist(WorkOrder $order): void
    {
        if ($order->checklists()->exists()) {
            return;
        }

        $type = WorkOrderType::query()->find($order->getAttribute('work_order_type_id'));

        if (! $type instanceof WorkOrderType) {
            return;
        }

        $equipment = Equipment::query()->find($order->getAttribute('equipment_id'));
        $this->snapshotChecklist($order, $type, $equipment instanceof Equipment ? $equipment : null, null);
    }

    private function snapshotChecklist(WorkOrder $order, WorkOrderType $type, ?Equipment $equipment, ?int $templateId): void
    {
        $template = $templateId !== null
            ? ChecklistTemplate::query()->whereKey($templateId)->where('is_active', true)->first()
            : null;

        if (! $template instanceof ChecklistTemplate && $equipment instanceof Equipment && is_numeric($equipment->equipment_type_id)) {
            $template = ChecklistTemplate::query()
                ->where('is_active', true)
                ->where('equipment_type_id', $equipment->equipment_type_id)
                ->first();
        }

        if (! $template instanceof ChecklistTemplate) {
            $template = ChecklistTemplate::query()
                ->where('is_active', true)
                ->where('work_order_type_id', $type->id)
                ->first();
        }

        if (! $template instanceof ChecklistTemplate) {
            $template = ChecklistTemplate::query()
                ->where('is_active', true)
                ->whereNull('work_order_type_id')
                ->whereNull('equipment_type_id')
                ->orderBy('id')
                ->first();
        }

        if (! $template instanceof ChecklistTemplate) {
            return;
        }

        $checklist = new WorkOrderChecklist(['name' => $template->name]);
        $checklist->setAttribute('work_order_id', $order->id);
        $checklist->setAttribute('source_template_id', $template->id);
        $checklist->save();

        foreach (ChecklistTemplateItem::query()->where('checklist_template_id', $template->id)->orderBy('sort')->get() as $item) {
            $copy = new WorkOrderChecklistItem([
                'label' => $item->label,
                'item_type' => $item->item_type,
                'is_required' => $item->is_required,
                'sort' => $item->sort,
            ]);
            $copy->setAttribute('work_order_checklist_id', $checklist->id);
            $copy->save();
        }
    }
}
