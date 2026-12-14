<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Idempotent default catalogs and company settings for jobs, agreements, and projects.
 */
final class FieldCatalog
{
    public function seedCompany(int $companyId): void
    {
        $this->seedWorkOrders($companyId);
        $this->seedAgreements($companyId);
        $this->seedSettings($companyId);
    }

    public function seedWorkOrders(int $companyId): void
    {
        if (! SchemaReady::has('work_order_types')) {
            return;
        }

        $types = [
            ['Repair', 'repair', 'repair'],
            ['Maintenance', 'maintenance', 'maintenance'],
            ['Installation', 'installation', 'visit'],
            ['Inspection', 'inspection', 'visit'],
            ['Callback', 'callback', 'repair'],
        ];

        foreach ($types as [$name, $slug, $history]) {
            $this->insert('work_order_types', $companyId, $slug, [
                'name' => $name,
                'history_event_type' => $history,
                'is_active' => true,
            ]);
        }

        $priorities = [
            ['Emergency', 'emergency', 1],
            ['High', 'high', 2],
            ['Normal', 'normal', 3],
            ['Low', 'low', 4],
        ];

        foreach ($priorities as [$name, $slug, $rank]) {
            $this->insert('work_order_priorities', $companyId, $slug, [
                'name' => $name,
                'rank' => $rank,
                'is_active' => true,
            ]);
        }

        $actions = [
            ['Close', 'close', 1],
            ['Repair', 'repair', 2],
            ['Quote replacement', 'quote_replacement', 3],
            ['Schedule return', 'schedule_return', 4],
            ['Convert to project', 'convert_to_project', 5],
        ];

        foreach ($actions as [$name, $slug, $sort]) {
            $this->insert('recommended_actions', $companyId, $slug, [
                'name' => $name,
                'sort' => $sort,
                'is_active' => true,
            ]);
        }

        if (! DB::table('labor_rates')->where('company_id', $companyId)->where('name', 'Standard')->exists()) {
            $cents = (int) PlatformSetting::get('work_orders.default_labor_rate_cents', '9500');
            DB::table('labor_rates')->insert([
                'ulid' => (string) Str::ulid(),
                'company_id' => $companyId,
                'name' => 'Standard',
                'hourly_rate_cents' => max(0, $cents),
                'is_default' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->seedChecklist($companyId, 'RTU PM', 'rtu-pm', 'maintenance', 'rtu', [
            ['Filters and belts', 'check', true],
            ['Supply temperature', 'number', true],
            ['Notes', 'text', false],
            ['Nameplate photo', 'photo_required', true],
            ['Customer signature', 'signature_required', true],
        ]);
        $this->seedChecklist($companyId, 'Split system PM', 'split-pm', 'maintenance', 'split-system', [
            ['Coil and drain', 'check', true],
            ['Temperature split', 'number', false],
            ['Indoor photo', 'photo_required', true],
            ['Customer signature', 'signature_required', true],
        ]);
    }

    public function seedAgreements(int $companyId): void
    {
        if (! SchemaReady::has('agreement_templates')) {
            return;
        }

        $typeId = DB::table('equipment_types')->where('company_id', $companyId)->where('slug', 'rtu')->value('id');
        $checklistId = DB::table('checklist_templates')->where('company_id', $companyId)->where('slug', 'rtu-pm')->value('id');

        $this->insert('agreement_templates', $companyId, 'semi-annual-rtu-pm', [
            'name' => 'Semi-annual RTU PM',
            'equipment_type_id' => $typeId,
            'cadence' => 'semi_annual',
            'interval_months' => 6,
            'visits_per_year' => 2,
            'included_labor_hours' => 4,
            'materials_cap_cents' => 15000,
            'exclusions' => 'Refrigerant, major parts, and after-hours calls are excluded.',
            'sla_response_hours' => 24,
            'checklist_template_id' => $checklistId,
            'default_price_cents' => 180000,
            'is_active' => true,
        ]);
    }

    public function seedSettings(int $companyId): void
    {
        $markup = (int) PlatformSetting::get('projects.default_markup_bps', '2000');
        $lead = (int) PlatformSetting::get('agreements.lead_days', '14');
        $buckets = PlatformSetting::get('agreements.renewal_buckets', '30,60,90');
        $days = array_values(array_filter(array_map('intval', explode(',', (string) $buckets))));

        $rows = [
            'work_orders.tax_rate_bps' => ['bps' => 0],
            'work_orders.availability_policy' => ['mode' => 'warn'],
            'work_orders.notifications' => [
                'job_scheduled' => true,
                'job_assigned' => true,
                'invoice_sent' => true,
                'quote_sent' => true,
            ],
            'agreements.lead_days' => ['days' => $lead > 0 ? $lead : 14],
            'agreements.visit_window_days' => ['days' => max(0, (int) PlatformSetting::get('agreements.visit_window_days', '7'))],
            'agreements.missed_grace_days' => ['days' => 2],
            'agreements.reminder_offsets' => ['days' => $days === [] ? [90, 60, 30] : $days],
            'agreements.usage_warn_percent' => ['percent' => 80],
            'agreements.reminders_enabled' => ['enabled' => true],
            'agreements.reminder_intro' => ['text' => 'Your service agreement is coming up for renewal.'],
            'projects.retainage_bps' => ['bps' => 0],
            'projects.default_markup_bps' => ['bps' => max(0, $markup)],
            'projects.over_budget_notify' => ['enabled' => true],
        ];

        foreach ($rows as $key => $value) {
            $exists = DB::table('company_settings')->where('company_id', $companyId)->where('key', $key)->exists();

            if ($exists) {
                continue;
            }

            DB::table('company_settings')->insert([
                'company_id' => $companyId,
                'key' => $key,
                'value' => json_encode($value),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function seedPlatform(): void
    {
        $settings = [
            'work_orders.default_labor_rate_cents' => '9500',
            'work_orders.signature_max_bytes' => '1048576',
            'agreements.lead_days' => '14',
            'agreements.visit_window_days' => '7',
            'work_orders.note_visibility' => 'internal,customer',
            'agreements.renewal_buckets' => '30,60,90',
            'projects.over_budget_threshold_percent' => '10',
            'projects.default_markup_bps' => '2000',
            'checklists.item_types' => 'check,number,text,photo_required,signature_required',
        ];

        foreach ($settings as $key => $value) {
            if (DB::table('platform_settings')->where('key', $key)->exists()) {
                continue;
            }

            DB::table('platform_settings')->insert([
                'key' => $key,
                'value' => $value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @param  list<array{0: string, 1: string, 2: bool}>  $items
     */
    private function seedChecklist(int $companyId, string $name, string $slug, string $typeSlug, string $equipmentSlug, array $items): void
    {
        if (! DB::table('checklist_templates')->where('company_id', $companyId)->where('slug', $slug)->exists()) {
            $typeId = DB::table('work_order_types')->where('company_id', $companyId)->where('slug', $typeSlug)->value('id');
            $equipmentTypeId = DB::table('equipment_types')->where('company_id', $companyId)->where('slug', $equipmentSlug)->value('id');
            $templateId = DB::table('checklist_templates')->insertGetId([
                'ulid' => (string) Str::ulid(),
                'company_id' => $companyId,
                'name' => $name,
                'slug' => $slug,
                'work_order_type_id' => $typeId,
                'equipment_type_id' => $equipmentTypeId,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sort = 1;

            foreach ($items as [$label, $itemType, $required]) {
                DB::table('checklist_template_items')->insert([
                    'ulid' => (string) Str::ulid(),
                    'company_id' => $companyId,
                    'checklist_template_id' => $templateId,
                    'label' => $label,
                    'item_type' => $itemType,
                    'is_required' => $required,
                    'sort' => $sort,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $sort++;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function insert(string $table, int $companyId, string $slug, array $values): void
    {
        if (! DB::getSchemaBuilder()->hasTable($table)) {
            return;
        }

        if (DB::table($table)->where('company_id', $companyId)->where('slug', $slug)->exists()) {
            return;
        }

        DB::table($table)->insert([
            'ulid' => (string) Str::ulid(),
            'company_id' => $companyId,
            'slug' => $slug,
            ...$values,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
