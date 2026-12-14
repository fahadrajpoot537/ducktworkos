<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\CompanyStatus;
use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\BillingInvoice;
use App\Models\Company;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\SeatCalculator;
use App\Support\Audit\AuditLogger;
use App\Support\Billing\BillingSuspensionAccess;
use App\Support\Billing\Money;
use App\Support\Dates\CalendarDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class BillingSettingsController extends Controller
{
    public function show(SeatCalculator $seats): Response
    {
        $this->authorize('viewAny', BillingInvoice::class);
        $company = $this->company();
        $subscription = Subscription::query()->with('plan:id,ulid,name')->latest('id')->first();
        $active = $seats->activeCount($company);
        $quote = $subscription instanceof Subscription ? $seats->quote($subscription, $active) : null;
        $billingLock = BillingSuspensionAccess::billingLocked($company);
        $suspended = $billingLock || $company->status === CompanyStatus::Suspended;
        $overdue = BillingInvoice::query()
            ->select(['ulid', 'number', 'status', 'total_cents', 'due_at'])
            ->whereIn('status', [InvoiceStatus::Open, InvoiceStatus::Uncollectible])
            ->latest('id')
            ->limit(24)
            ->get();

        return Inertia::render('App/Settings/Billing', [
            'suspended' => $suspended,
            'suspension_message' => $billingLock
                ? 'Your account is suspended due to billing'
                : 'Your account is suspended.',
            'support_email' => PlatformSetting::get('support.email'),
            'amount_due_cents' => (int) $overdue->sum('total_cents'),
            'amount_due' => Money::ofCents((int) $overdue->sum('total_cents'))->format($this->moneyCode($subscription, $company)),
            'overdue_invoices' => $overdue->map(fn (BillingInvoice $invoice): array => [
                'ulid' => $invoice->ulid,
                'number' => $invoice->number,
                'status' => $invoice->status->value,
                'total_cents' => $invoice->total_cents,
                'total' => Money::ofCents($invoice->total_cents)->format($this->moneyCode($subscription, $company)),
                'due_at' => $invoice->due_at?->toDateString(),
                'due_on' => CalendarDate::format($invoice->due_at),
            ])->all(),
            'subscription' => $subscription instanceof Subscription ? [
                'status' => $subscription->status->value,
                'plan' => $subscription->plan?->name,
                'currency' => $subscription->currency,
                'interval' => $subscription->interval->value,
                'price_per_seat_cents' => $subscription->price_per_seat_cents_snapshot,
                'amount' => Money::ofCents($quote['total_cents'] ?? 0)->format(strtoupper($subscription->currency)),
                'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                'trial_ends_on' => CalendarDate::format($subscription->trial_ends_at),
                'period_end' => $subscription->current_period_end?->toIso8601String(),
                'renews_on' => CalendarDate::format($subscription->current_period_end),
                'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
                'grace_ends_on' => CalendarDate::format($subscription->grace_ends_at),
                'seats' => $quote,
            ] : null,
            'plans' => Plan::query()->where('is_public', true)->where('is_active', true)->orderBy('sort_order')->get()->map(fn (Plan $plan): array => [
                'ulid' => $plan->ulid,
                'name' => $plan->name,
                'price_per_seat_cents' => $plan->price_per_seat_cents,
                'price' => Money::ofCents($plan->price_per_seat_cents)->format(strtoupper($plan->currency)),
                'currency' => $plan->currency,
                'interval' => $plan->billing_interval->value,
                'min_seats' => $plan->min_seats,
            ]),
            'invoices' => Inertia::defer(fn () => BillingInvoice::query()
                ->select(['ulid', 'number', 'status', 'total_cents', 'seats_billed', 'period_start', 'period_end', 'due_at'])
                ->latest('id')
                ->limit(24)
                ->get()
                ->map(fn (BillingInvoice $invoice): array => [
                    'ulid' => $invoice->ulid,
                    'number' => $invoice->number,
                    'status' => $invoice->status->value,
                    'total_cents' => $invoice->total_cents,
                    'total' => Money::ofCents($invoice->total_cents)->format($this->moneyCode($subscription, $company)),
                    'seats_billed' => $invoice->seats_billed,
                    'period_start' => $invoice->period_start->toDateString(),
                    'period_end' => $invoice->period_end->toDateString(),
                    'period_start_on' => CalendarDate::format($invoice->period_start),
                    'period_end_on' => CalendarDate::format($invoice->period_end),
                    'due_at' => $invoice->due_at?->toDateString(),
                    'due_on' => CalendarDate::format($invoice->due_at),
                ])),
        ]);
    }

    public function requestChange(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('subscription.manage-billing') ?? false, 403);
        $data = $request->validate([
            'plan_ulid' => ['required', 'string', 'size:26'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $plan = Plan::query()->where('ulid', $data['plan_ulid'])->where('is_public', true)->where('is_active', true)->firstOrFail();
        $audit->log('subscription.change_requested', 'Requested a plan change.', $plan, [
            'plan' => $plan->slug,
            'note' => $data['note'] ?? null,
        ]);

        return back()->with('success', 'Plan change requested. A platform admin will confirm it.');
    }

    private function moneyCode(?Subscription $subscription, Company $company): string
    {
        if ($subscription instanceof Subscription && $subscription->currency !== '') {
            return strtoupper($subscription->currency);
        }

        return strtoupper($company->currency);
    }

    private function company(): Company
    {
        $user = request()->user();
        abort_unless($user instanceof User, 403);
        $company = $user->company()->first();
        abort_if($company === null, 404);

        return $company;
    }
}
