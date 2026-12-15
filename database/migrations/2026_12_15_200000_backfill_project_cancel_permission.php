<?php

declare(strict_types=1);

use App\Support\Authorization\PermissionCache;
use App\Support\Authorization\PermissionRegistry;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionRegistry::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        Role::query()->where('name', 'admin')->where('guard_name', 'web')->orderBy('id')->each(function (Role $role): void {
            $companyId = $role->getAttribute('company_id');

            if (! is_numeric($companyId)) {
                return;
            }

            setPermissionsTeamId((int) $companyId);

            if (! $role->hasPermissionTo('projects.cancel')) {
                $role->givePermissionTo('projects.cancel');
            }

            app(PermissionCache::class)->bump((int) $companyId);
        });
    }

    public function down(): void
    {
        //
    }
};
