<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\Scopes\CompanyScope;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Billing\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManualGateway implements BillingGateway
{
    public function __construct(
        private readonly SubscriptionStateMachine $machine,
        private readonly AuditLogger $audit,
    ) {}

    public function name(): string
    {
        return 'manual';
    }

    public function recordPayment(BillingInvoice $invoice, int $amountCents, string $method, ?string $reference, ?User $actor): BillingPayment
    {
        $amount = Money::ofCents($amountCents);

        return DB::transaction(function () use ($invoice, $amount, $method, $reference, $actor): BillingPayment {
            $locked = BillingInvoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

            if (! $locked instanceof BillingInvoice || ! in_array($locked->status, [InvoiceStatus::Open, InvoiceStatus::Draft], true)) {
                throw ValidationException::withMessages([
                    'invoice' => 'This invoice cannot take a payment.',
                ]);
            }

            $paid = (int) $locked->payments()->sum('amount_cents');

            if ($paid + $amount->cents > $locked->total_cents) {
                throw ValidationException::withMessages([
                    'amount_cents' => 'The payment is larger than the balance due.',
                ]);
            }

            $payment = new BillingPayment([
                'billing_invoice_id' => $locked->id,
                'amount_cents' => $amount->cents,
                'method' => $method,
                'reference' => $reference,
                'recorded_by' => $actor?->id,
                'provider' => $this->name(),
            ]);
            $payment->company_id = $locked->company_id;
            $payment->save();

            if ($paid + $amount->cents === $locked->total_cents) {
                $locked->status = InvoiceStatus::Paid;
                $locked->paid_at = now();
                $locked->save();
                $this->restoreAfterPayment($locked, $actor);
            }

            return $payment;
        });
    }

    private function restoreAfterPayment(BillingInvoice $invoice, ?User $actor): void
    {
        $subscription = Subscription::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $invoice->company_id)
            ->latest('id')
            ->first();

        if (! $subscription instanceof Subscription || ! in_array($subscription->status, [
            SubscriptionStatus::PastDue,
            SubscriptionStatus::Grace,
            SubscriptionStatus::Suspended,
        ], true)) {
            return;
        }

        $updated = $this->machine->transition($subscription, SubscriptionStatus::Active, 'payment received', $actor, [
            'invoice_id' => $invoice->ulid,
        ]);
        $this->audit->log('subscription.status_changed', 'Payment restored the subscription.', $updated, [
            'reason' => 'payment received',
            'invoice_id' => $invoice->ulid,
        ]);
    }
}
