<?php

declare(strict_types=1);

namespace App\Support\Billing;

use App\Enums\CompanyStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\SuspensionReason;
use App\Models\Company;
use App\Models\Scopes\CompanyScope;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Routes a billing-suspended company may still open. Manual suspensions are not listed here.
 */
final class BillingSuspensionAccess
{
    /**
     * @return list<string>
     */
    public static function routes(): array
    {
        return [
            'app.billing.show',
            'logout',
        ];
    }

    public static function billingLocked(Company $company): bool
    {
        if ($company->suspension_reason === SuspensionReason::Manual) {
            return false;
        }

        if ($company->status === CompanyStatus::Suspended && $company->suspension_reason === SuspensionReason::Billing) {
            return true;
        }

        $status = self::subscriptionStatus($company);

        return $status === SubscriptionStatus::Suspended || $status === SubscriptionStatus::Canceled;
    }

    /**
     * @return array{locked: bool, allowed_routes: list<string>, message: string}
     */
    public static function lockProp(Company $company, User $user): array
    {
        if (! self::billingLocked($company)) {
            return [
                'locked' => false,
                'allowed_routes' => [],
                'message' => '',
            ];
        }

        $canOpenBilling = self::canOpenBilling($user);

        return [
            'locked' => true,
            'allowed_routes' => self::routes(),
            'message' => $canOpenBilling
                ? 'Your subscription has expired. Open Billing to renew.'
                : 'Contact your company owner',
        ];
    }

    public static function warning(Company $company): ?string
    {
        if (self::billingLocked($company)) {
            return null;
        }

        return match (self::subscriptionStatus($company)) {
            SubscriptionStatus::PastDue => 'This subscription is past due. The workspace stays open while it is resolved.',
            SubscriptionStatus::Grace => 'This subscription is in a grace period. The workspace stays open while it is resolved.',
            default => null,
        };
    }

    public static function canOpenBilling(User $user): bool
    {
        if ($user->company_id !== null) {
            setPermissionsTeamId((int) $user->company_id);
        }

        return $user->hasPermissionTo('subscription.view') || $user->hasPermissionTo('subscription.manage-billing');
    }

    private static function subscriptionStatus(Company $company): ?SubscriptionStatus
    {
        $status = Subscription::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $company->id)
            ->latest('id')
            ->value('status');

        if ($status instanceof SubscriptionStatus) {
            return $status;
        }

        return is_string($status) ? SubscriptionStatus::tryFrom($status) : null;
    }

    public static function allows(Request $request, User $user): bool
    {
        if (! $request->routeIs(self::routes())) {
            return false;
        }

        if ($request->routeIs('logout')) {
            return true;
        }

        if (! $request->isMethod('GET')) {
            return false;
        }

        if ($user->company_id !== null) {
            setPermissionsTeamId((int) $user->company_id);
        }

        return $user->hasPermissionTo('subscription.view') || $user->hasPermissionTo('subscription.manage-billing');
    }

    public static function home(User $user): ?string
    {
        $company = $user->company()->first();

        if (! $company instanceof Company || ! self::billingLocked($company)) {
            return null;
        }

        return route('app.billing.show');
    }
}
