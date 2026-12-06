<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Scopes\CompanyScope;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;

final class SettingsService
{
    /**
     * @return array<string, mixed>
     */
    public function all(Company $company): array
    {
        $key = $this->key($company);

        /** @var array<string, mixed> $settings */
        $settings = Cache::remember($key, 3600, function () use ($company): array {
            return CompanySetting::withoutGlobalScope(CompanyScope::class)
                ->where('company_id', $company->id)
                ->get(['key', 'value'])
                ->mapWithKeys(static fn (CompanySetting $setting): array => [$setting->key => $setting->value])
                ->all();
        });

        return $settings;
    }

    public function get(Company $company, string $key, mixed $default = null): mixed
    {
        $all = $this->all($company);

        return $all[$key] ?? $default;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function put(Company $company, array $values): void
    {
        $context = app(TenantContext::class);
        $previous = $context->id();
        $context->set($company->id);

        try {
            foreach ($values as $key => $value) {
                $setting = CompanySetting::withoutGlobalScope(CompanyScope::class)
                    ->where('company_id', $company->id)
                    ->where('key', $key)
                    ->first();

                if ($setting instanceof CompanySetting) {
                    $setting->update(['value' => $value]);

                    continue;
                }

                CompanySetting::query()->create([
                    'key' => $key,
                    'value' => $value,
                ]);
            }
        } finally {
            $context->set($previous);
        }

        Cache::forget($this->key($company));
    }

    public function forget(Company $company): void
    {
        Cache::forget($this->key($company));
    }

    private function key(Company $company): string
    {
        return 'company:'.$company->id.':settings';
    }
}
