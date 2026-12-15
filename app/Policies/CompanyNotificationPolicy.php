<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CompanyNotification;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class CompanyNotificationPolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'audit.view');
    }

    public function view(User $user, CompanyNotification $notification): bool
    {
        return $this->allows($user, 'audit.view', $notification);
    }
}
