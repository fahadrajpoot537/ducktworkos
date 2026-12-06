<?php

declare(strict_types=1);

namespace App\Queries\App;

use App\Models\Equipment;
use App\Models\EquipmentServiceEvent;
use Illuminate\Http\Request;

final class EquipmentTimelineQuery
{
    /**
     * @return array{data: list<array<string, mixed>>, next_cursor: string|null}
     */
    public function page(Equipment $equipment, Request $request): array
    {
        $type = $request->string('event_type')->toString();
        $query = EquipmentServiceEvent::query()
            ->where('equipment_id', $equipment->id)
            ->withExists('corrections')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

        if ($type !== '') {
            $query->where('event_type', $type);
        }

        $cursor = $request->string('cursor')->toString();

        if (preg_match('/^(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})\|(\d+)$/', $cursor, $matches) === 1) {
            $query->where(function ($inner) use ($matches): void {
                $inner->where('occurred_at', '<', $matches[1])
                    ->orWhere(function ($same) use ($matches): void {
                        $same->where('occurred_at', $matches[1])->where('id', '<', (int) $matches[2]);
                    });
            });
        }

        $rows = $query->limit(21)->get();
        $more = $rows->count() > 20;
        $page = $rows->take(20);
        $last = $page->last();
        $next = $more && $last instanceof EquipmentServiceEvent
            ? $last->occurred_at->format('Y-m-d H:i:s').'|'.$last->id
            : null;

        $data = [];

        foreach ($page as $event) {
            $data[] = [
                'ulid' => $event->ulid,
                'event_type' => $event->event_type->value,
                'occurred_at' => $event->occurred_at->toIso8601String(),
                'summary' => $event->summary,
                'is_failure' => $event->is_failure,
                'corrected' => $event->corrections_exists,
            ];
        }

        return [
            'data' => $data,
            'next_cursor' => $next,
        ];
    }
}
