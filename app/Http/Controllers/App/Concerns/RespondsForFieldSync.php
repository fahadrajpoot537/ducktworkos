<?php

declare(strict_types=1);

namespace App\Http\Controllers\App\Concerns;

use App\Enums\WorkOrderStatus;
use App\Models\WorkOrder;
use App\Models\WorkOrderChecklistItem;
use App\Models\WorkOrderFile;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderMaterialEntry;
use App\Models\WorkOrderNote;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

trait RespondsForFieldSync
{
    /**
     * @param  callable(): Model  $write
     */
    protected function syncResult(Request $request, WorkOrder $order, callable $write): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson() && in_array($order->status, [WorkOrderStatus::Completed, WorkOrderStatus::Canceled], true)) {
            throw ValidationException::withMessages(['job' => 'This job is finished. The change was not saved.']);
        }

        try {
            $row = $write();
        } catch (UniqueConstraintViolationException) {
            $row = $this->existingSyncRow($request->string('client_uuid')->toString());
        }

        if (! $row instanceof Model) {
            throw ValidationException::withMessages(['client_uuid' => 'That change was already saved.']);
        }

        if ($request->expectsJson()) {
            $uuid = $row->getAttribute('client_uuid');

            return response()->json([
                'ulid' => (string) $row->getAttribute('ulid'),
                'client_uuid' => is_string($uuid) ? $uuid : null,
            ]);
        }

        return back()->with('success', 'Saved.');
    }

    private function existingSyncRow(string $uuid): ?Model
    {
        if ($uuid === '') {
            return null;
        }

        foreach ([WorkOrderNote::class, WorkOrderLaborEntry::class, WorkOrderMaterialEntry::class, WorkOrderFile::class, WorkOrderChecklistItem::class] as $class) {
            $found = $class::query()->where('client_uuid', $uuid)->first();

            if ($found instanceof Model) {
                return $found;
            }
        }

        return null;
    }
}
