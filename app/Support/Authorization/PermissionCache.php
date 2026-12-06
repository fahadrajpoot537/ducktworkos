<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\User;
use App\Support\Impersonation\ImpersonationManager;
use Illuminate\Support\Facades\Cache;

final class PermissionCache
{
    /**
     * @return list<string>
     */
    public function namesFor(User $user): array
    {
        if ($user->is_super_admin && ! app(ImpersonationManager::class)->active()) {
            return PermissionRegistry::all();
        }

        $companyId = (int) $user->company_id;

        if ($companyId === 0) {
            return [];
        }

        $version = (int) Cache::get($this->versionKey($companyId), 1);
        $key = 'company:'.$companyId.':user:'.$user->getKey().':permissions:v'.$version;

        /** @var list<string> $names */
        $names = Cache::remember($key, 3600, function () use ($user, $companyId): array {
            setPermissionsTeamId($companyId);

            return $user->getAllPermissions()->pluck('name')->map(static fn (mixed $name): string => (string) $name)->values()->all();
        });

        return $names;
    }

    public function bump(int $companyId): void
    {
        $key = $this->versionKey($companyId);

        if (! Cache::has($key)) {
            Cache::forever($key, 2);

            return;
        }

        Cache::increment($key);
    }

    private function versionKey(int $companyId): string
    {
        return 'company:'.$companyId.':perm-version';
    }
}
