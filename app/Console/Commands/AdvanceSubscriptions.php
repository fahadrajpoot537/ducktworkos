<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Mail\BillingNotice;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Scopes\CompanyScope;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\User;
use App\Services\Billing\InvoiceIssuer;
use App\Services\Billing\SubscriptionStateMachine;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class AdvanceSubscriptions extends Command
{
    protected $signature = 'subscriptions:advance';

    protected $description = 'Move trials and past-due subscriptions through grace and suspension.';

    public function handle(SubscriptionStateMachine $machine, InvoiceIssuer $invoices): int
    {
        $warningDays = (int) (PlatformSetting::get('billing.trial_warning_days', '3') ?? '3');

        Subscription::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('status', [
                SubscriptionStatus::Trialing,
                SubscriptionStatus::PastDue,
                SubscriptionStatus::Grace,
            ])
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use ($machine, $invoices, $warningDays): void {
                foreach ($subscriptions as $subscription) {
                    $context = app(TenantContext::class);
                    $context->set($subscription->company_id);

                    try {
                        $this->advance($subscription->fresh() ?? $subscription, $machine, $invoices, $warningDays);
                    } finally {
                        $context->forget();
                    }
                }
            });

        return self::SUCCESS;
    }

    private function advance(Subscription $subscription, SubscriptionStateMachine $machine, InvoiceIssuer $invoices, int $warningDays): void
    {
        $plan = Plan::query()->find($subscription->plan_id);
        $graceDays = $plan instanceof Plan ? $plan->grace_days : 0;

        $trialEnds = $subscription->trial_ends_at;

        if ($subscription->status === SubscriptionStatus::Trialing && $trialEnds !== null) {
            if ($trialEnds->isFuture() && $trialEnds->lte(now()->addDays($warningDays))) {
                $this->warnTrial($subscription);
            }

            if ($trialEnds->isPast()) {
                $this->openFirstInvoice($subscription, $invoices);

                if ($graceDays > 0) {
                    $moved = $machine->transition($subscription, SubscriptionStatus::PastDue, 'trial.ended');
                    $moved->grace_ends_at = $moved->trial_ends_at?->copy()->addDays($graceDays);
                    $moved->save();
                    $machine->transition($moved, SubscriptionStatus::Grace, 'grace.started');
                } else {
                    $suspended = $machine->transition($subscription, SubscriptionStatus::Suspended, 'trial.ended');
                    $this->notify($suspended, 'billing:subscription:'.$suspended->id.':trial.ended', 'Your Ductworkos workspace is suspended', 'Workspace suspended', 'The trial ended and this workspace is suspended until billing is restored.');
                }
            }
        }

        $current = $subscription->fresh();

        if ($current instanceof Subscription && $current->status === SubscriptionStatus::PastDue) {
            if ($graceDays > 0) {
                $current->grace_ends_at = $current->grace_ends_at ?? now()->addDays($graceDays);
                $current->save();
                $machine->transition($current, SubscriptionStatus::Grace, 'grace.started');
            } else {
                $suspended = $machine->transition($current, SubscriptionStatus::Suspended, 'past_due.ended');
                $this->notify($suspended, 'billing:subscription:'.$suspended->id.':past_due.ended', 'Your Ductworkos workspace is suspended', 'Workspace suspended', 'The billing grace period ended and this workspace is suspended.');
            }

            $current = $current->fresh();
        }

        if ($current instanceof Subscription && $current->status === SubscriptionStatus::Grace && $current->grace_ends_at !== null && $current->grace_ends_at->isPast()) {
            $suspended = $machine->transition($current, SubscriptionStatus::Suspended, 'grace.ended');
            $this->notify($suspended, 'billing:subscription:'.$suspended->id.':grace.ended', 'Your Ductworkos workspace is suspended', 'Workspace suspended', 'The billing grace period ended and this workspace is suspended.');
        }
    }

    private function openFirstInvoice(Subscription $subscription, InvoiceIssuer $invoices): void
    {
        $start = $subscription->current_period_start ?? $subscription->trial_ends_at ?? now();
        $end = $subscription->current_period_end;

        if ($subscription->current_period_start === null || $end === null) {
            $subscription->current_period_start = $start;
            $subscription->current_period_end = $subscription->interval === BillingInterval::Yearly
                ? $start->copy()->addYear()
                : $start->copy()->addMonth();
            $subscription->save();
            $end = $subscription->current_period_end;
        }

        $invoices->issueForPeriod(
            $subscription,
            $subscription->current_period_start->toDateString(),
            $end->toDateString(),
        );
    }

    private function warnTrial(Subscription $subscription): void
    {
        $already = SubscriptionEvent::query()
            ->where('subscription_id', $subscription->id)
            ->where('reason', 'trial.warning')
            ->exists();

        if ($already) {
            return;
        }

        $event = new SubscriptionEvent([
            'subscription_id' => $subscription->id,
            'from_status' => $subscription->status->value,
            'to_status' => $subscription->status->value,
            'reason' => 'trial.warning',
            'actor_type' => 'system',
        ]);
        $event->company_id = $subscription->company_id;
        $event->save();

        $this->notify(
            $subscription,
            'billing:subscription:'.$subscription->id.':trial.warning',
            'Your Ductworkos trial is ending',
            'Trial ending soon',
            'Your trial ends '.$subscription->trial_ends_at?->toDayDateTimeString().'.',
        );
    }

    private function notify(Subscription $subscription, string $key, string $subject, string $headline, string $body): void
    {
        $email = User::query()->where('company_id', $subscription->company_id)->orderBy('id')->value('email');

        if (! is_string($email) || $email === '') {
            return;
        }

        $inserted = DB::table('notification_logs')->insertOrIgnore([
            'company_id' => $subscription->company_id,
            'dedupe_key' => $key,
            'channel' => 'mail',
            'status' => 'queued',
            'created_at' => now(),
        ]);

        if ($inserted !== 1) {
            return;
        }

        $notice = new BillingNotice($subject, $headline, $body);
        $notice->deliveryKey = $key;
        Mail::to($email)->queue($notice);
    }
}
