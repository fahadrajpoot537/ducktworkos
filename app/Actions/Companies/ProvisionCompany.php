<?php

declare(strict_types=1);

namespace App\Actions\Companies;

use App\Enums\RoleName;
use App\Models\Company;
use App\Models\CompanyBranding;
use App\Models\CompanyProfile;
use App\Models\CompanySetting;
use App\Models\Skill;
use App\Models\User;
use App\Services\Operations\FieldCatalog;
use App\Services\SettingsResolver;
use App\Support\Authorization\PermissionCache;
use App\Support\Authorization\PermissionRegistry;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class ProvisionCompany
{
    public function scaffold(Company $company, string $legalName): void
    {
        $context = app(TenantContext::class);
        $previous = $context->id();
        $bypassed = $context->isBypassed();
        $context->bypass(false);
        $context->set($company->id);

        try {
            if (CompanyProfile::query()->doesntExist()) {
                CompanyProfile::query()->create([
                    'legal_name' => $legalName,
                ]);
            }

            foreach ($this->defaultSettings($company) as $key => $value) {
                if (CompanySetting::query()->where('key', $key)->doesntExist()) {
                    CompanySetting::query()->create([
                        'key' => $key,
                        'value' => $value,
                    ]);
                }
            }

            if (CompanyBranding::query()->doesntExist()) {
                CompanyBranding::query()->create([
                    'primary_color' => (string) config('unitledger.brand.navy'),
                    'accent_color' => (string) config('unitledger.brand.yellow'),
                    'invoice_footer' => $company->name,
                ]);
            }

            $this->seedRoles($company);
            $this->copySkillSuggestions();
            $this->copyEquipmentSuggestions();
            app(FieldCatalog::class)->seedCompany((int) $company->id);
        } finally {
            $context->bypass($bypassed);
            $context->set($previous);
        }
    }

    public function backfillCatalogs(Company $company): void
    {
        $context = app(TenantContext::class);
        $previous = $context->id();
        $bypassed = $context->isBypassed();
        $context->bypass(false);
        $context->set($company->id);

        try {
            $this->copySkillSuggestions();
            $this->copyEquipmentSuggestions();
            app(FieldCatalog::class)->seedCompany((int) $company->id);
        } finally {
            $context->bypass($bypassed);
            $context->set($previous);
        }
    }

    public function seedRoles(Company $company): void
    {
        $this->createPermissions();
        setPermissionsTeamId($company->id);

        foreach (RoleName::cases() as $roleName) {
            $role = Role::query()
                ->where('company_id', $company->id)
                ->where('name', $roleName->value)
                ->where('guard_name', 'web')
                ->first();

            if (! $role instanceof Role) {
                $role = Role::query()->create([
                    'name' => $roleName->value,
                    'guard_name' => 'web',
                    'company_id' => $company->id,
                ]);
            }

            $role->syncPermissions($this->permissionsFor($roleName));
            $this->rememberRoleRank($role, $roleName);
        }
    }

    /**
     * Adds the current built-in permissions onto existing company roles.
     * Permissions a company already granted stay in place.
     */
    public function ensureRolePermissions(Company $company): void
    {
        $this->createPermissions();
        setPermissionsTeamId($company->id);

        foreach (RoleName::cases() as $roleName) {
            $role = Role::query()
                ->where('company_id', $company->id)
                ->where('name', $roleName->value)
                ->where('guard_name', 'web')
                ->first();

            if (! $role instanceof Role) {
                continue;
            }

            $role->givePermissionTo($this->permissionsFor($roleName));
        }

        app(PermissionCache::class)->bump((int) $company->id);
    }

    /**
     * @return list<string>
     */
    private function permissionsFor(RoleName $roleName): array
    {
        $defaults = app(SettingsResolver::class)->roleDefaults();

        return $defaults[$roleName->value] ?? PermissionRegistry::forRole($roleName);
    }

    private function createPermissions(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (PermissionRegistry::all() as $permission) {
            Permission::query()->firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $registrar->forgetCachedPermissions();
    }

    private function rememberRoleRank(Role $role, RoleName $roleName): void
    {
        $role->forceFill([
            'is_billable' => $roleName === RoleName::Technician,
            'rank' => match ($roleName) {
                RoleName::Admin => 10,
                RoleName::Dispatcher => 20,
                RoleName::Technician, RoleName::Accountant => 30,
            },
        ])->save();
    }

    private function copySkillSuggestions(): void
    {
        $suggestions = DB::table('skill_suggestions')->where('is_active', true)->orderBy('id')->get();

        foreach ($suggestions as $suggestion) {
            if (Skill::query()->where('slug', $suggestion->slug)->exists()) {
                continue;
            }

            Skill::query()->create([
                'name' => $suggestion->name,
                'slug' => $suggestion->slug,
                'category' => $suggestion->category,
                'is_active' => true,
            ]);
        }
    }

    private function copyEquipmentSuggestions(): void
    {
        foreach (DB::table('equipment_type_suggestions')->where('is_active', true)->orderBy('id')->get() as $suggestion) {
            if (DB::table('equipment_types')->where('company_id', app(TenantContext::class)->id())->where('slug', $suggestion->slug)->exists()) {
                continue;
            }

            DB::table('equipment_types')->insert([
                'ulid' => (string) Str::ulid(),
                'company_id' => app(TenantContext::class)->id(),
                'name' => $suggestion->name,
                'slug' => $suggestion->slug,
                'default_life_years' => $suggestion->default_life_years,
                'failure_threshold_count' => $suggestion->failure_threshold_count,
                'failure_window_months' => $suggestion->failure_window_months,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (DB::table('refrigerant_type_suggestions')->where('is_active', true)->orderBy('id')->get() as $suggestion) {
            if (DB::table('refrigerant_types')->where('company_id', app(TenantContext::class)->id())->where('slug', $suggestion->slug)->exists()) {
                continue;
            }

            DB::table('refrigerant_types')->insert([
                'ulid' => (string) Str::ulid(),
                'company_id' => app(TenantContext::class)->id(),
                'name' => $suggestion->name,
                'slug' => $suggestion->slug,
                'is_phased_out' => $suggestion->is_phased_out,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function assign(User $user, RoleName $role): void
    {
        $companyId = $user->company_id;

        if ($companyId === null) {
            return;
        }

        setPermissionsTeamId($companyId);
        $user->syncRoles([$role->value]);
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultSettings(Company $company): array
    {
        return [
            'date_format' => 'Y-m-d',
            'business_hours' => [
                'mon' => ['08:00', '17:00'],
                'tue' => ['08:00', '17:00'],
                'wed' => ['08:00', '17:00'],
                'thu' => ['08:00', '17:00'],
                'fri' => ['08:00', '17:00'],
                'sat' => null,
                'sun' => null,
            ],
            'notifications' => [
                'email' => true,
            ],
            'timezone' => $company->timezone,
            'locale' => $company->locale,
            'currency' => $company->currency,
        ];
    }
}
