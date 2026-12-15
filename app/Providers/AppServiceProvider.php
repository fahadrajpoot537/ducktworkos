<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Security\ResetUserPassword;
use App\Actions\Security\UpdateUserPassword;
use App\Enums\CompanyStatus;
use App\Enums\SuspensionReason;
use App\Enums\UserStatus;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\LogoutResponse;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Listeners\RecordAuthActivity;
use App\Listeners\RecordMailDelivery;
use App\Models\AgreementVisit;
use App\Models\ChangeOrder;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Invitation;
use App\Models\Location;
use App\Models\Project;
use App\Models\ProjectCostEntry;
use App\Models\ServiceAgreement;
use App\Models\ServiceInvoice;
use App\Models\Technician;
use App\Models\User;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderMaterialEntry;
use App\Observers\BustAgreementHealth;
use App\Observers\BustDashboardCache;
use App\Observers\BustLosingJobs;
use App\Policies\RolePolicy;
use App\Services\Billing\BillingGateway;
use App\Services\Billing\ManualGateway;
use App\Services\Files\NullVirusScanner;
use App\Services\Files\VirusScanner;
use App\Support\Database\EloquentGuard;
use App\Support\Security\ConfigureRateLimiters;
use App\Support\Security\LoginRateLimiter;
use App\Support\Security\PasswordDefaults;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Fortify;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->bind(BillingGateway::class, ManualGateway::class);
        $this->app->bind(VirusScanner::class, NullVirusScanner::class);

        if (! (bool) config('unitledger.register_fortify_routes')) {
            Fortify::ignoreRoutes();
        }
    }

    public function boot(): void
    {
        EloquentGuard::enforce($this->app->isProduction());

        Inertia::setRootView('app');

        Inertia::version(static function (): string {
            $manifest = public_path('build/manifest.json');

            if (! is_file($manifest)) {
                return '';
            }

            $hash = hash_file('xxh128', $manifest);

            return is_string($hash) ? $hash : '';
        });

        Password::defaults(fn (): Password => PasswordDefaults::rule());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');

            if (config('app.debug') === true) {
                Log::warning('APP_DEBUG is enabled while APP_ENV is production.');
            }
        }

        $trustedProxies = config('unitledger.trusted_proxies');

        if (is_string($trustedProxies) && $trustedProxies !== '') {
            TrustProxies::at($trustedProxies);
        }

        (new ConfigureRateLimiters)();

        Customer::observe(BustDashboardCache::class);
        Location::observe(BustDashboardCache::class);
        Equipment::observe(BustDashboardCache::class);
        User::observe(BustDashboardCache::class);
        Technician::observe(BustDashboardCache::class);
        Invitation::observe(BustDashboardCache::class);
        ServiceAgreement::observe(BustAgreementHealth::class);
        Project::observe(BustLosingJobs::class);
        ProjectCostEntry::observe(BustLosingJobs::class);
        ServiceInvoice::observe(BustLosingJobs::class);
        ChangeOrder::observe(BustLosingJobs::class);
        WorkOrderLaborEntry::observe(BustLosingJobs::class);
        WorkOrderMaterialEntry::observe(BustLosingJobs::class);
        AgreementVisit::observe(BustAgreementHealth::class);
        WorkOrderLaborEntry::observe(BustAgreementHealth::class);
        WorkOrderMaterialEntry::observe(BustAgreementHealth::class);

        Gate::policy(Role::class, RolePolicy::class);

        Event::listen(Login::class, [RecordAuthActivity::class, 'login']);
        Event::listen(Logout::class, [RecordAuthActivity::class, 'logout']);
        Event::listen(Failed::class, [RecordAuthActivity::class, 'failed']);
        Event::listen(TwoFactorAuthenticationFailed::class, [RecordAuthActivity::class, 'twoFactorFailed']);
        Event::listen(MessageSent::class, RecordMailDelivery::class);

        Fortify::authenticateUsing(function (Request $request): ?User {
            $limiter = app(LoginRateLimiter::class);

            if ($limiter->tooManyAttempts($request)) {
                throw ValidationException::withMessages([
                    'email' => 'Too many attempts. Try again in '.$limiter->availableIn($request).' seconds.',
                ]);
            }

            $email = Str::lower((string) $request->input('email'));
            $user = User::query()->where('email', $email)->first();

            if (! $user instanceof User || $user->is_super_admin) {
                return null;
            }

            if (! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            if ($user->status !== UserStatus::Active) {
                abort(403);
            }

            $company = $user->company()->first();

            if ($company instanceof Company && $company->status === CompanyStatus::Suspended && $company->suspension_reason !== SuspensionReason::Billing) {
                abort(403);
            }

            return $user;
        });

        $this->app->booted(function (): void {
            $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
            $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
            $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
            $this->app->singleton(UpdatesUserPasswords::class, UpdateUserPassword::class);
            $this->app->singleton(ResetsUserPasswords::class, ResetUserPassword::class);

            Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])
                ->middleware(['web', 'guest', 'throttle:two-factor'])
                ->name('two-factor.login.store');
        });
    }
}
