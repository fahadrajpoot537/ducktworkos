<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Models\Company;
use App\Models\LaborRate;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderMaterialEntry;
use App\Models\WorkOrderNote;
use App\Services\SettingsResolver;
use App\Support\Billing\Cents;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FieldEntryWriter
{
    public function __construct(private readonly WorkOrderStateMachine $orders) {}

    public function note(WorkOrder $order, User $user, string $body, string $visibility, ?string $clientUuid): WorkOrderNote
    {
        $existing = $this->existing(WorkOrderNote::class, $clientUuid);

        if ($existing instanceof WorkOrderNote) {
            return $existing;
        }

        $company = Company::query()->find($order->company_id);
        $allowed = array_filter(array_map('trim', explode(',', app(SettingsResolver::class)->text($company instanceof Company ? $company : null, 'work_orders.note_visibility'))));

        if (! in_array($visibility, $allowed, true)) {
            throw ValidationException::withMessages(['visibility' => 'Choose who can see this note.']);
        }

        if (trim($body) === '') {
            throw ValidationException::withMessages(['body' => 'Write a note before saving.']);
        }

        try {
            $note = new WorkOrderNote([
                'body' => $body,
                'visibility' => $visibility,
                'client_uuid' => $clientUuid,
            ]);
            $note->setAttribute('work_order_id', $order->id);
            $note->setAttribute('user_id', $user->id);
            $note->save();
        } catch (QueryException) {
            $again = $this->existing(WorkOrderNote::class, $clientUuid);

            if ($again instanceof WorkOrderNote) {
                return $again;
            }

            throw ValidationException::withMessages(['note' => 'The note was not saved.']);
        }

        return $note;
    }

    public function labor(WorkOrder $order, int $technicianId, int $minutes, ?string $description, bool $billable, ?string $clientUuid, ?int $adjustmentOf): WorkOrderLaborEntry
    {
        $existing = $this->existing(WorkOrderLaborEntry::class, $clientUuid);

        if ($existing instanceof WorkOrderLaborEntry) {
            return $existing;
        }

        if ($adjustmentOf === null) {
            $this->orders->assertEntriesOpen($order);
        }

        $rate = LaborRate::query()->where('is_default', true)->where('is_active', true)->first()
            ?? LaborRate::query()->where('is_active', true)->first();

        if (! $rate instanceof LaborRate) {
            throw ValidationException::withMessages(['labor' => 'Add a labor rate before recording time.']);
        }

        if ($minutes < 1) {
            throw ValidationException::withMessages(['minutes' => 'Enter the minutes worked.']);
        }

        try {
            $entry = new WorkOrderLaborEntry([
                'minutes' => $minutes,
                'hourly_rate_cents' => $rate->hourly_rate_cents,
                'billable' => $billable,
                'description' => $description,
                'client_uuid' => $clientUuid,
            ]);
            $entry->setAttribute('work_order_id', $order->id);
            $entry->setAttribute('technician_id', $technicianId);
            $entry->setAttribute('adjustment_of_id', $adjustmentOf);
            $entry->save();
        } catch (QueryException) {
            $again = $this->existing(WorkOrderLaborEntry::class, $clientUuid);

            if ($again instanceof WorkOrderLaborEntry) {
                return $again;
            }

            throw ValidationException::withMessages(['labor' => 'The time entry was not saved.']);
        }

        return $entry;
    }

    public function material(
        WorkOrder $order,
        string $description,
        string $quantity,
        int $unitCostCents,
        ?int $unitPriceCents,
        bool $billable,
        bool $taxable,
        ?string $sku,
        ?string $clientUuid,
        ?int $adjustmentOf,
    ): WorkOrderMaterialEntry {
        $existing = $this->existing(WorkOrderMaterialEntry::class, $clientUuid);

        if ($existing instanceof WorkOrderMaterialEntry) {
            return $existing;
        }

        if ($adjustmentOf === null) {
            $this->orders->assertEntriesOpen($order);
        }

        $company = Company::query()->find($order->company_id);
        $markup = app(SettingsResolver::class)->integer($company instanceof Company ? $company : null, 'projects.default_markup_bps');
        $price = $unitPriceCents ?? $unitCostCents;

        if ($unitPriceCents === null && $unitCostCents > 0) {
            $price = $unitCostCents + intdiv($unitCostCents * $markup, 10000);
        }

        Cents::line($price, $quantity);

        try {
            $entry = new WorkOrderMaterialEntry([
                'description' => $description,
                'sku' => $sku,
                'quantity' => $quantity,
                'unit_cost_cents' => $unitCostCents,
                'unit_price_cents' => $price,
                'markup_bps' => $markup,
                'billable' => $billable,
                'taxable' => $taxable,
                'client_uuid' => $clientUuid,
            ]);
            $entry->setAttribute('work_order_id', $order->id);
            $entry->setAttribute('adjustment_of_id', $adjustmentOf);
            $entry->save();
        } catch (QueryException) {
            $again = $this->existing(WorkOrderMaterialEntry::class, $clientUuid);

            if ($again instanceof WorkOrderMaterialEntry) {
                return $again;
            }

            throw ValidationException::withMessages(['material' => 'The material was not saved.']);
        }

        return $entry;
    }

    public function answer(WorkOrderChecklistItem $item, ?string $text, ?string $number, ?bool $check, ?string $clientUuid, User $user): WorkOrderChecklistItem
    {
        if (is_string($clientUuid) && $clientUuid !== '' && $item->client_uuid === $clientUuid && $item->completed_at !== null) {
            return $item;
        }

        return DB::transaction(function () use ($item, $text, $number, $check, $clientUuid, $user): WorkOrderChecklistItem {
            $locked = WorkOrderChecklistItem::query()->whereKey($item->id)->lockForUpdate()->first();

            if (! $locked instanceof WorkOrderChecklistItem) {
                throw ValidationException::withMessages(['checklist' => 'That checklist item was not found.']);
            }

            if (is_string($clientUuid) && $clientUuid !== '' && $locked->client_uuid === $clientUuid && $locked->completed_at !== null) {
                return $locked;
            }

            $locked->value_text = $text;
            $locked->value_number = $number;
            $locked->value_check = $check;
            $locked->client_uuid = $clientUuid;
            $locked->completed_at = now();
            $locked->setAttribute('completed_by', $user->id);
            $locked->save();

            return $locked;
        });
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    private function existing(string $class, ?string $clientUuid): ?object
    {
        if ($clientUuid === null || $clientUuid === '') {
            return null;
        }

        $row = $class::query()->where('client_uuid', $clientUuid)->first();

        return $row instanceof $class ? $row : null;
    }
}
