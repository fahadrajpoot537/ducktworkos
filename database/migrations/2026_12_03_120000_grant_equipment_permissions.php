<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = config('permission.table_names.permissions');
        $roles = config('permission.table_names.roles');
        $pivot = config('permission.table_names.role_has_permissions');

        if (! is_string($permissions) || ! is_string($roles) || ! is_string($pivot)) {
            return;
        }

        $now = now();
        $names = [
            'customers.archive',
            'locations.archive',
            'locations.view-access-notes',
            'equipment.decommission',
            'equipment.move',
            'equipment.replace',
            'equipment.regenerate-qr',
            'equipment.dismiss-flag',
            'equipment.files.view',
            'equipment.files.upload',
            'equipment.files.delete',
            'equipment.history.view',
            'equipment.history.add',
            'equipment-types.manage',
            'refrigerant-types.manage',
        ];

        foreach ($names as $name) {
            $exists = DB::table($permissions)->where('name', $name)->where('guard_name', 'web')->exists();

            if (! $exists) {
                DB::table($permissions)->insert([
                    'name' => $name,
                    'guard_name' => 'web',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $ids = DB::table($permissions)->where('guard_name', 'web')->pluck('id', 'name');
        $grants = [
            'admin' => $names,
            'dispatcher' => [
                'locations.view-access-notes',
                'equipment.move',
                'equipment.replace',
                'equipment.dismiss-flag',
                'equipment.files.view',
                'equipment.files.upload',
                'equipment.files.delete',
                'equipment.history.view',
                'equipment.history.add',
                'equipment-types.manage',
                'refrigerant-types.manage',
            ],
            'technician' => [
                'locations.view-access-notes',
                'equipment.files.view',
                'equipment.files.upload',
                'equipment.history.view',
                'equipment.history.add',
            ],
            'accountant' => [
                'equipment.files.view',
                'equipment.history.view',
            ],
        ];

        foreach ($grants as $roleName => $permissionNames) {
            $roleIds = DB::table($roles)->where('name', $roleName)->where('guard_name', 'web')->pluck('id');

            foreach ($roleIds as $roleId) {
                foreach ($permissionNames as $permissionName) {
                    $permissionId = $ids[$permissionName] ?? null;

                    if (! is_numeric($permissionId) || ! is_numeric($roleId)) {
                        continue;
                    }

                    $linked = DB::table($pivot)->where('role_id', $roleId)->where('permission_id', $permissionId)->exists();

                    if (! $linked) {
                        DB::table($pivot)->insert([
                            'role_id' => (int) $roleId,
                            'permission_id' => (int) $permissionId,
                        ]);
                    }
                }
            }
        }

        $updateId = $ids['equipment.update'] ?? null;
        $technicianIds = DB::table($roles)->where('name', 'technician')->where('guard_name', 'web')->pluck('id');

        if (is_numeric($updateId)) {
            DB::table($pivot)->whereIn('role_id', $technicianIds)->where('permission_id', $updateId)->delete();
        }
    }

    public function down(): void
    {
        // Permissions stay. Removing them would break roles that already use them.
    }
};
