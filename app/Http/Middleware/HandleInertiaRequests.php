<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\User;
use App\Services\BrandingService;
use App\Services\SettingsResolver;
use App\Support\Authorization\PermissionCache;
use App\Support\Billing\BillingSuspensionAccess;
use App\Support\Impersonation\ImpersonationManager;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * @var string
     */
    protected $rootView = 'app';

    public function handle(Request $request, Closure $next): Response
    {
        Inertia::flushShared();

        return parent::handle($request, $next);
    }

    public function version(Request $request): ?string
    {
        $version = parent::version($request);

        return is_string($version) ? $version : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $brandingService = app(BrandingService::class);
        $user = $request->user();
        $authUser = null;
        $can = [];
        $company = null;
        $branding = $brandingService->platform();

        if ($user instanceof User) {
            $company = $user->company()->first();

            if ($company instanceof Company) {
                $branding = $brandingService->forCompany($company);
            }

            $can = app(PermissionCache::class)->namesFor($user);
            $role = null;

            if (is_numeric($user->company_id)) {
                setPermissionsTeamId((int) $user->company_id);
                $roleName = $user->roles()->value('name');
                $role = is_string($roleName) ? $roleName : null;
            }

            $authUser = [
                'ulid' => $user->ulid,
                'name' => $user->name,
                'email' => $user->email,
                'is_super_admin' => $user->is_super_admin,
                'role' => $role,
                'company_name' => $company?->name,
                'company_ulid' => $company?->ulid,
            ];
        }

        $impersonation = app(ImpersonationManager::class);
        $lock = [
            'locked' => false,
            'allowed_routes' => [],
            'message' => '',
        ];
        $warning = null;

        if ($user instanceof User && $company instanceof Company && ! ($user->is_super_admin && ! $impersonation->active())) {
            $lock = BillingSuspensionAccess::lockProp($company, $user);
            $warning = BillingSuspensionAccess::warning($company);
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'flash' => [
                'success' => function () use ($request): ?string {
                    $value = $this->remembered($request, 'success');

                    return is_string($value) ? $value : null;
                },
                'error' => function () use ($request): ?string {
                    $value = $this->remembered($request, 'error');

                    return is_string($value) ? $value : null;
                },
                'reference' => function () use ($request): ?string {
                    $value = $this->remembered($request, 'error_reference');

                    return is_string($value) ? $value : null;
                },
                'invite_url' => function () use ($request): ?string {
                    $value = $this->remembered($request, 'invite_url');

                    return is_string($value) ? $value : null;
                },
                'quote_url' => function () use ($request): ?string {
                    $value = $this->remembered($request, 'quote_url');

                    return is_string($value) ? $value : null;
                },
                'project' => function () use ($request): ?array {
                    $value = $this->remembered($request, 'project');

                    if (! is_array($value) || ! is_string($value['message'] ?? null) || ! is_string($value['href'] ?? null) || ! is_string($value['number'] ?? null)) {
                        return null;
                    }

                    return [
                        'message' => $value['message'],
                        'href' => $value['href'],
                        'number' => $value['number'],
                    ];
                },
            ],
            'auth' => [
                'user' => $authUser,
                'can' => $can,
            ],
            'branding' => $branding,
            'impersonation' => [
                'active' => $impersonation->active(),
                'expires_at' => $impersonation->expiresAt(),
            ],
            'subscription_lock' => $lock,
            'subscription_warning' => $warning,
            'field_limits' => $this->fieldLimits($request, $company),
        ];
    }

    private function remembered(Request $request, string $key): mixed
    {
        if (! $request->hasSession()) {
            return null;
        }

        return $request->session()->get($key);
    }

    /**
     * @return array{photo_max_bytes: int, signature_max_bytes: int}|null
     */
    private function fieldLimits(Request $request, ?Company $company): ?array
    {
        if (! $company instanceof Company || $request->route()?->getName() !== 'app.work-orders.show') {
            return null;
        }

        $settings = app(SettingsResolver::class);

        return [
            'photo_max_bytes' => $settings->integer($company, 'equipment.files.max_bytes'),
            'signature_max_bytes' => $settings->integer($company, 'work_orders.signature_max_bytes'),
        ];
    }
}
