<?php

declare(strict_types=1);

use App\Models\Subscription;
use App\Support\Dates\CalendarDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows the same renewal date and dollar amount on the dashboard, billing page, and plan list', function () {
    config(['app.timezone' => 'UTC']);
    [$admin, $company] = workspace();
    $subscription = Subscription::query()->firstOrFail();
    $subscription->forceFill([
        'status' => 'active',
        'currency' => 'USD',
        'price_per_seat_cents_snapshot' => 4900,
        'min_seats_snapshot' => 1,
        'current_period_end' => '2027-01-03 21:48:39',
        'trial_ends_at' => '2026-12-17 21:48:38',
    ])->save();

    $renewsOn = CalendarDate::format($subscription->fresh()?->current_period_end);
    expect($renewsOn)->toBe('3 Jan 2027');

    $this->actingAs($admin)->get('/app')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('subscription.status', 'active')
            ->where('subscription.renews_on', $renewsOn)
            ->where('subscription.amount', 'USD 49.00')
            ->where('subscription.total_cents', 4900)
            ->where('subscription.seats.total_cents', 4900));

    $this->actingAs($admin)->get('/app/settings/billing')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('subscription.status', 'active')
            ->where('subscription.renews_on', $renewsOn)
            ->where('subscription.trial_ends_on', '17 Dec 2026')
            ->where('subscription.amount', 'USD 49.00')
            ->where('subscription.seats.total_cents', 4900)
            ->where('subscription.price_per_seat_cents', 4900)
            ->where('plans', function (mixed $plans): bool {
                $foundation = collect($plans)->firstWhere('name', 'Foundation');

                return is_array($foundation)
                    && $foundation['price_per_seat_cents'] === 4900
                    && $foundation['price'] === 'USD 49.00';
            }));

    $platform = platformAdmin();
    $this->flushSession();

    $this->actingAs($platform)->get('/admin/plans')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('plans.data', function (mixed $plans): bool {
            $foundation = collect($plans)->firstWhere('slug', 'foundation');

            return is_array($foundation)
                && $foundation['price_per_seat_cents'] === 4900
                && $foundation['price'] === 'USD 49.00';
        }));

    $this->actingAs($platform)->get('/admin/subscriptions')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('subscriptions.data', function (mixed $rows) use ($company): bool {
            $row = collect($rows)->firstWhere('company_ulid', $company->ulid);

            return is_array($row)
                && $row['price_per_seat_cents'] === 4900
                && $row['price'] === 'USD 49.00';
        }));
});
