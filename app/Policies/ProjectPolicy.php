<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class ProjectPolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'projects.view');
    }

    public function view(User $user, Project $project): bool
    {
        return $this->allows($user, 'projects.view', $project);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'projects.create');
    }

    public function update(User $user, Project $project): bool
    {
        return $this->allows($user, 'projects.update', $project);
    }

    public function approve(User $user, Project $project): bool
    {
        return $this->allows($user, 'projects.approve', $project);
    }

    public function cancel(User $user, Project $project): bool
    {
        return $this->allows($user, 'projects.cancel', $project);
    }

    public function estimate(User $user, Project $project): bool
    {
        return $this->allows($user, 'project-estimates.manage', $project);
    }

    public function changeOrder(User $user, Project $project): bool
    {
        return $this->allows($user, 'change-orders.manage', $project);
    }

    public function approveChange(User $user, Project $project): bool
    {
        return $this->allows($user, 'change-orders.approve', $project);
    }

    public function addCost(User $user, Project $project): bool
    {
        return $this->allows($user, 'project-costs.add', $project);
    }

    public function deposit(User $user, Project $project): bool
    {
        return $this->allows($user, 'project-deposits.manage', $project);
    }

    public function invoice(User $user, Project $project): bool
    {
        return $this->allows($user, 'project-invoices.create', $project);
    }

    public function sendInvoice(User $user, Project $project): bool
    {
        return $this->allows($user, 'project-invoices.send', $project);
    }

    public function profitability(User $user, Project $project): bool
    {
        return $this->allows($user, 'profitability.view', $project);
    }

    public function report(User $user): bool
    {
        return $this->allows($user, 'profitability.view');
    }

    public function settings(User $user): bool
    {
        return $this->allows($user, 'settings.update');
    }
}
