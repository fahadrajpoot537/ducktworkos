<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\DismissFlagRequest;
use App\Http\Requests\App\EquipmentReasonRequest;
use App\Http\Requests\App\MoveEquipmentRequest;
use App\Http\Requests\App\ReplaceEquipmentRequest;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\User;
use App\Services\Equipment\EquipmentLifecycle;
use App\Services\Equipment\ReplacementFlagEvaluator;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;

final class EquipmentActionController extends Controller
{
    public function move(MoveEquipmentRequest $request, Equipment $equipment, EquipmentLifecycle $lifecycle, AuditLogger $audit): RedirectResponse
    {
        $location = Location::query()->where('ulid', $request->string('location_ulid')->toString())->firstOrFail();
        $actor = $request->user();
        $lifecycle->move($equipment, $location, $request->string('reason')->toString(), $actor instanceof User ? $actor : null);
        $audit->log('equipment.moved', 'Moved equipment.', $equipment, ['location' => $location->ulid]);

        return back()->with('success', 'Saved.');
    }

    public function decommission(EquipmentReasonRequest $request, Equipment $equipment, EquipmentLifecycle $lifecycle, AuditLogger $audit): RedirectResponse
    {
        $actor = $request->user();
        $lifecycle->decommission($equipment, $request->string('reason')->toString(), $actor instanceof User ? $actor : null);
        $audit->log('equipment.decommissioned', 'Decommissioned equipment.', $equipment);

        return back()->with('success', 'Saved.');
    }

    public function reactivate(EquipmentReasonRequest $request, Equipment $equipment, EquipmentLifecycle $lifecycle, AuditLogger $audit): RedirectResponse
    {
        $actor = $request->user();
        $lifecycle->reactivate($equipment, $request->string('reason')->toString(), $actor instanceof User ? $actor : null);
        $audit->log('equipment.reactivated', 'Reactivated equipment.', $equipment);

        return back()->with('success', 'Saved.');
    }

    public function replace(ReplaceEquipmentRequest $request, Equipment $equipment, EquipmentLifecycle $lifecycle, AuditLogger $audit): RedirectResponse
    {
        $actor = $request->user();
        $replacement = $lifecycle->replace($equipment, [
            'manufacturer' => $request->string('manufacturer')->toString(),
            'model' => $request->input('model'),
            'serial_number' => $request->input('serial_number'),
            'unit_tag' => $request->input('unit_tag'),
        ], $request->string('reason')->toString(), $actor instanceof User ? $actor : null);
        $audit->log('equipment.replaced', 'Replaced equipment.', $equipment, ['replacement' => $replacement->ulid]);

        return to_route('app.equipment.show', $replacement)->with('success', 'Saved.');
    }

    public function dismiss(DismissFlagRequest $request, Equipment $equipment, ReplacementFlagEvaluator $evaluator, AuditLogger $audit): RedirectResponse
    {
        $reasons = is_array($equipment->replacement_reasons) ? $equipment->replacement_reasons : [];
        $equipment->setAttribute('flag_dismissed_until', $request->date('until')?->toDateString());
        $equipment->setAttribute('flag_dismissed_reason', $request->string('reason')->toString());
        $equipment->setAttribute('flag_dismissed_signature', $evaluator->signature($reasons));
        $equipment->setAttribute('flag_dismissed_by', $request->user()?->getKey());
        $equipment->save();
        $audit->log('equipment.flag_dismissed', 'Dismissed a replacement flag.', $equipment, [
            'until' => $request->string('until')->toString(),
        ]);

        return back()->with('success', 'Saved.');
    }
}
