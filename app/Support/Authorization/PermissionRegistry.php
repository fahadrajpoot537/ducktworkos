<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Enums\RoleName;

final class PermissionRegistry
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            'customers.view',
            'customers.create',
            'customers.update',
            'customers.archive',
            'locations.view',
            'locations.create',
            'locations.update',
            'locations.archive',
            'locations.view-access-notes',
            'equipment.view',
            'equipment.create',
            'equipment.update',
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
            'users.manage',
            'users.view',
            'users.invite',
            'users.update',
            'users.disable',
            'roles.manage',
            'company.update',
            'branding.update',
            'settings.update',
            'audit.view',
            'technicians.manage',
            'technicians.view',
            'technicians.create',
            'technicians.update',
            'technicians.deactivate',
            'skills.manage',
            'subscription.view',
            'subscription.manage-billing',
        ];
    }

    /**
     * @return list<string>
     */
    public static function resources(): array
    {
        return [
            'customers',
            'locations',
            'equipment',
            'equipment-types',
            'refrigerant-types',
            'users',
            'roles',
            'company',
            'branding',
            'settings',
            'audit',
            'technicians',
            'skills',
            'subscription',
        ];
    }

    /**
     * @return list<string>
     */
    public static function forRole(RoleName $role): array
    {
        return match ($role) {
            RoleName::Admin => self::all(),
            RoleName::Dispatcher => [
                'customers.view',
                'customers.create',
                'customers.update',
                'locations.view',
                'locations.create',
                'locations.update',
                'locations.view-access-notes',
                'equipment.view',
                'equipment.create',
                'equipment.update',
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
                'technicians.manage',
                'technicians.view',
                'technicians.create',
                'technicians.update',
                'technicians.deactivate',
                'skills.manage',
            ],
            RoleName::Technician => [
                'customers.view',
                'locations.view',
                'locations.view-access-notes',
                'equipment.view',
                'equipment.files.view',
                'equipment.files.upload',
                'equipment.history.view',
                'equipment.history.add',
            ],
            RoleName::Accountant => [
                'customers.view',
                'locations.view',
                'equipment.view',
                'equipment.files.view',
                'equipment.history.view',
                'audit.view',
                'subscription.view',
            ],
        };
    }

    /**
     * Permissions grouped for the role editor.
     *
     * @return array<string, list<string>>
     */
    public static function grouped(): array
    {
        $grouped = [];

        foreach (self::all() as $permission) {
            $resource = strstr($permission, '.', true);

            if (! is_string($resource)) {
                continue;
            }

            $grouped[$resource][] = $permission;
        }

        return $grouped;
    }
}
