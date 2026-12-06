<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;

final class StartCompanyTrial
{
    public function start(Company $company): ?Subscription
    {
        $existing = Subscription::query()
            ->where('company_id', $company->id)
            ->whereNotIn('status', [SubscriptionStatus::Canceled])
            ->first();

        if ($existing instanceof Subscription) {
            return $existing;
        }

        $plan = Plan::defaultPlan();

        if (! $plan instanceof Plan) {
            return null;
        }

        $trialEnds = now()->addDays($plan->trial_days);

        $subscription = new Subscription([
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Trialing,
            'price_per_seat_cents_snapshot' => $plan->price_per_seat_cents,
            'currency' => $plan->currency,
            'interval' => $plan->billing_interval,
            'min_seats_snapshot' => $plan->min_seats,
            'max_seats_snapshot' => $plan->max_seats,
            'trial_ends_at' => $trialEnds,
        ]);
        $subscription->company_id = $company->id;
        $subscription->save();

        $event = new SubscriptionEvent([
            'subscription_id' => $subscription->id,
            'from_status' => null,
            'to_status' => SubscriptionStatus::Trialing->value,
            'reason' => 'trial.started',
            'actor_type' => 'system',
        ]);
        $event->company_id = $company->id;
        $event->save();

        $company->forceFill([
            'plan' => $plan->slug,
            'trial_ends_at' => $trialEnds,
            'status' => $company->status,
        ])->save();

        return $subscription;
    }
}
