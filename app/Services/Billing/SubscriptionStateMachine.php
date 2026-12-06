<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\BillingInterval;
use App\Enums\CompanyStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\SuspensionReason;
use App\Exceptions\InvalidSubscriptionTransition;
use App\Models\Company;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SubscriptionStateMachine
{
    /**
     * @return list<SubscriptionStatus>
     */
    public function allowed(SubscriptionStatus $from): array
    {
        return match ($from) {
            SubscriptionStatus::Trialing => [
                SubscriptionStatus::Active,
                SubscriptionStatus::PastDue,
                SubscriptionStatus::Suspended,
                SubscriptionStatus::Canceled,
            ],
            SubscriptionStatus::Active => [
                SubscriptionStatus::PastDue,
                SubscriptionStatus::Grace,
                SubscriptionStatus::Suspended,
                SubscriptionStatus::Canceled,
            ],
            SubscriptionStatus::PastDue => [
                SubscriptionStatus::Grace,
                SubscriptionStatus::Active,
                SubscriptionStatus::Trialing,
                SubscriptionStatus::Suspended,
                SubscriptionStatus::Canceled,
            ],
            SubscriptionStatus::Grace => [
                SubscriptionStatus::Active,
                SubscriptionStatus::Trialing,
                SubscriptionStatus::Suspended,
                SubscriptionStatus::Canceled,
            ],
            SubscriptionStatus::Suspended => [
                SubscriptionStatus::Active,
                SubscriptionStatus::Trialing,
                SubscriptionStatus::Canceled,
            ],
            SubscriptionStatus::Canceled => [],
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function choices(SubscriptionStatus $from): array
    {
        return array_map(fn (SubscriptionStatus $status): array => [
            'value' => $status->value,
            'label' => str_replace('_', ' ', $status->value),
        ], $this->allowed($from));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function transition(
        Subscription $subscription,
        SubscriptionStatus $to,
        string $reason,
        ?User $actor = null,
        array $metadata = [],
    ): Subscription {
        $from = $subscription->status;

        if ($from === $to) {
            return $subscription;
        }

        if (! in_array($to, $this->allowed($from), true)) {
            throw new InvalidSubscriptionTransition("Cannot move a subscription from {$from->value} to {$to->value}.");
        }

        return DB::transaction(function () use ($subscription, $from, $to, $reason, $actor, $metadata): Subscription {
            $locked = $this->lock($subscription, $from);
            $trialEnds = $this->futureTrialEnd($metadata['trial_ends_at'] ?? null);

            if ($from === SubscriptionStatus::Suspended && $to === SubscriptionStatus::Trialing) {
                if ($trialEnds === null) {
                    throw new InvalidSubscriptionTransition('A future trial end date is required to move a suspended subscription back to trialing.');
                }

                $locked->trial_ends_at = $trialEnds;
            }

            return $this->commit($locked, $from, $to, $reason, $actor, $metadata);
        });
    }

    /**
     * Canceled subscriptions return to active or trialing only through this action.
     * Active starts a new billing period. Trialing requires a future trial end.
     */
    public function reactivate(
        Subscription $subscription,
        SubscriptionStatus $to,
        string $reason,
        ?User $actor = null,
        ?CarbonInterface $trialEnds = null,
    ): Subscription {
        if ($subscription->status !== SubscriptionStatus::Canceled) {
            throw new InvalidSubscriptionTransition('Only a canceled subscription can be reactivated.');
        }

        if (! in_array($to, [SubscriptionStatus::Active, SubscriptionStatus::Trialing], true)) {
            throw new InvalidSubscriptionTransition('Reactivate a canceled subscription to active or trialing.');
        }

        if ($to === SubscriptionStatus::Trialing && ($trialEnds === null || $trialEnds->isPast())) {
            throw new InvalidSubscriptionTransition('A future trial end date is required to reactivate onto a trial.');
        }

        return DB::transaction(function () use ($subscription, $to, $reason, $actor, $trialEnds): Subscription {
            $locked = $this->lock($subscription, SubscriptionStatus::Canceled);
            $locked->canceled_at = null;

            if ($to === SubscriptionStatus::Trialing) {
                $locked->trial_ends_at = Carbon::instance($trialEnds);
            }

            return $this->commit($locked, SubscriptionStatus::Canceled, $to, $reason, $actor, []);
        });
    }

    private function lock(Subscription $subscription, SubscriptionStatus $expected): Subscription
    {
        $locked = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->first();

        if (! $locked instanceof Subscription || $locked->status !== $expected) {
            throw new InvalidSubscriptionTransition('The subscription changed before this transition.');
        }

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function commit(
        Subscription $locked,
        SubscriptionStatus $from,
        SubscriptionStatus $to,
        string $reason,
        ?User $actor,
        array $metadata,
    ): Subscription {
        $locked->status = $to;

        if ($to === SubscriptionStatus::Canceled) {
            $locked->canceled_at = now();
        }

        if ($to === SubscriptionStatus::Active) {
            $opening = in_array($from, [
                SubscriptionStatus::Trialing,
                SubscriptionStatus::Suspended,
                SubscriptionStatus::Canceled,
            ], true);

            if ($opening || $locked->current_period_start === null || $locked->current_period_end === null) {
                $this->assignBillingPeriod($locked, $from);
            }
        }

        if ($to === SubscriptionStatus::Suspended) {
            $this->suspendCompany((int) $locked->company_id);
        }

        if (in_array($to, [SubscriptionStatus::Active, SubscriptionStatus::Trialing], true)) {
            $trialEnds = $locked->trial_ends_at;
            $this->releaseBillingSuspension(
                (int) $locked->company_id,
                $to === SubscriptionStatus::Trialing && $trialEnds !== null ? $trialEnds : null,
            );
        }

        $locked->save();

        $event = new SubscriptionEvent([
            'subscription_id' => $locked->id,
            'from_status' => $from->value,
            'to_status' => $to->value,
            'reason' => $reason,
            'actor_type' => $actor instanceof User ? 'user' : 'system',
            'actor_id' => $actor?->id,
            'metadata' => $metadata === [] ? null : $metadata,
        ]);
        $event->company_id = $locked->company_id;
        $event->save();

        return $locked;
    }

    private function suspendCompany(int $companyId): void
    {
        $company = Company::query()->find($companyId);

        if (! $company instanceof Company) {
            return;
        }

        if ($company->suspension_reason === SuspensionReason::Manual) {
            if ($company->status !== CompanyStatus::Suspended) {
                $company->forceFill(['status' => CompanyStatus::Suspended])->save();
            }

            return;
        }

        $company->forceFill([
            'status' => CompanyStatus::Suspended,
            'suspension_reason' => SuspensionReason::Billing,
            'suspended_at' => $company->suspended_at ?? now(),
        ])->save();
    }

    private function releaseBillingSuspension(int $companyId, ?CarbonInterface $trialEnds): void
    {
        $company = Company::query()->find($companyId);

        if (! $company instanceof Company || $company->suspension_reason !== SuspensionReason::Billing) {
            return;
        }

        $attributes = [
            'status' => CompanyStatus::Active,
            'suspension_reason' => null,
            'suspended_at' => null,
        ];

        if ($trialEnds !== null) {
            $attributes['trial_ends_at'] = Carbon::instance($trialEnds);
        }

        $company->forceFill($attributes)->save();
    }

    private function assignBillingPeriod(Subscription $locked, SubscriptionStatus $from): void
    {
        $trialEnds = $locked->trial_ends_at;
        $start = $from === SubscriptionStatus::Trialing && $trialEnds instanceof Carbon && $trialEnds->lessThanOrEqualTo(now())
            ? $trialEnds->copy()
            : now();

        $locked->current_period_start = $start->copy();
        $locked->current_period_end = $locked->interval === BillingInterval::Yearly
            ? $start->copy()->addYear()
            : $start->copy()->addMonth();
    }

    private function futureTrialEnd(mixed $value): ?Carbon
    {
        if ($value instanceof CarbonInterface) {
            $parsed = Carbon::instance($value);

            return $parsed->isPast() ? null : $parsed;
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        $parsed = Carbon::parse($value);

        return $parsed->isPast() ? null : $parsed;
    }
}
