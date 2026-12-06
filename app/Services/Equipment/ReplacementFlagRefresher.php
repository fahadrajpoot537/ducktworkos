<?php

declare(strict_types=1);

namespace App\Services\Equipment;

use App\Enums\ServiceEventType;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\EquipmentType;
use App\Models\PlatformSetting;
use App\Models\RefrigerantType;
use Illuminate\Support\Carbon;

final class ReplacementFlagRefresher
{
    public function __construct(private readonly ReplacementFlagEvaluator $evaluator) {}

    public function refresh(Equipment $equipment): void
    {
        $typeId = $equipment->getAttribute('equipment_type_id');
        $refrigerantId = $equipment->getAttribute('refrigerant_type_id');
        $type = is_numeric($typeId) ? EquipmentType::query()->find((int) $typeId) : null;
        $refrigerant = is_numeric($refrigerantId) ? RefrigerantType::query()->find((int) $refrigerantId) : null;

        $life = null;
        $threshold = 0;
        $window = 12;

        if ($type instanceof EquipmentType) {
            $life = $type->default_life_years;
            $threshold = $type->failure_threshold_count;
            $window = $type->failure_window_months;
        }

        $install = $equipment->install_date;
        $missing = $install === null;
        $age = null;

        if ($install !== null) {
            $age = Carbon::parse($install)->diffInYears(now());
        }
        $failures = $this->failures((int) $equipment->id, $window);
        $percent = (int) PlatformSetting::get('equipment.replacement.watch_age_percent', '80');

        $result = $this->evaluator->evaluate(
            $age,
            is_numeric($life) ? (int) $life : null,
            $failures,
            $threshold,
            $refrigerant instanceof RefrigerantType && $refrigerant->is_phased_out,
            $percent,
            $missing,
        );

        $previousFlag = (string) $equipment->getAttribute('replacement_flag');
        $previousReasons = $equipment->getAttribute('replacement_reasons');
        $nextFlag = $result['flag']->value;
        $signature = $this->evaluator->signature($result['reasons']);
        $reasonsChanged = json_encode($previousReasons) !== json_encode($result['reasons']);
        $flagChanged = $previousFlag !== $nextFlag;

        $equipment->setAttribute('replacement_flag', $nextFlag);
        $equipment->setAttribute('replacement_reasons', $result['reasons']);
        $equipment->setAttribute('replacement_flag_evaluated_at', now());

        $storedSignature = $equipment->getAttribute('flag_dismissed_signature');

        if (is_string($storedSignature) && $storedSignature !== '' && $storedSignature !== $signature) {
            $equipment->setAttribute('flag_dismissed_until', null);
            $equipment->setAttribute('flag_dismissed_reason', null);
            $equipment->setAttribute('flag_dismissed_signature', null);
            $equipment->setAttribute('flag_dismissed_by', null);
        }

        $equipment->save();

        if (! $flagChanged && ! $reasonsChanged) {
            return;
        }

        $event = new EquipmentServiceEvent([
            'event_type' => ServiceEventType::FlagChanged,
            'occurred_at' => now(),
            'summary' => 'Replacement flag changed.',
            'details' => [
                'from' => $previousFlag,
                'to' => $nextFlag,
                'reasons' => $result['reasons'],
            ],
            'is_failure' => false,
        ]);
        $event->equipment_id = $equipment->id;
        $event->save();
    }

    private function failures(int $equipmentId, int $windowMonths): int
    {
        $corrected = EquipmentServiceEvent::query()
            ->where('equipment_id', $equipmentId)
            ->where('event_type', ServiceEventType::Correction->value)
            ->whereNotNull('corrects_event_id')
            ->pluck('corrects_event_id');

        return EquipmentServiceEvent::query()
            ->where('equipment_id', $equipmentId)
            ->where('is_failure', true)
            ->where('occurred_at', '>=', now()->subMonths($windowMonths))
            ->when($corrected->isNotEmpty(), fn ($query) => $query->whereNotIn('id', $corrected->all()))
            ->count();
    }
}
