<?php

declare(strict_types=1);

namespace App\Support\Settings;

use InvalidArgumentException;

final class SettingCatalog
{
    /**
     * @return array<string, array{label: string, group: string, type: string, default: mixed, wrap?: string, options?: list<string>, min?: int, max?: int}>
     */
    public static function all(): array
    {
        return [
            'work_orders.tax_rate_bps' => self::integer('Tax rate (basis points)', 'Jobs', 0, 'bps', 0, 10000),
            'work_orders.invoice_due_days' => self::integer('Invoice due (days)', 'Jobs', 14, 'days', 0, 365),
            'work_orders.availability_policy' => [
                'label' => 'Availability check',
                'group' => 'Jobs',
                'type' => 'enum',
                'default' => 'warn',
                'wrap' => 'mode',
                'options' => ['warn', 'block'],
            ],
            'work_orders.default_labor_rate_cents' => self::integer('Default labor rate (cents)', 'Jobs', 9500, null, 0, 100000000),
            'work_orders.signature_max_bytes' => self::integer('Signature size limit (bytes)', 'Jobs', 1048576, null, 1024, 10485760),
            'work_orders.note_visibility' => self::text('Note visibility options', 'Jobs', 'internal,customer'),
            'work_orders.notifications' => [
                'label' => 'Job notification emails',
                'group' => 'Jobs',
                'type' => 'boolean_map',
                'default' => [
                    'job_scheduled' => true,
                    'job_assigned' => true,
                    'invoice_sent' => true,
                    'quote_sent' => true,
                ],
            ],
            'technician.can_edit_equipment' => self::boolean('Technicians may edit nameplate data', 'Equipment', false, 'enabled'),
            'equipment.warranty_expiring_days' => self::integer('Warranty expiring window (days)', 'Equipment', 60, 'days', 0, 3650),
            'equipment.files.max_bytes' => self::integer('File size limit (bytes)', 'Equipment', 10485760, null, 1024, 52428800),
            'equipment.files.max_per_unit' => self::integer('Files per unit', 'Equipment', 20, null, 1, 200),
            'equipment.files.retention_days' => self::integer('Deleted file retention (days)', 'Equipment', 30, null, 1, 3650),
            'equipment.files.allowed' => self::text('Allowed file extensions', 'Equipment', 'jpg,png,webp,gif,bmp,tiff,heic,heif,avif,pdf,txt,csv,doc,docx,xls,xlsx,ppt,pptx'),
            'agreements.lead_days' => self::integer('Agreement lead time (days)', 'Agreements', 14, 'days', 0, 365),
            'agreements.visit_window_days' => self::integer('Visit window (days)', 'Agreements', 7, 'days', 0, 365),
            'agreements.missed_grace_days' => self::integer('Missed-visit grace (days)', 'Agreements', 2, 'days', 0, 365),
            'agreements.reminder_offsets' => self::integerList('Renewal reminder offsets (days)', 'Agreements', [90, 60, 30], 'days'),
            'agreements.renewal_buckets' => self::integerList('Renewal pipeline (days)', 'Agreements', [30, 60, 90], 'days'),
            'agreements.usage_warn_percent' => self::integer('Usage warning percent', 'Agreements', 80, 'percent', 1, 100),
            'agreements.reminders_enabled' => self::boolean('Agreement reminder emails', 'Agreements', true, 'enabled'),
            'agreements.reminder_intro' => self::text('Agreement reminder introduction', 'Agreements', 'Your service agreement is coming up for renewal.', 'text'),
            'projects.over_budget_threshold_percent' => self::integer('Over-budget threshold (percent)', 'Projects', 10, 'percent', 0, 100),
            'projects.default_markup_bps' => self::integer('Default markup (basis points)', 'Projects', 2000, 'bps', 0, 10000),
            'projects.retainage_bps' => self::integer('Retainage (basis points)', 'Projects', 0, 'bps', 0, 10000),
            'projects.default_contingency_bps' => self::integer('Default contingency (basis points)', 'Projects', 0, 'bps', 0, 10000),
            'projects.cost_categories' => self::text('Project cost categories', 'Projects', 'labor,material,subcontract,equipment,other'),
            'projects.over_budget_notify' => self::boolean('Email when a project crosses budget', 'Projects', true, 'enabled'),
        ];
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    /**
     * @return array{label: string, group: string, type: string, default: mixed, wrap?: string, options?: list<string>, min?: int, max?: int}
     */
    public static function get(string $key): array
    {
        $all = self::all();

        if (! isset($all[$key])) {
            throw new InvalidArgumentException('Unknown setting.');
        }

        return $all[$key];
    }

    /**
     * @return array{label: string, group: string, type: string, default: int, wrap?: string, min: int, max: int}
     */
    private static function integer(string $label, string $group, int $default, ?string $wrap, int $min, int $max): array
    {
        $definition = [
            'label' => $label,
            'group' => $group,
            'type' => 'integer',
            'default' => $default,
            'min' => $min,
            'max' => $max,
        ];

        $definition['wrap'] = $wrap ?? 'value';

        return $definition;
    }

    /**
     * @return array{label: string, group: string, type: string, default: bool, wrap: string}
     */
    private static function boolean(string $label, string $group, bool $default, string $wrap): array
    {
        return [
            'label' => $label,
            'group' => $group,
            'type' => 'boolean',
            'default' => $default,
            'wrap' => $wrap,
        ];
    }

    /**
     * @return array{label: string, group: string, type: string, default: string, wrap: string}
     */
    private static function text(string $label, string $group, string $default, string $wrap = 'value'): array
    {
        return [
            'label' => $label,
            'group' => $group,
            'type' => 'string',
            'default' => $default,
            'wrap' => $wrap,
        ];
    }

    /**
     * @param  list<int>  $default
     * @return array{label: string, group: string, type: string, default: list<int>, wrap: string}
     */
    private static function integerList(string $label, string $group, array $default, string $wrap): array
    {
        return [
            'label' => $label,
            'group' => $group,
            'type' => 'integer_list',
            'default' => $default,
            'wrap' => $wrap,
        ];
    }
}
