<?php

declare(strict_types=1);

use App\Exceptions\FriendlyExceptions;
use App\Exceptions\RenderInertiaErrors;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureSuperAdminTwoFactor;
use App\Http\Middleware\ExpireImpersonation;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use App\Support\Billing\BillingSuspensionAccess;
use App\Support\Impersonation\ImpersonationManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            PreventRequestsDuringMaintenance::except(['/up']);

            Route::get('/up', function () {
                try {
                    Event::dispatch(new DiagnosingHealth);
                } catch (Throwable $exception) {
                    if (app()->hasDebugModeEnabled()) {
                        throw $exception;
                    }

                    report($exception);

                    return response('unhealthy', 500);
                }

                return response('ok', 200);
            });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->authenticateSessions();

        $middleware->web(append: [
            ExpireImpersonation::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'tenant' => ResolveTenant::class,
            'active' => EnsureAccountIsActive::class,
            'super' => EnsureSuperAdmin::class,
            'super.twofactor' => EnsureSuperAdminTwoFactor::class,
        ]);

        $middleware->prependToPriorityList(SubstituteBindings::class, ExpireImpersonation::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureSuperAdmin::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenant::class);

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->is('admin') || $request->is('admin/*')) {
                return route('admin.login');
            }

            return route('login');
        });

        $middleware->redirectUsersTo(function (Request $request): string {
            $user = $request->user();

            if ($user instanceof User && $user->is_super_admin && ! app(ImpersonationManager::class)->active()) {
                return route('admin.dashboard');
            }

            if ($user instanceof User) {
                $billingHome = BillingSuspensionAccess::home($user);

                if (is_string($billingHome)) {
                    return $billingHome;
                }
            }

            return route('app.dashboard');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->expectsJson() && ! $request->header('X-Inertia'),
        );

        $exceptions->render(function (Throwable $exception, Request $request): ?Response {
            return app(FriendlyExceptions::class)($exception, $request);
        });

        $exceptions->respond(new RenderInertiaErrors);
    })->create();
