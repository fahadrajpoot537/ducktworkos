<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\CompanySettingOverridesRequest;
use App\Models\Company;
use App\Models\CompanyBranding;
use App\Models\CompanyProfile;
use App\Models\User;
use App\Services\BrandingService;
use App\Services\SettingsResolver;
use App\Services\SettingsService;
use App\Support\Audit\AuditLogger;
use App\Support\Branding\Contrast;
use App\Support\Countries;
use App\Support\Settings\SettingCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Intervention\Image\Laravel\Facades\Image;

final class SettingsController extends Controller
{
    public function profile(BrandingService $branding): Response
    {
        $company = $this->company();
        $this->authorize('update', $company);
        $profile = CompanyProfile::query()->first();

        return Inertia::render('App/Settings/Profile', [
            'logo_url' => $branding->forCompany($company)['logo_url'],
            'profile' => [
                'legal_name' => $profile?->legal_name,
                'email' => $profile?->email,
                'phone' => $profile?->phone,
                'website' => $profile?->website,
                'address_line_1' => $profile?->address_line_1,
                'city' => $profile?->city,
                'region' => $profile?->region,
                'postal_code' => $profile?->postal_code,
                'country' => $profile?->country,
                'tax_number' => $profile?->tax_number,
                'license_number' => $profile?->license_number,
            ],
            'countries' => Countries::options(),
        ]);
    }

    public function updateProfile(Request $request, AuditLogger $audit): RedirectResponse
    {
        $company = $this->company();
        $this->authorize('update', $company);
        $country = $request->input('country');

        if (is_string($country)) {
            $country = strtoupper(trim($country));
            $request->merge(['country' => $country === '' ? null : $country]);
        }

        $data = $request->validate([
            'legal_name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url', 'max:255'],
            'address_line_1' => ['nullable', 'string', 'max:160'],
            'address_line_2' => ['nullable', 'string', 'max:160'],
            'city' => ['nullable', 'string', 'max:80'],
            'region' => ['nullable', 'string', 'max:80'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['nullable', 'string', 'size:2', Rule::in(Countries::codes())],
            'tax_number' => ['nullable', 'string', 'max:64'],
            'license_number' => ['nullable', 'string', 'max:80'],
        ]);

        $profile = CompanyProfile::query()->first() ?? new CompanyProfile;
        $profile->fill($data);
        $profile->save();
        $audit->log('company.updated', 'Updated the company profile.', $company);

        return back()->with('success', 'Profile saved.');
    }

    public function workspace(SettingsService $settings, SettingsResolver $resolver): Response
    {
        $company = $this->company();
        $this->authorize('updateSettings', $company);
        $fields = [];

        foreach (SettingCatalog::all() as $key => $definition) {
            $options = $definition['options'] ?? [];
            $fields[] = [
                'key' => $key,
                'label' => $definition['label'],
                'group' => $definition['group'],
                'type' => $definition['type'],
                'options' => $options,
                'value' => $resolver->value($company, $key),
                'overridden' => $settings->get($company, $key, null) !== null,
            ];
        }

        return Inertia::render('App/Settings/Workspace', [
            'settings' => [
                'timezone' => $company->timezone,
                'locale' => $company->locale,
                'currency' => $company->currency,
                'date_format' => $settings->get($company, 'date_format', 'Y-m-d'),
                'business_hours' => $settings->get($company, 'business_hours', []),
                'notifications' => $settings->get($company, 'notifications', ['email' => true]),
            ],
            'fields' => $fields,
        ]);
    }

    public function updateOverrides(CompanySettingOverridesRequest $request, SettingsResolver $resolver, AuditLogger $audit): RedirectResponse
    {
        $company = $this->company();
        $overrides = $request->validated('overrides');
        $values = $request->validated('values');

        if (! is_array($overrides) || ! is_array($values)) {
            throw ValidationException::withMessages(['overrides' => 'Settings could not be read. Nothing was saved.']);
        }

        foreach (SettingCatalog::all() as $key => $definition) {
            if (in_array($key, $overrides, true)) {
                $resolver->putCompany($company, $key, $values[$key] ?? $definition['default']);

                continue;
            }

            $resolver->clearCompany($company, $key);
        }

        $audit->log('company_settings.overridden', 'Updated company setting overrides.', $company, [
            'keys' => array_values(array_filter($overrides, 'is_string')),
        ]);

        return back()->with('success', 'Saved.');
    }

    public function updateWorkspace(Request $request, SettingsService $settings, AuditLogger $audit): RedirectResponse
    {
        $company = $this->company();
        $this->authorize('updateSettings', $company);
        $data = $request->validate([
            'timezone' => ['required', 'timezone'],
            'locale' => ['required', 'string', 'max:12'],
            'currency' => ['required', 'string', 'size:3'],
            'date_format' => ['required', 'string', 'max:20'],
            'business_hours' => ['required', 'array'],
            'notifications' => ['required', 'array'],
            'notifications.email' => ['required', 'boolean'],
        ]);

        $company->update([
            'timezone' => $data['timezone'],
            'locale' => $data['locale'],
            'currency' => strtoupper($data['currency']),
        ]);
        $settings->put($company, [
            'timezone' => $company->timezone,
            'locale' => $company->locale,
            'currency' => $company->currency,
            'date_format' => $data['date_format'],
            'business_hours' => $data['business_hours'],
            'notifications' => $data['notifications'],
        ]);
        $audit->log('settings.updated', 'Updated workspace settings.', $company);

        return back()->with('success', 'Settings saved.');
    }

    public function branding(BrandingService $branding): Response
    {
        $company = $this->company();
        $this->authorize('updateBranding', $company);

        return Inertia::render('App/Settings/Branding', [
            'branding' => $branding->forCompany($company),
        ]);
    }

    public function updateBranding(Request $request, BrandingService $branding, AuditLogger $audit): RedirectResponse
    {
        $company = $this->company();
        $this->authorize('updateBranding', $company);
        $data = $request->validate([
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accent_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'invoice_footer' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'file', 'max:2048'],
            'favicon' => ['nullable', 'file', 'max:2048'],
            'remove_logo' => ['sometimes', 'boolean'],
            'remove_favicon' => ['sometimes', 'boolean'],
        ]);

        if (! Contrast::acceptable($data['primary_color'], $data['accent_color'])) {
            throw ValidationException::withMessages([
                'primary_color' => 'White text must stay readable on the primary color, and navy text on the accent.',
            ]);
        }

        $record = CompanyBranding::query()->first() ?? new CompanyBranding;
        $record->fill([
            'primary_color' => $data['primary_color'],
            'accent_color' => $data['accent_color'],
            'invoice_footer' => $data['invoice_footer'] ?? null,
        ]);

        if ($request->file('logo') instanceof UploadedFile) {
            $previous = $record->logo_path;
            $record->logo_path = $this->storeImage($company, $request->file('logo'), 'logo');
            $this->deleteStored($previous);
        } elseif ($request->boolean('remove_logo')) {
            $this->deleteStored($record->logo_path);
            $record->logo_path = null;
        }

        if ($request->file('favicon') instanceof UploadedFile) {
            $previous = $record->favicon_path;
            $record->favicon_path = $this->storeImage($company, $request->file('favicon'), 'favicon');
            $this->deleteStored($previous);
        } elseif ($request->boolean('remove_favicon')) {
            $this->deleteStored($record->favicon_path);
            $record->favicon_path = null;
        }

        $record->save();
        $branding->forget($company);
        $audit->log('branding.updated', 'Updated branding.', $company);

        return back()->with('success', 'Branding saved.');
    }

    private function storeImage(Company $company, UploadedFile $file, string $field): string
    {
        $path = $file->getRealPath();
        $mime = is_string($path) ? (new \finfo(FILEINFO_MIME_TYPE))->file($path) : false;

        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            throw ValidationException::withMessages([
                $field => 'Upload a PNG, JPEG, or WebP image.',
            ]);
        }

        $extension = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $encoded = Image::read((string) $path)->encodeByMediaType($mime);
        $relative = 'companies/'.$company->ulid.'/branding/'.Str::ulid().'.'.$extension;
        $disk = (string) config('unitledger.uploads.disk', 'public');
        Storage::disk($disk)->put($relative, (string) $encoded);

        return $relative;
    }

    private function deleteStored(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        Storage::disk((string) config('unitledger.uploads.disk', 'public'))->delete($path);
    }

    private function company(): Company
    {
        $user = request()->user();
        abort_unless($user instanceof User, 403);
        $company = $user->company()->first();
        abort_if($company === null, 404);

        return $company;
    }
}
