<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\ServiceEventType;
use App\Enums\TechnicianStatus;
use App\Enums\WorkOrderStatus;
use App\Models\AgreementVisit;
use App\Models\Company;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\RecommendedAction;
use App\Models\ServiceInvoice;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklist;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderFile;
use App\Models\WorkOrderStatusEvent;
use App\Models\WorkOrderType;
use App\Services\Equipment\ReplacementFlagRefresher;
use App\Services\SettingsService;
use App\Services\Team\TechnicianAvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkOrderStateMachine
{
    public function __construct(
        private readonly TechnicianAvailabilityService $availability,
        private readonly SettingsService $settings,
        private readonly ReplacementFlagRefresher $flags,
    ) {}

    /**
     * @param  list<int>  $technicianIds
     */
    public function assign(
        WorkOrder $order,
        array $technicianIds,
        int $primaryId,
        User $actor,
        ?CarbonImmutable $start,
        ?CarbonImmutable $end,
    ): string {
        $warning = '';

        DB::transaction(function () use ($order, $technicianIds, $primaryId, $actor, $start, $end, &$warning): void {
            $locked = $this->lock($order);

            if (in_array($locked->status, [WorkOrderStatus::Completed, WorkOrderStatus::Canceled], true)) {
                throw ValidationException::withMessages(['status' => 'This job can no longer be assigned.']);
            }

            $technicians = Technician::query()->whereIn('id', $technicianIds)->get();

            if ($technicians->count() !== count(array_unique($technicianIds)) || ! in_array($primaryId, $technicianIds, true)) {
                throw ValidationException::withMessages(['technician' => 'Choose a technician from this company.']);
            }

            foreach ($technicians as $technician) {
                if ($technician->status !== TechnicianStatus::Active) {
                    throw ValidationException::withMessages(['technician' => $technician->first_name.' is not active.']);
                }

                if ($start !== null && $end !== null) {
                    $warning = $this->availabilityWarning($locked, $technician, $start, $end, $warning);
                }
            }

            $sync = [];

            foreach ($technicianIds as $id) {
                $sync[$id] = [
                    'company_id' => $locked->company_id,
                    'is_primary' => $id === $primaryId,
                ];
            }

            $locked->technicians()->sync($sync);

            if ($start !== null) {
                $locked->setAttribute('scheduled_start_at', $start);
            }

            if ($end !== null) {
                $locked->setAttribute('scheduled_end_at', $end);
            }

            if ($locked->status === WorkOrderStatus::Pending) {
                $this->move($locked, WorkOrderStatus::Assigned, $actor, null);
            } else {
                $locked->save();
            }
        });

        return $warning;
    }

    public function start(WorkOrder $order, User $actor): WorkOrder
    {
        return DB::transaction(function () use ($order, $actor): WorkOrder {
            $locked = $this->lock($order);
            $locked->started_at = $locked->started_at ?? now();

            return $this->move($locked, WorkOrderStatus::InProgress, $actor, null);
        });
    }

    public function hold(WorkOrder $order, User $actor, string $reason): WorkOrder
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($order, $actor, $reason): WorkOrder {
            return $this->move($this->lock($order), WorkOrderStatus::OnHold, $actor, $reason);
        });
    }

    public function cancel(WorkOrder $order, User $actor, string $reason): WorkOrder
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($order, $actor, $reason): WorkOrder {
            $locked = $this->lock($order);
            $locked->cancel_reason = $reason;

            return $this->move($locked, WorkOrderStatus::Canceled, $actor, $reason);
        });
    }

    public function reopen(WorkOrder $order, User $actor, string $reason): WorkOrder
    {
        $this->requireReason($reason);

        return DB::transaction(function () use ($order, $actor, $reason): WorkOrder {
            $locked = $this->lock($order);
            $locked->completed_at = null;

            return $this->move($locked, WorkOrderStatus::InProgress, $actor, $reason);
        });
    }

    public function complete(WorkOrder $order, User $actor, string $summary, bool $failureFound, string $nextAction): WorkOrder
    {
        if (trim($summary) === '') {
            throw ValidationException::withMessages(['completion_summary' => 'A completion summary is required.']);
        }

        return DB::transaction(function () use ($order, $actor, $summary, $failureFound, $nextAction): WorkOrder {
            $locked = $this->lock($order);

            if ($locked->status === WorkOrderStatus::Completed) {
                throw ValidationException::withMessages(['status' => 'This job is already complete. Nothing was saved.']);
            }

            $this->assertChecklist($locked);
            $locked->completion_summary = $summary;
            $locked->failure_found = $failureFound;
            $locked->recommended_next_action = $this->acceptedAction($locked, $nextAction !== '' ? $nextAction : $this->suggest($locked));
            $locked->completed_at = now();
            $saved = $this->move($locked, WorkOrderStatus::Completed, $actor, null);
            $this->writeHistory($saved, $actor);
            AgreementVisit::query()->where('work_order_id', $saved->id)->update([
                'status' => 'completed',
                'completed_at' => now(),
                'updated_at' => now(),
            ]);

            return $saved;
        });
    }

    public function suggest(WorkOrder $order): string
    {
        $ids = $this->equipmentIds($order);
        $recommended = $ids !== [] && Equipment::query()->whereIn('id', $ids)->where('replacement_flag', 'recommended')->exists();

        if ($recommended) {
            return 'quote_replacement';
        }

        if ($order->failure_found) {
            return 'schedule_return';
        }

        return 'close';
    }

    public function assertEntriesOpen(WorkOrder $order): void
    {
        $issued = ServiceInvoice::query()
            ->where('work_order_id', $order->id)
            ->whereNotIn('status', ['draft', 'void'])
            ->exists();

        if ($issued) {
            throw ValidationException::withMessages([
                'entry' => 'This job is on an issued invoice. Add an adjustment instead.',
            ]);
        }
    }

    private function lock(WorkOrder $order): WorkOrder
    {
        $locked = WorkOrder::query()->whereKey($order->id)->lockForUpdate()->first();

        if (! $locked instanceof WorkOrder) {
            throw ValidationException::withMessages(['work_order' => 'That job could not be found.']);
        }

        return $locked;
    }

    private function move(WorkOrder $locked, WorkOrderStatus $to, User $actor, ?string $reason): WorkOrder
    {
        $from = $locked->status;

        if ($from !== $to && ! in_array($to, $this->allowed($from), true)) {
            throw ValidationException::withMessages([
                'status' => 'A job cannot move from '.$from->value.' to '.$to->value.'. Nothing was saved.',
            ]);
        }

        if ($to === WorkOrderStatus::InProgress && $locked->started_at === null) {
            $locked->started_at = now();
        }

        $locked->setAttribute('status', $to);
        $locked->save();

        $event = new WorkOrderStatusEvent([
            'from_status' => $from->value,
            'to_status' => $to->value,
            'reason' => $reason,
        ]);
        $event->setAttribute('work_order_id', $locked->id);
        $event->setAttribute('actor_id', $actor->id);
        $event->save();

        return $locked;
    }

    /**
     * @return list<WorkOrderStatus>
     */
    private function allowed(WorkOrderStatus $from): array
    {
        return match ($from) {
            WorkOrderStatus::Pending => [WorkOrderStatus::Assigned, WorkOrderStatus::OnHold, WorkOrderStatus::Canceled],
            WorkOrderStatus::Assigned => [WorkOrderStatus::InProgress, WorkOrderStatus::OnHold, WorkOrderStatus::Canceled],
            WorkOrderStatus::InProgress => [WorkOrderStatus::Completed, WorkOrderStatus::OnHold, WorkOrderStatus::Canceled],
            WorkOrderStatus::OnHold => [WorkOrderStatus::Pending, WorkOrderStatus::Assigned, WorkOrderStatus::InProgress, WorkOrderStatus::Canceled],
            WorkOrderStatus::Completed => [WorkOrderStatus::InProgress],
            WorkOrderStatus::Canceled => [],
        };
    }

    private function assertChecklist(WorkOrder $order): void
    {
        $items = WorkOrderChecklistItem::query()
            ->whereIn('work_order_checklist_id', WorkOrderChecklist::query()->where('work_order_id', $order->id)->select('id'))
            ->where('is_required', true)
            ->get();
        $missing = [];

        foreach ($items as $item) {
            if (! $this->itemDone($item)) {
                $missing[] = $item->label;
            }
        }

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'checklist' => 'Finish the required checklist items before completing this job: '.implode(', ', $missing),
            ]);
        }
    }

    private function itemDone(WorkOrderChecklistItem $item): bool
    {
        return match ($item->item_type) {
            'check' => $item->value_check === true,
            'number' => $item->value_number !== null && $item->value_number !== '',
            'text' => is_string($item->value_text) && trim($item->value_text) !== '',
            'photo_required' => WorkOrderFile::query()->where('checklist_item_id', $item->id)->where('kind', 'photo')->exists(),
            'signature_required' => $item->signed_at !== null && is_string($item->signer_name) && trim($item->signer_name) !== '',
            default => $item->completed_at !== null,
        };
    }

    private function writeHistory(WorkOrder $order, User $actor): void
    {
        $eventId = WorkOrderStatusEvent::query()
            ->where('work_order_id', $order->id)
            ->where('to_status', WorkOrderStatus::Completed->value)
            ->latest('id')
            ->value('id');
        $type = WorkOrderType::query()->find($order->getAttribute('work_order_type_id'));
        $eventType = ServiceEventType::Visit;

        if ($type instanceof WorkOrderType) {
            $eventType = ServiceEventType::tryFrom($type->history_event_type) ?? ServiceEventType::Visit;
        }

        $primary = $order->technicians()->wherePivot('is_primary', true)->first();
        $technicianId = $primary instanceof Technician ? $primary->id : null;

        foreach ($this->equipmentIds($order) as $equipmentId) {
            $hash = hash('sha256', 'wo:'.$order->id.':complete:'.(is_numeric($eventId) ? $eventId : '0').':eq:'.$equipmentId);
            $uuid = substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-'.substr($hash, 12, 4).'-'.substr($hash, 16, 4).'-'.substr($hash, 20, 12);

            if (EquipmentServiceEvent::query()->where('client_uuid', $uuid)->exists()) {
                continue;
            }

            $history = new EquipmentServiceEvent([
                'event_type' => $eventType,
                'occurred_at' => now(),
                'summary' => $order->completion_summary ?? $order->title,
                'is_failure' => $order->failure_found,
                'source_type' => 'work_order',
                'source_id' => $order->id,
                'client_uuid' => $uuid,
            ]);
            $history->setAttribute('equipment_id', $equipmentId);
            $history->setAttribute('technician_id', $technicianId);
            $history->setAttribute('recorded_by', $actor->id);
            $history->save();

            $equipment = Equipment::query()->find($equipmentId);

            if ($equipment instanceof Equipment) {
                $this->flags->refresh($equipment);
            }
        }
    }

    /**
     * @return list<int>
     */
    private function equipmentIds(WorkOrder $order): array
    {
        $ids = $order->units()->pluck('equipment.id')->map(fn (mixed $id): int => (int) $id)->all();
        $primary = $order->equipment_id;

        if (is_numeric($primary)) {
            $ids[] = (int) $primary;
        }

        return array_values(array_unique($ids));
    }

    private function acceptedAction(WorkOrder $order, string $slug): string
    {
        $known = RecommendedAction::query()->where('slug', $slug)->where('is_active', true)->exists();

        if (! $known) {
            throw ValidationException::withMessages(['recommended_next_action' => 'Choose a next action from the list.']);
        }

        return $slug;
    }

    private function availabilityWarning(WorkOrder $order, Technician $technician, CarbonImmutable $start, CarbonImmutable $end, string $current): string
    {
        $off = $technician->timeOff()->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
        $available = $this->availability->isAvailable($technician, $start, $end);
        $message = '';

        if ($off) {
            $message = $technician->first_name.' has time off during this visit.';
        } elseif (! $available) {
            $message = 'That visit is outside '.$technician->first_name."'s weekly hours.";
        }

        if ($message === '') {
            return $current;
        }

        $company = Company::query()->find($order->company_id);
        $policy = 'warn';

        if ($company instanceof Company) {
            $stored = $this->settings->get($company, 'work_orders.availability_policy', ['mode' => 'warn']);
            $policy = is_array($stored) && is_string($stored['mode'] ?? null) ? $stored['mode'] : 'warn';
        }

        if ($policy === 'block') {
            throw ValidationException::withMessages(['technician' => $message]);
        }

        return trim($current.' '.$message);
    }

    private function requireReason(string $reason): void
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }
    }
}
