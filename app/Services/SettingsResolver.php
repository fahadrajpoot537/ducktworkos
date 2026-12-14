<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\PlatformSetting;
use App\Models\Scopes\CompanyScope;
use App\Support\Authorization\PermissionRegistry;
use App\Support\Settings\SettingCatalog;
use Illuminate\Support\Facades\Cache;

final class SettingsResolver
{
    public function __construct(private readonly SettingsService $settings) {}

    public function value(?Company $company, string $key): mixed
    {
        $definition = SettingCatalog::get($key);

        if ($company instanceof Company) {
            $override = $this->unwrap($definition, $this->settings->get($company, $key, null));

            if ($override !== null) {
                return $this->normalize($definition, $override);
            }
        }

        $platform = $this->platformValue($key);

        if ($platform !== null) {
            return $this->normalize($definition, $platform);
        }

        return $definition['default'];
    }

    public function integer(?Company $company, string $key): int
    {
        $value = $this->value($company, $key);

        return is_numeric($value) ? (int) $value : 0;
    }

    public function boolean(?Company $company, string $key): bool
    {
        return $this->isTrue($this->value($company, $key));
    }

    public function text(?Company $company, string $key): string
    {
        $value = $this->value($company, $key);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return list<int>
     */
    public function integerList(?Company $company, string $key): array
    {
        $value = $this->value($company, $key);

        return is_array($value) ? array_values(array_map(static fn (mixed $item): int => is_numeric($item) ? (int) $item : 0, $value)) : [];
    }

    /**
     * @return array<string, bool>
     */
    public function booleanMap(?Company $company, string $key): array
    {
        $value = $this->value($company, $key);

        if (! is_array($value)) {
            return [];
        }

        $map = [];

        foreach ($value as $name => $enabled) {
            if (is_string($name)) {
                $map[$name] = $enabled === true;
            }
        }

        return $map;
    }

    public function putPlatform(string $key, mixed $value): void
    {
        $normalized = $this->normalize(SettingCatalog::get($key), $value);
        PlatformSetting::put($key, json_encode($normalized, JSON_THROW_ON_ERROR));
        Cache::forget($this->platformCacheKey());
    }

    public function putCompany(Company $company, string $key, mixed $value): void
    {
        $definition = SettingCatalog::get($key);
        $normalized = $this->normalize($definition, $value);
        $wrap = $definition['wrap'] ?? null;
        $stored = is_string($wrap) ? [$wrap => $normalized] : $normalized;

        if (! is_array($stored)) {
            $stored = ['value' => $stored];
        }

        $this->settings->put($company, [$key => $stored]);
    }

    public function clearCompany(Company $company, string $key): void
    {
        SettingCatalog::get($key);
        CompanySetting::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $company->id)
            ->where('key', $key)
            ->delete();
        $this->settings->forget($company);
    }

    /**
     * @return array<string, list<string>>
     */
    public function roleDefaults(): array
    {
        $raw = $this->platformRows()['roles.default_matrix'] ?? null;
        $stored = is_string($raw) ? json_decode($raw, true) : null;
        $known = PermissionRegistry::all();
        $defaults = [];

        foreach (RoleName::cases() as $role) {
            $fromStore = is_array($stored) && isset($stored[$role->value]) && is_array($stored[$role->value])
                ? $stored[$role->value]
                : PermissionRegistry::forRole($role);
            $clean = [];

            foreach ($fromStore as $permission) {
                if (is_string($permission) && in_array($permission, $known, true)) {
                    $clean[] = $permission;
                }
            }

            $defaults[$role->value] = $role === RoleName::Admin
                ? $known
                : array_values(array_unique($clean));
        }

        return $defaults;
    }

    /**
     * @param  array<string, mixed>  $roles
     */
    public function putRoleDefaults(array $roles): void
    {
        $known = PermissionRegistry::all();
        $clean = [];

        foreach (RoleName::cases() as $role) {
            $incoming = $roles[$role->value] ?? PermissionRegistry::forRole($role);
            $permissions = [];

            if (is_array($incoming)) {
                foreach ($incoming as $permission) {
                    if (is_string($permission) && in_array($permission, $known, true)) {
                        $permissions[] = $permission;
                    }
                }
            }

            $clean[$role->value] = $role === RoleName::Admin
                ? $known
                : array_values(array_unique($permissions));
        }

        PlatformSetting::put('roles.default_matrix', json_encode($clean, JSON_THROW_ON_ERROR));
        Cache::forget($this->platformCacheKey());
    }

    /**
     * @param  array{label: string, group: string, type: string, default: mixed, wrap?: string, options?: list<string>, min?: int, max?: int}  $definition
     */
    private function unwrap(array $definition, mixed $stored): mixed
    {
        if ($stored === null) {
            return null;
        }

        $wrap = $definition['wrap'] ?? null;

        if (! is_string($wrap)) {
            return $stored;
        }

        if (! is_array($stored) || ! array_key_exists($wrap, $stored)) {
            return null;
        }

        return $stored[$wrap];
    }

    private function platformValue(string $key): mixed
    {
        $raw = $this->platformRows()[$key] ?? null;

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        return $raw;
    }

    /**
     * @param  array{label: string, group: string, type: string, default: mixed, wrap?: string, options?: list<string>, min?: int, max?: int}  $definition
     */
    private function normalize(array $definition, mixed $value): mixed
    {
        return match ($definition['type']) {
            'integer' => $this->normalizeInteger($definition, $value),
            'boolean' => $this->isTrue($value),
            'enum' => $this->normalizeEnum($definition, $value),
            'integer_list' => $this->normalizeIntegerList($value),
            'boolean_map' => $this->normalizeBooleanMap($definition, $value),
            default => is_scalar($value) ? (string) $value : (is_string($definition['default']) ? $definition['default'] : ''),
        };
    }

    /**
     * @param  array{label: string, group: string, type: string, default: mixed, wrap?: string, options?: list<string>, min?: int, max?: int}  $definition
     */
    private function normalizeInteger(array $definition, mixed $value): int
    {
        $number = is_numeric($value) ? (int) $value : (is_int($definition['default']) ? $definition['default'] : 0);
        $min = $definition['min'] ?? null;
        $max = $definition['max'] ?? null;

        if (is_int($min) && $number < $min) {
            return $min;
        }

        if (is_int($max) && $number > $max) {
            return $max;
        }

        return $number;
    }

    /**
     * @param  array{label: string, group: string, type: string, default: mixed, wrap?: string, options?: list<string>, min?: int, max?: int}  $definition
     */
    private function normalizeEnum(array $definition, mixed $value): string
    {
        $options = $definition['options'] ?? [];
        $fallback = is_string($definition['default']) ? $definition['default'] : '';

        return is_string($value) && in_array($value, $options, true) ? $value : $fallback;
    }

    /**
     * @return list<int>
     */
    private function normalizeIntegerList(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (! is_array($value)) {
            return [];
        }

        $list = [];

        foreach ($value as $item) {
            if (is_numeric($item)) {
                $list[] = (int) $item;
            }
        }

        return $list;
    }

    /**
     * @param  array{label: string, group: string, type: string, default: mixed, wrap?: string, options?: list<string>, min?: int, max?: int}  $definition
     * @return array<string, bool>
     */
    private function normalizeBooleanMap(array $definition, mixed $value): array
    {
        $default = is_array($definition['default']) ? $definition['default'] : [];
        $map = [];

        foreach ($default as $name => $fallback) {
            if (! is_string($name)) {
                continue;
            }

            $incoming = is_array($value) && array_key_exists($name, $value) ? $value[$name] : $fallback;
            $map[$name] = $this->isTrue($incoming);
        }

        return $map;
    }

    private function isTrue(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1';
    }

    /**
     * @return array<string, string>
     */
    private function platformRows(): array
    {
        $rows = Cache::remember($this->platformCacheKey(), 3600, function (): array {
            return PlatformSetting::query()->pluck('value', 'key')->all();
        });

        $clean = [];

        foreach ($rows as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private function platformCacheKey(): string
    {
        return 'platform-setting-values';
    }
}
