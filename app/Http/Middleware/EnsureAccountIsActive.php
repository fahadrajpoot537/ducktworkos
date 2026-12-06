<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\CompanyStatus;
use App\Enums\SuspensionReason;
use App\Models\Company;
use App\Models\User;
use App\Support\Billing\BillingSuspensionAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if (! $user->isActive()) {
            abort(403);
        }

        if ($request->hasSession()) {
            $attributes = $user->getAttributes();
            $current = array_key_exists('session_version', $attributes) ? (int) $attributes['session_version'] : 0;

            if (! $request->session()->has('session_version')) {
                $request->session()->put('session_version', $current);
            } elseif ((int) $request->session()->get('session_version') !== $current) {
                Auth::logout();
                $request->session()->invalidate();
                abort(403);
            }
        }

        $company = $user->company()->first();

        if ($request->routeIs('logout') || $request->routeIs('admin.*')) {
            return $next($request);
        }

        if ($company instanceof Company && $company->status === CompanyStatus::Suspended && $company->suspension_reason !== SuspensionReason::Billing) {
            if ($request->routeIs('app.billing.show') && $request->isMethod('GET') && BillingSuspensionAccess::canOpenBilling($user)) {
                return $next($request);
            }

            abort(403);
        }

        if ($company instanceof Company && BillingSuspensionAccess::billingLocked($company) && ! BillingSuspensionAccess::allows($request, $user)) {
            return Inertia::render('App/SubscriptionLocked')->toResponse($request)->setStatusCode(403);
        }

        return $next($request);
    }
}
