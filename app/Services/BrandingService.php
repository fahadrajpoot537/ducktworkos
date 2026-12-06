<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyBranding;
use App\Models\Scopes\CompanyScope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

final class BrandingService
{
    /**
     * @return array{primary: string, accent: string, logo_url: string|null, favicon_url: string|null, invoice_footer: string|null}
     */
    public function forCompany(Company $company): array
    {
        /** @var array{primary: string, accent: string, logo_url: string|null, favicon_url: string|null, invoice_footer: string|null} $branding */
        $branding = Cache::remember($this->key($company), 3600, function () use ($company): array {
            $record = CompanyBranding::withoutGlobalScope(CompanyScope::class)
                ->where('company_id', $company->id)
                ->first();

            if (! $record instanceof CompanyBranding) {
                return $this->platform();
            }

            return [
                'primary' => $record->primary_color,
                'accent' => $record->accent_color,
                'logo_url' => $this->url($record->logo_path),
                'favicon_url' => $this->url($record->favicon_path),
                'invoice_footer' => $record->invoice_footer,
            ];
        });

        return $branding;
    }

    /**
     * @return array{primary: string, accent: string, logo_url: null, favicon_url: null, invoice_footer: null}
     */
    public function platform(): array
    {
        return [
            'primary' => (string) config('unitledger.brand.navy'),
            'accent' => (string) config('unitledger.brand.yellow'),
            'logo_url' => null,
            'favicon_url' => null,
            'invoice_footer' => null,
        ];
    }

    public function forget(Company $company): void
    {
        Cache::forget($this->key($company));
        Cache::forget('company:'.$company->id.':branding');
    }

    private function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $disk = (string) config('unitledger.uploads.disk', 'public');
        $url = Storage::disk($disk)->url($path);
        $driver = config('filesystems.disks.'.$disk.'.driver');

        if ($driver !== 'local') {
            return $url;
        }

        $relative = parse_url($url, PHP_URL_PATH);

        return is_string($relative) && $relative !== '' ? $relative : $url;
    }

    private function key(Company $company): string
    {
        return 'company:'.$company->id.':branding-v2';
    }
}
