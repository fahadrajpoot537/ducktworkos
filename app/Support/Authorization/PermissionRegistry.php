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
            'work-orders.view',
            'work-orders.view-all',
            'work-orders.create',
            'work-orders.update',
            'work-orders.assign',
            'work-orders.start',
            'work-orders.complete',
            'work-orders.reopen',
            'work-orders.cancel',
            'work-order-notes.add',
            'work-order-entries.add',
            'work-order-entries.manage',
            'checklists.manage',
            'checklists.fill',
            'quotes.view',
            'quotes.create',
            'quotes.send',
            'quotes.manage',
            'service-invoices.view',
            'service-invoices.create',
            'service-invoices.send',
            'service-invoices.record-payment',
            'service-invoices.void',
            'dispatch.view',
            'dispatch.manage',
            'work-order-types.manage',
            'labor-rates.manage',
            'billing-settings.manage',
            'agreements.view',
            'agreements.create',
            'agreements.update',
            'agreements.activate',
            'agreements.cancel',
            'agreements.renew',
            'agreement-templates.manage',
            'projects.view',
            'projects.create',
            'projects.update',
            'projects.approve',
            'projects.cancel',
            'project-estimates.manage',
            'change-orders.manage',
            'change-orders.approve',
            'project-costs.add',
            'project-deposits.manage',
            'project-invoices.create',
            'project-invoices.send',
            'profitability.view',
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
                'work-orders.view',
                'work-orders.view-all',
                'work-orders.create',
                'work-orders.update',
                'work-orders.assign',
                'work-orders.start',
                'work-orders.complete',
                'work-order-notes.add',
                'work-order-entries.add',
                'work-order-entries.manage',
                'checklists.manage',
                'checklists.fill',
                'quotes.view',
                'quotes.create',
                'quotes.send',
                'quotes.manage',
                'service-invoices.view',
                'service-invoices.create',
                'service-invoices.send',
                'service-invoices.record-payment',
                'dispatch.view',
                'dispatch.manage',
                'work-order-types.manage',
                'labor-rates.manage',
                'agreements.view',
                'agreements.create',
                'agreements.update',
                'agreement-templates.manage',
                'projects.view',
                'projects.create',
                'projects.update',
                'project-estimates.manage',
                'change-orders.manage',
                'project-costs.add',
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
                'work-orders.view',
                'work-orders.start',
                'work-orders.complete',
                'work-order-notes.add',
                'work-order-entries.add',
                'checklists.fill',
            ],
            RoleName::Accountant => [
                'customers.view',
                'locations.view',
                'equipment.view',
                'equipment.files.view',
                'equipment.history.view',
                'audit.view',
                'subscription.view',
                'work-orders.view',
                'work-orders.view-all',
                'quotes.view',
                'service-invoices.view',
                'service-invoices.create',
                'service-invoices.send',
                'service-invoices.record-payment',
                'service-invoices.void',
                'agreements.view',
                'projects.view',
                'project-deposits.manage',
                'project-invoices.create',
                'project-invoices.send',
                'profitability.view',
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

    public static function label(string $permission): string
    {
        return self::phrases()[$permission] ?? ucwords(str_replace(['.', '-', '_'], ' ', $permission));
    }

    /**
     * @return array<string, string>
     */
    public static function groupTitles(): array
    {
        return [
            'customers' => 'Customers',
            'locations' => 'Locations',
            'equipment' => 'Equipment',
            'technicians' => 'Technicians',
            'skills' => 'Skills',
            'audit' => 'Audit',
            'subscription' => 'Subscription',
            'settings' => 'Settings',
            'team' => 'Team',
            'work-orders' => 'Jobs',
            'work-order-notes' => 'Job notes',
            'work-order-entries' => 'Time and materials',
            'checklists' => 'Checklists',
            'quotes' => 'Quotes',
            'service-invoices' => 'Service invoices',
            'dispatch' => 'Dispatch',
            'work-order-types' => 'Job types',
            'labor-rates' => 'Labor rates',
            'billing-settings' => 'Billing settings',
            'agreements' => 'Agreements',
            'agreement-templates' => 'Agreement templates',
            'projects' => 'Projects',
            'project-estimates' => 'Estimates',
            'change-orders' => 'Change orders',
            'project-costs' => 'Project costs',
            'project-deposits' => 'Deposits',
            'project-invoices' => 'Project invoices',
            'profitability' => 'Profitability',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function phrases(): array
    {
        return [
            'work-orders.view' => 'View assigned jobs',
            'work-orders.view-all' => 'View every job',
            'work-orders.create' => 'Create jobs',
            'work-orders.update' => 'Edit jobs',
            'work-orders.assign' => 'Assign technicians',
            'work-orders.start' => 'Start a job',
            'work-orders.complete' => 'Complete a job',
            'work-orders.reopen' => 'Reopen a job',
            'work-orders.cancel' => 'Cancel a job',
            'work-order-notes.add' => 'Add job notes',
            'work-order-entries.add' => 'Add time and materials',
            'work-order-entries.manage' => 'Edit time and materials',
            'checklists.fill' => 'Fill checklists',
            'checklists.manage' => 'Manage checklist templates',
            'quotes.view' => 'View quotes',
            'quotes.create' => 'Create quotes',
            'quotes.send' => 'Send quotes',
            'quotes.manage' => 'Edit quotes',
            'service-invoices.view' => 'View service invoices',
            'service-invoices.create' => 'Create service invoices',
            'service-invoices.send' => 'Send service invoices',
            'service-invoices.record-payment' => 'Record payments',
            'service-invoices.void' => 'Void service invoices',
            'dispatch.view' => 'View the dispatch board',
            'dispatch.manage' => 'Assign and reschedule',
            'work-order-types.manage' => 'Manage job types',
            'labor-rates.manage' => 'Manage labor rates',
            'billing-settings.manage' => 'Manage billing settings',
            'agreements.view' => 'View agreements',
            'agreements.create' => 'Create agreements',
            'agreements.update' => 'Edit agreements',
            'agreements.activate' => 'Activate agreements',
            'agreements.cancel' => 'Cancel agreements',
            'agreements.renew' => 'Renew agreements',
            'agreement-templates.manage' => 'Manage agreement templates',
            'projects.view' => 'View projects',
            'projects.create' => 'Create projects',
            'projects.update' => 'Edit projects',
            'projects.approve' => 'Approve projects',
            'projects.cancel' => 'Cancel projects',
            'project-estimates.manage' => 'Manage estimates',
            'change-orders.manage' => 'Draft change orders',
            'change-orders.approve' => 'Approve change orders',
            'project-costs.add' => 'Add project costs',
            'project-deposits.manage' => 'Manage deposits',
            'project-invoices.create' => 'Create project invoices',
            'project-invoices.send' => 'Send project invoices',
            'profitability.view' => 'View profitability',
            'equipment.files.view' => 'View equipment files',
            'equipment.files.upload' => 'Upload equipment files',
            'equipment.files.delete' => 'Delete equipment files',
            'equipment.history.view' => 'View equipment history',
            'equipment.history.add' => 'Add equipment history',
            'locations.view-access-notes' => 'View access notes',
        ];
    }
}
