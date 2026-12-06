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
            'users.view',
            'users.invite',
            'users.update',
            'users.disable',
            'technicians.view',
            'technicians.create',
            'technicians.update',
            'technicians.deactivate',
            'skills.manage',
            'subscription.view',
            'subscription.manage-billing',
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

        $ids = DB::table($permissions)->whereIn('name', $names)->where('guard_name', 'web')->pluck('id', 'name');
        $grants = [
            'admin' => $names,
            'dispatcher' => [
                'technicians.view',
                'technicians.create',
                'technicians.update',
                'technicians.deactivate',
                'skills.manage',
            ],
            'accountant' => ['subscription.view'],
        ];

        foreach ($grants as $roleName => $permissionNames) {
            $roleIds = DB::table($roles)->where('name', $roleName)->where('guard_name', 'web')->pluck('id');

            foreach ($roleIds as $roleId) {
                foreach ($permissionNames as $permissionName) {
                    $permissionId = $ids[$permissionName] ?? null;

                    if (! is_numeric($permissionId) || ! is_numeric($roleId)) {
                        continue;
                    }

                    $linked = DB::table($pivot)
                        ->where('role_id', $roleId)
                        ->where('permission_id', $permissionId)
                        ->exists();

                    if (! $linked) {
                        DB::table($pivot)->insert([
                            'role_id' => (int) $roleId,
                            'permission_id' => (int) $permissionId,
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Permissions stay. Removing them would break roles that already use them.
    }
};
