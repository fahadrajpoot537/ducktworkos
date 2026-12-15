<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\WorkOrder;
use App\Policies\Concerns\ChecksCompanyPermission;

final class WorkOrderPolicy
{
    use ChecksCompanyPermission;

    public function viewDispatch(User $user): bool
    {
        return $this->allows($user, 'dispatch.view');
    }

    public function reschedule(User $user, WorkOrder $order): bool
    {
        return $this->allows($user, 'dispatch.manage', $order);
    }

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'work-orders.view');
    }

    public function view(User $user, WorkOrder $order): bool
    {
        if ($this->allows($user, 'work-orders.view-all', $order)) {
            return true;
        }

        return $this->allows($user, 'work-orders.view', $order) && $this->assigned($user, $order);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'work-orders.create');
    }

    public function update(User $user, WorkOrder $order): bool
    {
        return $this->allows($user, 'work-orders.update', $order);
    }

    public function assign(User $user, WorkOrder $order): bool
    {
        return $this->allows($user, 'work-orders.assign', $order);
    }

    public function start(User $user, WorkOrder $order): bool
    {
        return $this->allows($user, 'work-orders.start', $order) && ($user->can('work-orders.view-all') || $this->assigned($user, $order));
    }

    public function complete(User $user, WorkOrder $order): bool
    {
        return $this->allows($user, 'work-orders.complete', $order) && ($user->can('work-orders.view-all') || $this->assigned($user, $order));
    }

    public function reopen(User $user, WorkOrder $order): bool
    {
        return $this->allows($user, 'work-orders.reopen', $order);
    }

    public function cancel(User $user, WorkOrder $order): bool
    {
        return $this->allows($user, 'work-orders.cancel', $order);
    }

    public function hold(User $user, WorkOrder $order): bool
    {
        return $this->allows($user, 'work-orders.update', $order);
    }

    public function fillChecklist(User $user, WorkOrder $order): bool
    {
        return $this->allows($user, 'checklists.fill', $order) && $this->view($user, $order);
    }

    public function uploadFile(User $user, WorkOrder $order): bool
    {
        if (! $this->view($user, $order)) {
            return false;
        }

        return $this->allows($user, 'checklists.fill', $order)
            || $this->allows($user, 'work-orders.update', $order);
    }

    public function scheduleReturn(User $user, WorkOrder $order): bool
    {
        return $this->allows($user, 'work-orders.create', $order);
    }

    public function close(User $user, WorkOrder $order): bool
    {
        return $this->view($user, $order);
    }

    public function addNote(User $user, WorkOrder $order): bool
    {
        return $this->allows($user, 'work-order-notes.add', $order) && $this->view($user, $order);
    }

    public function addEntry(User $user, WorkOrder $order): bool
    {
        if ($this->allows($user, 'work-order-entries.manage', $order)) {
            return true;
        }

        return $this->allows($user, 'work-order-entries.add', $order) && $this->assigned($user, $order);
    }

    private function assigned(User $user, WorkOrder $order): bool
    {
        return $order->technicians()->where('technicians.user_id', $user->id)->exists();
    }
}
