<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Models\User;
use App\Support\Impersonation\ImpersonationManager;
use Illuminate\Database\Eloquent\Model;

trait ChecksCompanyPermission
{
    public function before(User $user): ?bool
    {
        if ($user->is_super_admin && ! app(ImpersonationManager::class)->active()) {
            return true;
        }

        return null;
    }

    protected function allows(User $user, string $permission, ?Model $model = null): bool
    {
        if ($model !== null) {
            $companyId = $model->getAttribute('company_id');

            if (! is_numeric($companyId) || (int) $user->company_id !== (int) $companyId) {
                abort(404);
            }
        }

        if ($user->company_id !== null) {
            setPermissionsTeamId($user->company_id);
        }

        return $user->hasPermissionTo($permission);
    }
}
