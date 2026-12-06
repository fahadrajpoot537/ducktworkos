<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TechnicianStatus;
use App\Exceptions\InvalidSubscriptionTransition;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SubscriptionActionRequest;
use App\Models\BillingInvoice;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\User;
use App\Services\Billing\BillingGateway;
use App\Services\Billing\SubscriptionStateMachine;
use App\Support\Audit\AuditLogger;
use App\Support\Billing\Money;
use App\Support\Dates\CalendarDate;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

final class SubscriptionAdminController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();
        $status = $request->string('status')->toString();

        $subscriptions = Tenancy::without(function () use ($search, $status) {
            return Subscription::query()
                ->select(['id', 'ulid', 'company_id', 'plan_id', 'status', 'currency', 'price_per_seat_cents_snapshot', 'seat_limit', 'trial_ends_at', 'current_period_end'])
                ->with([
                    'company:id,ulid,name',
                    'plan:id,name,slug',
                ])
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($search !== '', function ($query) use ($search): void {
                    $query->whereHas('company', fn ($company) => $company->where('name', 'like', '%'.$search.'%'));
                })
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (Subscription $subscription): array => [
                    'ulid' => $subscription->ulid,
                    'company' => $subscription->company?->name,
                    'company_ulid' => $subscription->company?->ulid,
                    'plan' => $subscription->plan?->name,
                    'status' => $subscription->status->value,
                    'price_per_seat_cents' => $subscription->price_per_seat_cents_snapshot,
                    'price' => Money::ofCents($subscription->price_per_seat_cents_snapshot)->format(strtoupper($subscription->currency)),
                    'currency' => $subscription->currency,
                    'seat_limit' => $subscription->seat_limit,
                    'trial_ends_at' => $subscription->trial_ends_at?->toDateString(),
                    'period_end' => $subscription->current_period_end?->toDateString(),
                ]);
        }, 'Listed subscriptions');

        return Inertia::render('Admin/Subscriptions/Index', [
            'subscriptions' => $subscriptions,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function show(string $company, SubscriptionStateMachine $machine): Response
    {
        $record = Company::query()->where('ulid', $company)->firstOrFail();

        $payload = Tenancy::without(function () use ($record, $machine): array {
            $subscription = Subscription::query()
                ->where('company_id', $record->id)
                ->with('plan:id,ulid,name,slug')
                ->latest('id')
                ->first();

            return [
                'allowed_statuses' => $subscription instanceof Subscription ? $machine->choices($subscription->status) : [],
                'subscription' => $subscription instanceof Subscription ? [
                    'ulid' => $subscription->ulid,
                    'status' => $subscription->status->value,
                    'plan' => $subscription->plan?->name,
                    'plan_ulid' => $subscription->plan?->ulid,
                    'price_per_seat_cents' => $subscription->price_per_seat_cents_snapshot,
                    'price' => Money::ofCents($subscription->price_per_seat_cents_snapshot)->format(strtoupper($subscription->currency)),
                    'currency' => $subscription->currency,
                    'interval' => $subscription->interval->value,
                    'min_seats' => $subscription->min_seats_snapshot,
                    'seat_limit' => $subscription->seat_limit,
                    'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                    'trial_ends_on' => CalendarDate::format($subscription->trial_ends_at),
                    'period_end' => $subscription->current_period_end?->toIso8601String(),
                    'renews_on' => CalendarDate::format($subscription->current_period_end),
                    'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
                    'grace_ends_on' => CalendarDate::format($subscription->grace_ends_at),
                ] : null,
            ];
        }, 'Viewed company billing');

        return Inertia::render('Admin/Subscriptions/Show', [
            'company' => ['ulid' => $record->ulid, 'name' => $record->name],
            'subscription' => $payload['subscription'],
            'allowed_statuses' => $payload['allowed_statuses'],
            'invoices' => Inertia::defer(fn (): mixed => Tenancy::without(fn () => BillingInvoice::query()
                ->select(['id', 'ulid', 'company_id', 'number', 'status', 'total_cents', 'seats_billed', 'due_at', 'paid_at'])
                ->where('company_id', $record->id)
                ->latest('id')
                ->limit(25)
                ->get()
                ->map(fn (BillingInvoice $invoice): array => [
                    'ulid' => $invoice->ulid,
                    'number' => $invoice->number,
                    'status' => $invoice->status->value,
                    'total_cents' => $invoice->total_cents,
                    'total' => Money::ofCents($invoice->total_cents)->format(strtoupper($record->currency ?: 'USD')),
                    'seats_billed' => $invoice->seats_billed,
                    'due_at' => $invoice->due_at?->toDateString(),
                    'due_on' => CalendarDate::format($invoice->due_at),
                    'paid_at' => $invoice->paid_at?->toDateString(),
                ]), 'Viewed company invoices')),
            'plans' => Plan::query()->select(['ulid', 'name', 'slug'])->orderBy('sort_order')->get()->map(fn (Plan $plan): array => [
                'ulid' => $plan->ulid,
                'name' => $plan->name,
            ]),
        ]);
    }

    public function changePlan(SubscriptionActionRequest $request, string $company, AuditLogger $audit): RedirectResponse
    {
        $record = Company::query()->where('ulid', $company)->firstOrFail();
        $plan = Plan::query()->where('ulid', $request->string('plan_ulid')->toString())->firstOrFail();
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        Tenancy::without(function () use ($record, $plan, $request, $actor, $audit): void {
            $subscription = $this->subscription($record);
            $subscription->forceFill([
                'plan_id' => $plan->id,
                'price_per_seat_cents_snapshot' => $plan->price_per_seat_cents,
                'currency' => $plan->currency,
                'interval' => $plan->billing_interval,
                'min_seats_snapshot' => $plan->min_seats,
                'max_seats_snapshot' => $plan->max_seats,
            ])->save();
            $record->forceFill(['plan' => $plan->slug])->save();
            $audit->log('subscription.plan_changed', 'Changed a company plan.', $subscription, [
                'reason' => $request->string('reason')->toString(),
                'plan' => $plan->slug,
                'actor' => $actor->ulid,
            ]);
        }, 'Changed a company plan');

        return back()->with('success', 'Plan updated for this company.');
    }

    public function extendTrial(SubscriptionActionRequest $request, string $company, SubscriptionStateMachine $machine, AuditLogger $audit): RedirectResponse
    {
        $record = Company::query()->where('ulid', $company)->firstOrFail();
        $days = (int) $request->integer('days');
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        Tenancy::without(function () use ($record, $days, $request, $machine, $actor, $audit): void {
            $subscription = $this->subscription($record);

            if (! in_array($subscription->status, [SubscriptionStatus::Trialing, SubscriptionStatus::PastDue, SubscriptionStatus::Grace], true)) {
                throw ValidationException::withMessages([
                    'days' => 'A trial can only be extended while the subscription is trialing, past due, or in grace.',
                ]);
            }

            $subscription->trial_ends_at = ($subscription->trial_ends_at ?? now())->addDays($days);
            $subscription->save();
            $record->forceFill(['trial_ends_at' => $subscription->trial_ends_at])->save();

            if (in_array($subscription->status, [SubscriptionStatus::PastDue, SubscriptionStatus::Grace], true)) {
                $machine->transition($subscription, SubscriptionStatus::Trialing, $request->string('reason')->toString(), $actor);
            }

            $audit->log('subscription.trial_extended', 'Extended a trial.', $subscription, [
                'reason' => $request->string('reason')->toString(),
                'days' => $days,
            ]);
        }, 'Extended a company trial');

        return back()->with('success', 'Trial extended.');
    }

    public function changeStatus(SubscriptionActionRequest $request, string $company, SubscriptionStateMachine $machine, AuditLogger $audit): RedirectResponse
    {
        $record = Company::query()->where('ulid', $company)->firstOrFail();
        $status = SubscriptionStatus::from($request->string('status')->toString());
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            Tenancy::without(function () use ($record, $status, $request, $machine, $actor, $audit): void {
                $subscription = $this->subscription($record);
                $updated = $machine->transition($subscription, $status, $request->string('reason')->toString(), $actor, [
                    'trial_ends_at' => $request->input('trial_ends_at'),
                ]);
                $audit->log('subscription.status_changed', 'Changed a subscription status.', $updated, [
                    'reason' => $request->string('reason')->toString(),
                    'status' => $status->value,
                ]);
            }, 'Changed a subscription status');
        } catch (InvalidSubscriptionTransition $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        return back()->with('success', 'Subscription status updated.');
    }

    public function reactivate(SubscriptionActionRequest $request, string $company, SubscriptionStateMachine $machine, AuditLogger $audit): RedirectResponse
    {
        $record = Company::query()->where('ulid', $company)->firstOrFail();
        $status = SubscriptionStatus::from($request->string('status')->toString());
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $trialEnds = $request->filled('trial_ends_at') ? CarbonImmutable::parse($request->string('trial_ends_at')->toString()) : null;

        try {
            Tenancy::without(function () use ($record, $status, $request, $machine, $actor, $audit, $trialEnds): void {
                $subscription = $this->subscription($record);
                $updated = $machine->reactivate($subscription, $status, $request->string('reason')->toString(), $actor, $trialEnds);
                $audit->log('subscription.reactivated', 'Reactivated a canceled subscription.', $updated, [
                    'reason' => $request->string('reason')->toString(),
                    'status' => $status->value,
                ]);
            }, 'Reactivated a canceled subscription');
        } catch (InvalidSubscriptionTransition $exception) {
            return back()->withErrors(['status' => $exception->getMessage()]);
        }

        return back()->with('success', 'Subscription reactivated.');
    }

    public function seatLimit(SubscriptionActionRequest $request, string $company, AuditLogger $audit): RedirectResponse
    {
        $record = Company::query()->where('ulid', $company)->firstOrFail();

        Tenancy::without(function () use ($record, $request, $audit): void {
            $subscription = $this->subscription($record);
            $limit = $request->exists('seat_limit') && $request->input('seat_limit') !== null
                ? (int) $request->integer('seat_limit')
                : null;
            $activeTechnicians = Technician::query()
                ->where('company_id', $record->id)
                ->where('status', TechnicianStatus::Active)
                ->count();

            if ($limit !== null && $limit < $activeTechnicians) {
                throw ValidationException::withMessages([
                    'seat_limit' => 'The seat limit cannot be lower than the '.$activeTechnicians.' active technicians.',
                ]);
            }

            $subscription->seat_limit = $limit;
            $subscription->save();
            $audit->log('subscription.seat_limit', 'Overrode a seat limit.', $subscription, [
                'reason' => $request->string('reason')->toString(),
                'seat_limit' => $subscription->seat_limit,
            ]);
        }, 'Overrode a seat limit');

        return back()->with('success', 'Seat limit updated.');
    }

    public function pay(Request $request, string $company, BillingGateway $gateway, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'invoice_ulid' => ['required', 'string', 'size:26'],
            'amount' => ['required', 'string', 'max:12'],
            'method' => ['required', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $amountCents = Money::centsFromMajor($data['amount']);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['amount' => $exception->getMessage()]);
        }
        $record = Company::query()->where('ulid', $company)->firstOrFail();
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        Tenancy::without(function () use ($record, $data, $amountCents, $gateway, $actor, $audit): void {
            $invoice = BillingInvoice::query()->where('company_id', $record->id)->where('ulid', $data['invoice_ulid'])->firstOrFail();
            $payment = $gateway->recordPayment($invoice, $amountCents, $data['method'], $data['reference'] ?? null, $actor);
            $audit->log('billing.payment_recorded', 'Recorded a manual payment.', $payment, [
                'reason' => $data['reason'],
                'amount_cents' => $payment->amount_cents,
            ]);
        }, 'Recorded a manual payment');

        return back()->with('success', 'Payment recorded.');
    }

    public function void(Request $request, string $company, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'invoice_ulid' => ['required', 'string', 'size:26'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $record = Company::query()->where('ulid', $company)->firstOrFail();

        Tenancy::without(function () use ($record, $data, $audit): void {
            $invoice = BillingInvoice::query()->where('company_id', $record->id)->where('ulid', $data['invoice_ulid'])->firstOrFail();

            if ($invoice->status === InvoiceStatus::Paid) {
                throw ValidationException::withMessages(['invoice' => 'A paid invoice cannot be voided.']);
            }

            $invoice->status = InvoiceStatus::Void;
            $invoice->save();
            $audit->log('billing.invoice_voided', 'Voided an invoice.', $invoice, ['reason' => $data['reason']]);
        }, 'Voided an invoice');

        return back()->with('success', 'Invoice voided.');
    }

    private function subscription(Company $company): Subscription
    {
        $subscription = Subscription::query()->where('company_id', $company->id)->latest('id')->first();

        if (! $subscription instanceof Subscription) {
            throw ValidationException::withMessages(['subscription' => 'This company has no subscription.']);
        }

        return $subscription;
    }
}
