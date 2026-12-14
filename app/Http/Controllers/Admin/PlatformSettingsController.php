<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlatformSettingsRequest;
use App\Services\SettingsResolver;
use App\Support\Audit\AuditLogger;
use App\Support\Authorization\PermissionRegistry;
use App\Support\Settings\SettingCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PlatformSettingsController extends Controller
{
    public function index(SettingsResolver $settings): Response
    {
        $labels = [];
        $defaults = $settings->roleDefaults();

        foreach (PermissionRegistry::all() as $permission) {
            $labels[$permission] = PermissionRegistry::label($permission);
        }

        return Inertia::render('Admin/Settings/Index', [
            'fields' => $this->fields($settings),
            'roles' => collect(RoleName::cases())->map(fn (RoleName $role): array => [
                'name' => $role->value,
                'locked' => $role === RoleName::Admin,
                'permissions' => $defaults[$role->value] ?? [],
            ])->values(),
            'catalog' => PermissionRegistry::grouped(),
            'labels' => $labels,
            'group_titles' => PermissionRegistry::groupTitles(),
        ]);
    }

    public function update(PlatformSettingsRequest $request, SettingsResolver $settings, AuditLogger $audit): RedirectResponse
    {
        $values = $request->validated('values');
        $roles = $request->validated('roles');

        if (! is_array($values) || ! is_array($roles)) {
            throw ValidationException::withMessages(['values' => 'Settings could not be read. Nothing was saved.']);
        }

        foreach ($values as $key => $value) {
            $settings->putPlatform($key, $value);
        }

        $settings->putRoleDefaults($roles);
        $audit->log('platform_settings.updated', 'Updated platform settings.', null, [
            'keys' => array_keys($values),
        ]);

        return back()->with('success', 'Saved.');
    }

    /**
     * @return list<array{key: string, label: string, group: string, type: string, options: list<string>, value: mixed}>
     */
    private function fields(SettingsResolver $settings): array
    {
        $fields = [];

        foreach (SettingCatalog::all() as $key => $definition) {
            $options = $definition['options'] ?? [];
            $fields[] = [
                'key' => $key,
                'label' => $definition['label'],
                'group' => $definition['group'],
                'type' => $definition['type'],
                'options' => $options,
                'value' => $settings->value(null, $key),
            ];
        }

        return $fields;
    }
}
