<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Models\BillingInvoice;
use App\Models\BillingInvoiceItem;
use App\Models\PlatformSetting;
use App\Models\Scopes\CompanyScope;
use App\Models\Subscription;
use App\Support\Billing\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class InvoiceIssuer
{
    public function __construct(private readonly SeatCalculator $seats) {}

    public function issueForPeriod(Subscription $subscription, string $periodStart, string $periodEnd): ?BillingInvoice
    {
        $key = $subscription->company_id.':'.$periodStart;

        if (BillingInvoice::query()->withoutGlobalScope(CompanyScope::class)->where('idempotency_key', $key)->exists()) {
            return null;
        }

        $active = $this->seats->countFromDatabase($subscription->company_id);
        $quote = $this->seats->quote($subscription, $active);
        $subtotal = Money::ofCents($quote['total_cents']);
        $dueDays = (int) (PlatformSetting::get('billing.invoice_due_days', '14') ?? '14');

        try {
            return DB::transaction(function () use ($subscription, $periodStart, $periodEnd, $key, $quote, $subtotal, $dueDays): ?BillingInvoice {
                if (BillingInvoice::query()->withoutGlobalScope(CompanyScope::class)->where('idempotency_key', $key)->lockForUpdate()->exists()) {
                    return null;
                }

                $number = $this->nextNumber($subscription->company_id);

                $invoice = new BillingInvoice([
                    'subscription_id' => $subscription->id,
                    'number' => $number,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'status' => InvoiceStatus::Open,
                    'subtotal_cents' => $subtotal->cents,
                    'tax_cents' => 0,
                    'total_cents' => $subtotal->cents,
                    'seats_billed' => $quote['billable'],
                    'unit_price_cents' => $subscription->price_per_seat_cents_snapshot,
                    'due_at' => now()->addDays($dueDays),
                    'idempotency_key' => $key,
                ]);
                $invoice->company_id = $subscription->company_id;
                $invoice->save();

                $item = new BillingInvoiceItem([
                    'billing_invoice_id' => $invoice->id,
                    'description' => 'Seats for '.$periodStart.' to '.$periodEnd,
                    'quantity' => $quote['billable'],
                    'unit_price_cents' => $subscription->price_per_seat_cents_snapshot,
                    'amount_cents' => $subtotal->cents,
                ]);
                $item->company_id = $subscription->company_id;
                $item->save();

                return $invoice;
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    private function nextNumber(int $companyId): string
    {
        $count = BillingInvoice::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)
            ->lockForUpdate()
            ->count();

        return 'INV-'.str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
    }
}
