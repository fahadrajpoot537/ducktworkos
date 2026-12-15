<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ChecklistTemplate;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class ChecklistTemplatePolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'checklists.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, ChecklistTemplate $template): bool
    {
        return $this->allows($user, 'checklists.manage', $template);
    }
}
