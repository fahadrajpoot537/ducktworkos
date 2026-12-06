<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\ServiceEventType;
use App\Http\Controllers\Controller;
use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use App\Models\User;
use App\Services\Equipment\ReplacementFlagRefresher;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class EquipmentEventController extends Controller
{
    public function store(Request $request, Equipment $equipment, ReplacementFlagRefresher $flags): RedirectResponse
    {
        $this->authorize('addHistory', $equipment);

        $data = $request->validate([
            'event_type' => ['required', Rule::enum(ServiceEventType::class)],
            'occurred_at' => ['required', 'date', 'before_or_equal:now'],
            'summary' => ['required', 'string', 'max:500'],
            'is_failure' => ['boolean'],
            'client_uuid' => ['nullable', 'uuid'],
            'corrects_ulid' => [
                'nullable',
                'string',
                Rule::exists('equipment_service_events', 'ulid')->where(fn ($query) => $query
                    ->where('equipment_id', $equipment->id)
                    ->where('company_id', app(TenantContext::class)->id())),
            ],
        ]);

        if ($data['event_type'] === ServiceEventType::Correction->value && empty($data['corrects_ulid'])) {
            return back()->withErrors(['corrects_ulid' => 'Choose the event this note corrects.']);
        }

        $actor = $request->user();
        DB::transaction(function () use ($data, $equipment, $actor, $flags): void {
            $event = new EquipmentServiceEvent([
                'event_type' => $data['event_type'],
                'occurred_at' => $data['occurred_at'],
                'summary' => $data['summary'],
                'is_failure' => (bool) ($data['is_failure'] ?? false),
                'client_uuid' => $data['client_uuid'] ?? null,
            ]);
            $event->equipment_id = $equipment->id;
            $event->setAttribute('recorded_by', $actor instanceof User ? $actor->getKey() : null);

            if (is_string($data['corrects_ulid'] ?? null) && $data['corrects_ulid'] !== '') {
                $original = EquipmentServiceEvent::query()->where('ulid', $data['corrects_ulid'])->value('id');

                if (is_numeric($original)) {
                    $event->setAttribute('corrects_event_id', (int) $original);
                }
            }

            $event->save();
            $flags->refresh($equipment);
        });

        return back()->with('success', 'Saved.');
    }
}
