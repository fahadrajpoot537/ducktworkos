<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BillingInterval;
use App\Enums\InvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Mail\BillingNotice;
use App\Models\Activity;
use App\Models\BillingInvoice;
use App\Models\Scopes\CompanyScope;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\InvoiceIssuer;
use App\Services\Billing\SeatCalculator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class GenerateInvoices extends Command
{
    protected $signature = 'billing:generate';

    protected $description = 'Issue the next period invoice for due subscriptions and warn on overdue invoices.';

    public function handle(InvoiceIssuer $issuer, SeatCalculator $seats): int
    {
        $checked = 0;
        $generated = 0;
        $skips = [];

        Subscription::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->with(['company:id,ulid,name'])
            ->whereIn('status', [SubscriptionStatus::Trialing, SubscriptionStatus::Active])
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use ($issuer, $seats, &$checked, &$generated, &$skips): void {
                foreach ($subscriptions as $subscription) {
                    $checked++;
                    $context = app(TenantContext::class);
                    $context->set($subscription->company_id);

                    try {
                        $reason = $this->issue($subscription, $issuer, $seats);

                        if ($reason === null) {
                            $generated++;
                        } else {
                            $skips[] = 'Skipped '.$this->label($subscription).': '.$reason;
                        }
                    } finally {
                        $context->forget();
                    }
                }
            });

        $this->info('Checked '.$checked.', generated '.$generated.', skipped '.count($skips).'.');

        foreach ($skips as $line) {
            $this->line($line);
        }

        BillingInvoice::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('status', InvoiceStatus::Open)
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->orderBy('id')
            ->chunkById(100, function ($invoices): void {
                foreach ($invoices as $invoice) {
                    $this->overdue($invoice);
                }
            });

        return self::SUCCESS;
    }

    private function issue(Subscription $subscription, InvoiceIssuer $issuer, SeatCalculator $seats): ?string
    {
        if ($subscription->status === SubscriptionStatus::Trialing) {
            return 'trialing';
        }

        $start = $subscription->current_period_start;
        $end = $subscription->current_period_end;

        if ($start === null || $end === null) {
            return 'no period dates';
        }

        if ($end->greaterThan(now())) {
            $hasInvoice = BillingInvoice::query()
                ->withoutGlobalScope(CompanyScope::class)
                ->where('subscription_id', $subscription->id)
                ->exists();

            if ($hasInvoice) {
                return 'period not ended';
            }

            return $this->openCurrentPeriod($subscription, $issuer, $seats, $start, $end);
        }

        $key = $subscription->company_id.':'.$start->toDateString();
        $exists = BillingInvoice::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('idempotency_key', $key)
            ->exists();

        if ($exists) {
            return 'invoice exists';
        }

        if ($seats->quote($subscription, $seats->countFromDatabase($subscription->company_id))['billable'] < 1) {
            return 'zero seats';
        }

        $invoice = $issuer->issueForPeriod($subscription, $start->toDateString(), $end->toDateString());

        if (! $invoice instanceof BillingInvoice) {
            return 'invoice exists';
        }

        $subscription->current_period_start = $end->copy();
        $subscription->current_period_end = $subscription->interval === BillingInterval::Yearly
            ? $end->copy()->addYear()
            : $end->copy()->addMonth();
        $subscription->save();

        $this->mail($subscription->company_id, 'billing:invoice:'.$invoice->id.':created', 'A Ductworkos invoice is ready', 'Invoice created', 'Invoice '.$invoice->number.' is open.');

        return null;
    }

    private function openCurrentPeriod(Subscription $subscription, InvoiceIssuer $issuer, SeatCalculator $seats, Carbon $start, Carbon $end): ?string
    {
        if ($seats->quote($subscription, $seats->countFromDatabase($subscription->company_id))['billable'] < 1) {
            return 'zero seats';
        }

        $invoice = $issuer->issueForPeriod($subscription, $start->toDateString(), $end->toDateString());

        if (! $invoice instanceof BillingInvoice) {
            return 'invoice exists';
        }

        $this->mail($subscription->company_id, 'billing:invoice:'.$invoice->id.':created', 'A Ductworkos invoice is ready', 'Invoice created', 'Invoice '.$invoice->number.' is open.');

        return null;
    }

    private function label(Subscription $subscription): string
    {
        $name = $subscription->company?->name;

        return is_string($name) && $name !== '' ? $name : $subscription->ulid;
    }

    private function overdue(BillingInvoice $invoice): void
    {
        $sent = Activity::query()
            ->where('event', 'billing.overdue.sent')
            ->where('subject_type', $invoice->getMorphClass())
            ->where('subject_id', $invoice->id)
            ->exists();

        if ($sent) {
            return;
        }

        activity()->event('billing.overdue.sent')->performedOn($invoice)->tap(function (Activity $record) use ($invoice): void {
            $record->company_id = $invoice->company_id;
        })->log('Payment overdue notice sent.');

        $this->mail($invoice->company_id, 'billing:invoice:'.$invoice->id.':overdue', 'A Ductworkos invoice is overdue', 'Payment overdue', 'Invoice '.$invoice->number.' is past due.');
    }

    private function mail(int $companyId, string $key, string $subject, string $headline, string $body): void
    {
        $email = User::query()->withoutGlobalScope(CompanyScope::class)->where('company_id', $companyId)->orderBy('id')->value('email');

        if (! is_string($email) || $email === '') {
            return;
        }

        $inserted = DB::table('notification_logs')->insertOrIgnore([
            'company_id' => $companyId,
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
