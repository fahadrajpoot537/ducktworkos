<?php

declare(strict_types=1);

namespace App\Services\Equipment;

use App\Enums\EquipmentStatus;
use App\Enums\ServiceEventType;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EquipmentLifecycle
{
    public function __construct(private readonly ReplacementFlagRefresher $flags) {}

    public function move(Equipment $equipment, Location $location, string $reason, ?User $actor): void
    {
        $this->sameCompany($equipment, $location);
        $this->rejectUnless($this->movable($equipment), 'equipment', 'This unit cannot be moved.');
        $this->rejectUnless($location->getAttribute('status') !== 'archived' && $location->deleted_at === null, 'location_ulid', 'Choose an active location.');

        DB::transaction(function () use ($equipment, $location, $reason, $actor): void {
            $from = $equipment->location?->ulid;
            $equipment->location_id = $location->id;
            $equipment->setAttribute('customer_id', $location->customer_id);
            $equipment->save();
            $this->record($equipment, ServiceEventType::Moved, $reason, [
                'from_location' => $from,
                'to_location' => $location->ulid,
            ], $actor);
            $this->flags->refresh($equipment);
        });
    }

    public function decommission(Equipment $equipment, string $reason, ?User $actor): void
    {
        $this->rejectUnless(
            ! in_array($equipment->status, [EquipmentStatus::Decommissioned, EquipmentStatus::Replaced], true),
            'equipment',
            'This unit is already out of service.',
        );

        DB::transaction(function () use ($equipment, $reason, $actor): void {
            $equipment->status = EquipmentStatus::Decommissioned;
            $equipment->setAttribute('decommissioned_at', now());
            $equipment->save();
            $this->record($equipment, ServiceEventType::StatusChanged, $reason, ['status' => 'decommissioned'], $actor);
            $this->flags->refresh($equipment);
        });
    }

    public function reactivate(Equipment $equipment, string $reason, ?User $actor): void
    {
        $this->rejectUnless(
            in_array($equipment->status, [EquipmentStatus::Decommissioned, EquipmentStatus::Inactive], true),
            'equipment',
            'Only a decommissioned or inactive unit can be reactivated.',
        );

        DB::transaction(function () use ($equipment, $reason, $actor): void {
            $equipment->status = EquipmentStatus::Active;
            $equipment->setAttribute('decommissioned_at', null);
            $equipment->save();
            $this->record($equipment, ServiceEventType::StatusChanged, $reason, ['status' => 'active'], $actor);
            $this->flags->refresh($equipment);
        });
    }

    /**
     * @param  array{manufacturer: string, model?: string|null, serial_number?: string|null, unit_tag?: string|null}  $attributes
     */
    public function replace(Equipment $equipment, array $attributes, string $reason, ?User $actor): Equipment
    {
        $this->rejectUnless(
            ! in_array($equipment->status, [EquipmentStatus::Replaced, EquipmentStatus::Decommissioned], true),
            'equipment',
            'This unit has already been replaced or decommissioned.',
        );

        return DB::transaction(function () use ($equipment, $attributes, $reason, $actor): Equipment {
            $replacement = new Equipment([
                'manufacturer' => $attributes['manufacturer'],
                'model' => $attributes['model'] ?? $equipment->model,
                'serial_number' => $attributes['serial_number'] ?? null,
                'tonnage' => $equipment->tonnage,
                'refrigerant_type' => $equipment->refrigerant_type,
                'install_date' => now()->toDateString(),
                'status' => EquipmentStatus::Active->value,
            ]);
            $replacement->location_id = $equipment->location_id;
            $replacement->setAttribute('customer_id', $equipment->getAttribute('customer_id'));
            $replacement->setAttribute('equipment_type_id', $equipment->getAttribute('equipment_type_id'));
            $replacement->setAttribute('refrigerant_type_id', $equipment->getAttribute('refrigerant_type_id'));
            $replacement->setAttribute('unit_tag', $attributes['unit_tag'] ?? $equipment->getAttribute('unit_tag'));
            $replacement->save();

            $equipment->status = EquipmentStatus::Replaced;
            $equipment->setAttribute('replaced_by_equipment_id', $replacement->id);
            $equipment->setAttribute('decommissioned_at', now());
            $equipment->save();

            $this->record($equipment, ServiceEventType::Replaced, $reason, ['replacement' => $replacement->ulid], $actor);
            $this->record($replacement, ServiceEventType::Installed, $reason, ['replaced' => $equipment->ulid], $actor);
            $this->flags->refresh($equipment);
            $this->flags->refresh($replacement);

            return $replacement;
        });
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function record(Equipment $equipment, ServiceEventType $type, string $summary, array $details, ?User $actor): void
    {
        $event = new EquipmentServiceEvent([
            'event_type' => $type,
            'occurred_at' => now(),
            'summary' => $summary,
            'details' => $details,
            'is_failure' => false,
        ]);
        $event->equipment_id = $equipment->id;
        $event->setAttribute('recorded_by', $actor?->getKey());
        $event->save();
    }

    private function movable(Equipment $equipment): bool
    {
        return ! in_array($equipment->status, [EquipmentStatus::Decommissioned, EquipmentStatus::Replaced, EquipmentStatus::Retired], true);
    }

    private function sameCompany(Equipment $equipment, Location $location): void
    {
        $equipmentCompany = $equipment->getAttributes()['company_id'] ?? null;
        $locationCompany = $location->getAttributes()['company_id'] ?? null;

        if (! is_numeric($equipmentCompany) || ! is_numeric($locationCompany) || (int) $equipmentCompany !== (int) $locationCompany) {
            abort(404);
        }
    }

    private function rejectUnless(bool $ok, string $field, string $message): void
    {
        if (! $ok) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
