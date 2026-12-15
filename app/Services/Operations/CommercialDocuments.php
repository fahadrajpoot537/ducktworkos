<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\QuoteStatus;
use App\Enums\ServiceInvoiceStatus;
use App\Models\Company;
use App\Models\CompanyBranding;
use App\Models\Customer;
use App\Models\Project;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Scopes\CompanyScope;
use App\Models\ServiceInvoice;
use App\Models\ServiceInvoiceItem;
use App\Models\ServicePayment;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderMaterialEntry;
use App\Services\Numbering\SequenceNumberer;
use App\Services\SettingsResolver;
use App\Support\Audit\AuditLogger;
use App\Support\Billing\Cents;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class CommercialDocuments
{
    public function __construct(
        private readonly SequenceNumberer $numbers,
        private readonly SettingsResolver $settings,
        private readonly ProjectWorkflow $projects,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<array{description: string, quantity: string, unit_price_cents: int}>  $lines
     */
    public function createQuote(WorkOrder $order, array $lines, ?string $validUntil): Quote
    {
        $customer = Customer::query()->find($order->customer_id);
        $company = Company::query()->find($order->company_id);

        if (! $customer instanceof Customer || ! $company instanceof Company || $lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one quote line.']);
        }

        return DB::transaction(function () use ($order, $lines, $validUntil, $company, $customer): Quote {
            $totals = $this->price($company, $lines);
            $quote = new Quote;
            $quote->setAttribute('number', $this->numbers->next($company->id, 'quote', 'Q-'));
            $quote->setAttribute('customer_id', $customer->id);
            $quote->setAttribute('location_id', $order->location_id);
            $quote->setAttribute('work_order_id', $order->id);
            $quote->setAttribute('status', QuoteStatus::Draft);
            $quote->setAttribute('valid_until', $validUntil);
            $quote->setAttribute('subtotal_cents', $totals['subtotal']);
            $quote->setAttribute('tax_cents', $totals['tax']);
            $quote->setAttribute('total_cents', $totals['total']);
            $quote->setAttribute('currency', $company->currency);
            $quote->save();

            foreach ($totals['lines'] as $index => $line) {
                $item = new QuoteItem([
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_price_cents' => $line['unit_price_cents'],
                    'line_total_cents' => $line['line_total_cents'],
                    'sort' => $index,
                ]);
                $item->setAttribute('quote_id', $quote->id);
                $item->save();
            }

            $this->audit->log('quotes.created', 'Quote '.$quote->number.' was created.', $quote);

            return $quote;
        });
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_cents: int}>  $lines
     */
    public function createStandaloneQuote(Customer $customer, ?int $locationId, array $lines, ?string $validUntil): Quote
    {
        $company = Company::query()->find($customer->getAttribute('company_id'));

        if (! $company instanceof Company || $lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one quote line.']);
        }

        return DB::transaction(function () use ($customer, $locationId, $lines, $validUntil, $company): Quote {
            $totals = $this->price($company, $lines);
            $quote = new Quote;
            $quote->setAttribute('number', $this->numbers->next($company->id, 'quote', 'Q-'));
            $quote->setAttribute('customer_id', $customer->id);
            $quote->setAttribute('location_id', $locationId);
            $quote->setAttribute('status', QuoteStatus::Draft);
            $quote->setAttribute('valid_until', $validUntil);
            $quote->setAttribute('subtotal_cents', $totals['subtotal']);
            $quote->setAttribute('tax_cents', $totals['tax']);
            $quote->setAttribute('total_cents', $totals['total']);
            $quote->setAttribute('currency', $company->currency);
            $quote->save();

            foreach ($totals['lines'] as $index => $line) {
                $item = new QuoteItem([
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_price_cents' => $line['unit_price_cents'],
                    'line_total_cents' => $line['line_total_cents'],
                    'sort' => $index,
                ]);
                $item->setAttribute('quote_id', $quote->id);
                $item->save();
            }

            $this->audit->log('quotes.created', 'Quote '.$quote->number.' was created.', $quote);

            return $quote;
        });
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_cents: int}>  $lines
     */
    public function updateDraftQuote(Quote $quote, array $lines, ?string $validUntil): Quote
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one quote line.']);
        }

        return DB::transaction(function () use ($quote, $lines, $validUntil): Quote {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->first();

            if (! $locked instanceof Quote || $locked->status !== QuoteStatus::Draft) {
                throw ValidationException::withMessages(['quote' => 'Only a draft quote can be edited.']);
            }

            $company = Company::query()->find($locked->getAttribute('company_id'));

            if (! $company instanceof Company) {
                throw ValidationException::withMessages(['quote' => 'This quote cannot be edited.']);
            }

            $totals = $this->price($company, $lines);
            $locked->setAttribute('valid_until', $validUntil);
            $locked->setAttribute('subtotal_cents', $totals['subtotal']);
            $locked->setAttribute('tax_cents', $totals['tax']);
            $locked->setAttribute('total_cents', $totals['total']);
            $locked->save();
            QuoteItem::query()->where('quote_id', $locked->id)->delete();

            foreach ($totals['lines'] as $index => $line) {
                $item = new QuoteItem([
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_price_cents' => $line['unit_price_cents'],
                    'line_total_cents' => $line['line_total_cents'],
                    'sort' => $index,
                ]);
                $item->setAttribute('quote_id', $locked->id);
                $item->save();
            }

            $this->audit->log('quotes.updated', 'Quote '.$locked->number.' was updated.', $locked);

            return $locked;
        });
    }

    /**
     * @return array{quote: Quote, token: string}
     */
    public function sendQuote(Quote $quote): array
    {
        return DB::transaction(function () use ($quote): array {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->first();

            if (! $locked instanceof Quote || ! in_array($locked->status, [QuoteStatus::Draft, QuoteStatus::Sent], true)) {
                throw ValidationException::withMessages(['status' => 'This quote cannot be sent.']);
            }

            if ((int) $locked->total_cents < 1) {
                throw ValidationException::withMessages(['quote' => 'Enter a price before sending this quote.']);
            }

            $token = bin2hex(random_bytes(32));
            $locked->setAttribute('public_token_hash', hash('sha256', $token));
            $locked->setAttribute('public_token_expires_at', now()->addDays($this->quoteDays($locked)));
            $locked->setAttribute('sent_at', now());
            $locked->setAttribute('status', QuoteStatus::Sent);
            $locked->save();
            $this->audit->log('quotes.sent', 'Quote '.$locked->number.' was sent.', $locked);

            return ['quote' => $locked, 'token' => $token];
        });
    }

    public function findByToken(string $token): Quote
    {
        $quote = Quote::query()->withoutGlobalScopes()->where('public_token_hash', hash('sha256', $token))->first();

        if (! $quote instanceof Quote) {
            abort(404);
        }

        return $quote;
    }

    public function quoteHasLapsed(Quote $quote): bool
    {
        if ($quote->status === QuoteStatus::Expired) {
            return true;
        }

        if ($quote->status !== QuoteStatus::Sent) {
            return false;
        }

        if ($quote->valid_until !== null && $quote->valid_until->toDateString() < now()->toDateString()) {
            return true;
        }

        return $quote->public_token_expires_at !== null && $quote->public_token_expires_at->isPast();
    }

    public function displayedQuoteStatus(Quote $quote): string
    {
        if ($quote->status === QuoteStatus::Sent && $this->quoteHasLapsed($quote)) {
            return QuoteStatus::Expired->value;
        }

        return $quote->status->value;
    }

    public function expireQuotes(): int
    {
        $today = now()->toDateString();
        $changed = 0;

        Quote::query()->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('status', QuoteStatus::Sent->value)
            ->where(function ($query) use ($today): void {
                $query->where(function ($query) use ($today): void {
                    $query->whereNotNull('valid_until')->whereDate('valid_until', '<', $today);
                })->orWhere(function ($query): void {
                    $query->whereNotNull('public_token_expires_at')->where('public_token_expires_at', '<', now());
                });
            })
            ->orderBy('id')
            ->chunkById(100, function ($quotes) use (&$changed): void {
                foreach ($quotes as $quote) {
                    $changed += Quote::query()->withoutGlobalScopes()
                        ->whereKey($quote->id)
                        ->where('status', QuoteStatus::Sent->value)
                        ->update(['status' => QuoteStatus::Expired->value]);
                }
            });

        return $changed;
    }

    public function decideQuote(Quote $quote, string $decision, string $name, string $ip): Quote
    {
        if (! in_array($decision, ['accepted', 'declined'], true) || trim($name) === '') {
            throw ValidationException::withMessages(['decision' => 'Enter your name and choose accept or decline.']);
        }

        return DB::transaction(function () use ($quote, $decision, $name, $ip): Quote {
            $locked = Quote::query()->withoutGlobalScopes()->whereKey($quote->id)->lockForUpdate()->first();

            if (! $locked instanceof Quote || $locked->status !== QuoteStatus::Sent || $this->quoteHasLapsed($locked)) {
                $message = $locked instanceof Quote && $this->quoteHasLapsed($locked)
                    ? 'This quote has expired.'
                    : 'This quote can no longer be updated.';

                throw ValidationException::withMessages(['quote' => $message]);
            }

            $locked->setAttribute('status', $decision === 'accepted' ? QuoteStatus::Accepted : QuoteStatus::Declined);
            $locked->accepted_by_name = $name;
            $locked->setAttribute('accepted_at', now());
            $locked->setAttribute('accepted_ip_hash', hash_hmac('sha256', $ip, (string) config('app.key')));
            $locked->save();

            return $locked;
        });
    }

    public function invoiceWorkOrder(WorkOrder $order): ServiceInvoice
    {
        if ($order->status->value !== 'completed') {
            throw ValidationException::withMessages(['work_order' => 'Finish the job before creating an invoice.']);
        }

        $company = Company::query()->findOrFail($order->company_id);
        $customer = Customer::query()->findOrFail($order->customer_id);
        $lines = [];

        foreach (WorkOrderLaborEntry::query()->where('work_order_id', $order->id)->where('billable', true)->get() as $labor) {
            $lines[] = [
                'description' => ($labor->description ?: 'Labor').' ('.$labor->minutes.' min)',
                'quantity' => '1',
                'unit_price_cents' => Cents::labor($labor->minutes, $labor->hourly_rate_cents),
            ];
        }

        foreach (WorkOrderMaterialEntry::query()->where('work_order_id', $order->id)->where('billable', true)->get() as $material) {
            $lines[] = [
                'description' => $material->description,
                'quantity' => (string) $material->quantity,
                'unit_price_cents' => $material->unit_price_cents,
            ];
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add billable time or materials before invoicing.']);
        }

        return $this->storeInvoice($company, $customer, $lines, 'service', $order->id, null);
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_cents: int}>  $lines
     */
    public function updateDraft(ServiceInvoice $invoice, array $lines): ServiceInvoice
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one invoice line.']);
        }

        return DB::transaction(function () use ($invoice, $lines): ServiceInvoice {
            $locked = ServiceInvoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

            if (! $locked instanceof ServiceInvoice || $locked->status !== ServiceInvoiceStatus::Draft) {
                throw ValidationException::withMessages(['invoice' => 'Only a draft invoice can be edited.']);
            }

            $company = Company::query()->find($locked->getAttribute('company_id'));

            if (! $company instanceof Company) {
                throw ValidationException::withMessages(['invoice' => 'This invoice cannot be edited.']);
            }

            $totals = $this->price($company, $lines);
            $locked->setAttribute('subtotal_cents', $totals['subtotal']);
            $locked->setAttribute('tax_cents', $totals['tax']);
            $locked->setAttribute('total_cents', $totals['total']);
            $locked->setAttribute('pdf_path', null);
            $locked->save();
            ServiceInvoiceItem::query()->where('service_invoice_id', $locked->id)->delete();
            $this->storeLines($locked, $totals['lines']);
            $this->audit->log('service_invoices.updated', 'Invoice '.$locked->number.' was updated.', $locked);

            return $locked;
        });
    }

    public function sendInvoice(ServiceInvoice $invoice): ServiceInvoice
    {
        return DB::transaction(function () use ($invoice): ServiceInvoice {
            $locked = ServiceInvoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

            if (! $locked instanceof ServiceInvoice || $locked->status !== ServiceInvoiceStatus::Draft) {
                throw ValidationException::withMessages(['invoice' => 'Only a draft invoice can be sent.']);
            }

            $company = Company::query()->find($locked->getAttribute('company_id'));
            $locked->setAttribute('issued_at', now());
            $locked->setAttribute('status', ServiceInvoiceStatus::Sent);

            if ($locked->due_at === null && $company instanceof Company) {
                $days = $this->settings->integer($company, 'work_orders.invoice_due_days');
                $locked->setAttribute('due_at', now()->addDays($days)->toDateString());
            }

            $locked->setAttribute('pdf_path', null);
            $locked->save();
            $this->pdf($locked);
            $this->audit->log('service_invoices.sent', 'Invoice '.$locked->number.' was sent.', $locked);

            return $locked;
        });
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_cents: int, milestone_id?: int}>  $lines
     */
    public function invoiceProject(Project $project, array $lines, string $type): ServiceInvoice
    {
        $company = Company::query()->findOrFail($project->company_id);
        $customer = Customer::query()->findOrFail($project->customer_id);
        $totals = $this->price($company, $lines);
        $this->projects->assertInvoiceWithinBudget($project, $totals['total']);

        return $this->storeInvoice($company, $customer, $lines, $type, null, $project->id);
    }

    public function recordPayment(ServiceInvoice $invoice, int $amountCents, string $method, ?string $reference, User $actor): ServiceInvoice
    {
        if ($amountCents < 1) {
            throw ValidationException::withMessages(['amount' => 'Enter the amount received.']);
        }

        return DB::transaction(function () use ($invoice, $amountCents, $method, $reference, $actor): ServiceInvoice {
            $locked = ServiceInvoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

            if (! $locked instanceof ServiceInvoice || in_array($locked->status, [ServiceInvoiceStatus::Draft, ServiceInvoiceStatus::Void], true)) {
                throw ValidationException::withMessages(['invoice' => 'Send the invoice before recording a payment.']);
            }

            if ($locked->issued_at === null) {
                $locked->setAttribute('issued_at', now());
            }

            if ($locked->amount_paid_cents + $amountCents > $locked->total_cents) {
                throw ValidationException::withMessages(['amount' => 'That payment is more than the balance.']);
            }

            $payment = new ServicePayment([
                'amount_cents' => $amountCents,
                'method' => $method,
                'reference' => $reference,
            ]);
            $payment->setAttribute('service_invoice_id', $locked->id);
            $payment->setAttribute('recorded_by', (int) $actor->company_id === (int) $locked->getAttribute('company_id') ? $actor->id : null);
            $payment->save();
            $locked->setAttribute('pdf_path', null);
            $this->syncPaid($locked);
            $this->audit->log('service_invoices.payment', 'A payment was recorded on '.$locked->number.'.', $locked);

            return $locked;
        });
    }

    public function voidInvoice(ServiceInvoice $invoice, string $reason): ServiceInvoice
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        return DB::transaction(function () use ($invoice, $reason): ServiceInvoice {
            $locked = ServiceInvoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

            if (! $locked instanceof ServiceInvoice || $locked->status === ServiceInvoiceStatus::Void) {
                throw ValidationException::withMessages(['invoice' => 'This invoice is already void.']);
            }

            $locked->void_reason = $reason;
            $locked->setAttribute('status', ServiceInvoiceStatus::Void);
            $locked->setAttribute('pdf_path', null);
            $locked->save();
            $this->audit->log('service_invoices.voided', 'Invoice '.$locked->number.' was voided.', $locked);

            return $locked;
        });
    }

    public function resendInvoice(ServiceInvoice $invoice): ServiceInvoice
    {
        return DB::transaction(function () use ($invoice): ServiceInvoice {
            $locked = ServiceInvoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

            if (! $locked instanceof ServiceInvoice || ! in_array($locked->status, [ServiceInvoiceStatus::Sent, ServiceInvoiceStatus::PartiallyPaid, ServiceInvoiceStatus::Paid], true)) {
                throw ValidationException::withMessages(['invoice' => 'Only a sent invoice can be sent again. Nothing was saved.']);
            }

            $this->pdf($locked);

            return $locked->fresh() ?? $locked;
        });
    }

    public function discardDraft(ServiceInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $locked = ServiceInvoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

            if (! $locked instanceof ServiceInvoice || $locked->status !== ServiceInvoiceStatus::Draft) {
                throw ValidationException::withMessages(['invoice' => 'Only a draft invoice can be discarded. Nothing was saved.']);
            }

            if (ServicePayment::query()->where('service_invoice_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['invoice' => 'This invoice has a payment and cannot be discarded. Nothing was saved.']);
            }

            $number = $locked->number;
            $locked->delete();
            $this->audit->log('service_invoices.discarded', 'Invoice '.$number.' was discarded.', $locked);
        });
    }

    public function duplicateInvoice(ServiceInvoice $invoice): ServiceInvoice
    {
        $company = Company::query()->find($invoice->getAttribute('company_id'));
        $customer = Customer::query()->find($invoice->getAttribute('customer_id'));
        $items = ServiceInvoiceItem::query()->where('service_invoice_id', $invoice->id)->orderBy('sort')->get();

        if (! $company instanceof Company || ! $customer instanceof Customer || $items->isEmpty()) {
            throw ValidationException::withMessages(['invoice' => 'This invoice cannot be copied.']);
        }

        $lines = [];

        foreach ($items as $item) {
            $lines[] = [
                'description' => $item->description,
                'quantity' => (string) $item->quantity,
                'unit_price_cents' => $item->unit_price_cents,
            ];
        }

        return $this->storeInvoice($company, $customer, $lines, 'service', null, null);
    }

    public function duplicateQuote(Quote $quote): Quote
    {
        $customer = Customer::query()->find($quote->getAttribute('customer_id'));
        $items = QuoteItem::query()->where('quote_id', $quote->id)->orderBy('sort')->get();

        if (! $customer instanceof Customer || $items->isEmpty()) {
            throw ValidationException::withMessages(['quote' => 'This quote cannot be copied.']);
        }

        $lines = [];

        foreach ($items as $item) {
            $lines[] = [
                'description' => $item->description,
                'quantity' => (string) $item->quantity,
                'unit_price_cents' => $item->unit_price_cents,
            ];
        }

        $locationId = $quote->getAttribute('location_id');

        return $this->createStandaloneQuote($customer, is_numeric($locationId) ? (int) $locationId : null, $lines, $quote->valid_until?->toDateString());
    }

    public function reversePayment(ServiceInvoice $invoice, ServicePayment $payment, string $reason, User $actor): ServiceInvoice
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required.']);
        }

        return DB::transaction(function () use ($invoice, $payment, $reason, $actor): ServiceInvoice {
            $locked = ServiceInvoice::query()->whereKey($invoice->id)->lockForUpdate()->first();
            $row = ServicePayment::query()->whereKey($payment->id)->lockForUpdate()->first();

            if (! $locked instanceof ServiceInvoice || ! $row instanceof ServicePayment || (int) $row->getAttribute('service_invoice_id') !== (int) $locked->id) {
                throw ValidationException::withMessages(['reason' => 'That payment is not on this invoice. Nothing was saved.']);
            }

            if (in_array($locked->status, [ServiceInvoiceStatus::Draft, ServiceInvoiceStatus::Void], true)) {
                throw ValidationException::withMessages(['reason' => 'This invoice cannot have a payment reversed. Nothing was saved.']);
            }

            if ($row->reversed_at !== null) {
                throw ValidationException::withMessages(['reason' => 'This payment is already reversed. Nothing was saved.']);
            }

            $row->forceFill([
                'reversed_at' => now(),
                'reverse_reason' => $reason,
                'reversed_by' => (int) $actor->company_id === (int) $locked->getAttribute('company_id') ? $actor->id : null,
            ])->save();
            $locked->setAttribute('pdf_path', null);
            $this->syncPaid($locked);
            $this->audit->log('service_invoices.payment_reversed', 'A payment on '.$locked->number.' was reversed.', $locked, ['reason' => $reason]);

            return $locked;
        });
    }

    public function pdf(ServiceInvoice $invoice): string
    {
        if (is_string($invoice->pdf_path) && $invoice->pdf_path !== '' && Storage::disk($this->diskName())->exists($invoice->pdf_path)) {
            return $invoice->pdf_path;
        }

        $companyId = $invoice->getAttribute('company_id');
        $company = is_numeric($companyId) ? Company::query()->find((int) $companyId) : null;

        if (! $company instanceof Company) {
            throw ValidationException::withMessages(['invoice' => 'This invoice cannot be printed.']);
        }
        $html = view('pdf.service-invoice', [
            'invoice' => $invoice,
            'items' => ServiceInvoiceItem::query()->where('service_invoice_id', $invoice->id)->orderBy('sort')->get(),
            'company' => $company,
            'logo' => $this->logoDataUri($company),
        ])->render();
        $dompdf = new Dompdf(['isRemoteEnabled' => false]);
        $dompdf->loadHtml($html);
        $dompdf->render();
        $binary = $dompdf->output();

        if (! is_string($binary) || $binary === '') {
            throw ValidationException::withMessages(['pdf' => 'The invoice PDF could not be created.']);
        }

        $path = 'companies/'.$company->ulid.'/invoices/'.$invoice->ulid.'.pdf';
        Storage::disk($this->diskName())->put($path, $binary);
        $invoice->setAttribute('pdf_path', $path);
        $invoice->save();

        return $path;
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_cents: int}>  $lines
     */
    private function storeInvoice(Company $company, Customer $customer, array $lines, string $type, ?int $workOrderId, ?int $projectId): ServiceInvoice
    {
        return DB::transaction(function () use ($company, $customer, $lines, $type, $workOrderId, $projectId): ServiceInvoice {
            $totals = $this->price($company, $lines);
            $invoice = new ServiceInvoice;
            $invoice->setAttribute('number', $this->numbers->next($company->id, 'service_invoice', 'INV-'));
            $invoice->setAttribute('invoice_type', $type);
            $invoice->setAttribute('customer_id', $customer->id);
            $invoice->setAttribute('work_order_id', $workOrderId);
            $invoice->setAttribute('project_id', $projectId);
            $invoice->setAttribute('status', ServiceInvoiceStatus::Draft);
            $invoice->setAttribute('subtotal_cents', $totals['subtotal']);
            $invoice->setAttribute('tax_cents', $totals['tax']);
            $invoice->setAttribute('total_cents', $totals['total']);
            $invoice->setAttribute('amount_paid_cents', 0);
            $invoice->setAttribute('currency', $company->currency);
            $invoice->setAttribute('billing_name', $customer->company_name ?: $customer->name);
            $invoice->setAttribute('billing_line_1', $customer->billing_address_line_1);
            $invoice->setAttribute('billing_city', $customer->billing_city);
            $invoice->setAttribute('billing_region', $customer->billing_region);
            $invoice->setAttribute('billing_postal_code', $customer->billing_postal_code);
            $invoice->setAttribute('billing_country', $customer->billing_country);
            $invoice->save();

            $this->storeLines($invoice, $totals['lines']);

            $this->audit->log('service_invoices.created', 'Invoice '.$invoice->number.' was created.', $invoice);

            return $invoice;
        });
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_cents: int, milestone_id?: int}>  $lines
     * @return array{subtotal: int, tax: int, total: int, lines: list<array{description: string, quantity: string, unit_price_cents: int, line_total_cents: int, milestone_id?: int}>}
     */
    private function price(Company $company, array $lines): array
    {
        $bps = $this->settings->integer($company, 'work_orders.tax_rate_bps');
        $priced = [];
        $subtotal = 0;

        foreach ($lines as $line) {
            $total = Cents::line($line['unit_price_cents'], $line['quantity']);
            $subtotal += $total;
            $row = [
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price_cents' => $line['unit_price_cents'],
                'line_total_cents' => $total,
            ];

            if (isset($line['milestone_id'])) {
                $row['milestone_id'] = $line['milestone_id'];
            }

            $priced[] = $row;
        }

        $tax = Cents::tax($subtotal, $bps);

        return [
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => $subtotal + $tax,
            'lines' => $priced,
        ];
    }

    private function syncPaid(ServiceInvoice $invoice): void
    {
        $paid = (int) ServicePayment::query()
            ->where('service_invoice_id', $invoice->id)
            ->whereNull('reversed_at')
            ->sum('amount_cents');
        $invoice->setAttribute('amount_paid_cents', $paid);
        $invoice->setAttribute('status', $this->paidStatus($invoice));
        $invoice->save();
    }

    private function paidStatus(ServiceInvoice $invoice): ServiceInvoiceStatus
    {
        if ($invoice->amount_paid_cents <= 0) {
            return $invoice->issued_at === null ? ServiceInvoiceStatus::Draft : ServiceInvoiceStatus::Sent;
        }

        if ($invoice->amount_paid_cents < $invoice->total_cents) {
            return ServiceInvoiceStatus::PartiallyPaid;
        }

        return ServiceInvoiceStatus::Paid;
    }

    private function quoteDays(Quote $quote): int
    {
        if ($quote->valid_until === null) {
            return 30;
        }

        $days = (int) now()->startOfDay()->diffInDays($quote->valid_until, false);

        return max(1, $days);
    }

    /**
     * @param  list<array{description: string, quantity: string, unit_price_cents: int, line_total_cents: int, milestone_id?: int}>  $lines
     */
    private function storeLines(ServiceInvoice $invoice, array $lines): void
    {
        foreach ($lines as $index => $line) {
            $item = new ServiceInvoiceItem([
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price_cents' => $line['unit_price_cents'],
                'line_total_cents' => $line['line_total_cents'],
                'sort' => $index,
            ]);
            $item->setAttribute('service_invoice_id', $invoice->id);

            if (isset($line['milestone_id'])) {
                $item->setAttribute('milestone_id', $line['milestone_id']);
            }

            $item->save();
        }
    }

    private function logoDataUri(Company $company): ?string
    {
        $branding = CompanyBranding::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $company->id)
            ->first();
        $path = $branding?->logo_path;

        if (! is_string($path) || $path === '') {
            return null;
        }

        $disk = (string) config('unitledger.uploads.disk', 'public');
        $bytes = Storage::disk($disk)->get($path);

        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    public function diskName(): string
    {
        $name = config('unitledger.equipment_disk');

        if ($name === 'public' || ! is_string($name) || $name === '') {
            return 'local';
        }

        return $name;
    }
}
