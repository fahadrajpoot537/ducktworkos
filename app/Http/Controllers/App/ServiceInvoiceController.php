<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\ServiceInvoiceStatus;
use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ServiceInvoiceGenerateRequest;
use App\Http\Requests\App\ServiceInvoicePaymentRequest;
use App\Http\Requests\App\ServiceInvoiceReversalRequest;
use App\Http\Requests\App\ServiceInvoiceUpdateRequest;
use App\Http\Requests\App\ServiceInvoiceVoidRequest;
use App\Mail\ServiceInvoiceMail;
use App\Models\Company;
use App\Models\CompanyNotification;
use App\Models\Customer;
use App\Models\ServiceInvoice;
use App\Models\ServiceInvoiceItem;
use App\Models\ServicePayment;
use App\Models\WorkOrder;
use App\Services\Operations\CommercialDocuments;
use App\Services\Operations\CompanyNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ServiceInvoiceController extends Controller
{
    public function __construct(
        private readonly CommercialDocuments $documents,
        private readonly CompanyNotifier $notifier,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ServiceInvoice::class);
        $status = $request->string('status')->toString();
        $customer = $request->string('customer')->toString();
        $from = $request->string('date_from')->toString();
        $to = $request->string('date_to')->toString();

        $invoices = ServiceInvoice::query()
            ->select(['id', 'ulid', 'number', 'status', 'customer_id', 'total_cents', 'amount_paid_cents', 'issued_at', 'due_at'])
            ->with(['customer:id,name'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($customer !== '', function ($query) use ($customer): void {
                $customerId = Customer::query()->where('ulid', $customer)->value('id');
                $query->where('customer_id', is_numeric($customerId) ? (int) $customerId : 0);
            })
            ->when($from !== '', fn ($query) => $query->whereDate('issued_at', '>=', $from))
            ->when($to !== '', fn ($query) => $query->whereDate('issued_at', '<=', $to))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $customers = Customer::query()->orderBy('name')->get(['id', 'ulid', 'name']);

        return Inertia::render('App/Invoices/Index', [
            'invoices' => $invoices->through(fn (ServiceInvoice $invoice): array => [
                'ulid' => $invoice->ulid,
                'number' => $invoice->number,
                'status' => $invoice->status->value,
                'customer' => $invoice->customer?->name,
                'total_cents' => $invoice->total_cents,
                'amount_paid_cents' => $invoice->amount_paid_cents,
                'balance_cents' => $invoice->total_cents - $invoice->amount_paid_cents,
                'issued_at' => $invoice->issued_at?->toDateString(),
                'due_at' => $invoice->due_at?->toDateString(),
                'overdue' => $this->isOverdue($invoice),
            ]),
            'summary' => $this->summary($customers),
            'filters' => [
                'status' => $status,
                'customer' => $customer,
                'date_from' => $from,
                'date_to' => $to,
            ],
            'customers' => $customers->map(fn (Customer $customer): array => [
                'ulid' => $customer->ulid,
                'name' => $customer->name,
            ])->values(),
            'work_orders' => $request->user()?->can('create', ServiceInvoice::class)
                ? WorkOrder::query()->where('status', WorkOrderStatus::Completed)->orderByDesc('id')->limit(50)->get(['ulid', 'number', 'title'])
                : [],
            'statuses' => ['draft', 'sent', 'partially_paid', 'paid', 'void'],
        ]);
    }

    public function store(ServiceInvoiceGenerateRequest $request): RedirectResponse
    {
        $order = WorkOrder::query()->where('ulid', $request->validated('work_order_ulid'))->firstOrFail();
        $invoice = $this->documents->invoiceWorkOrder($order);

        return redirect()->route('app.invoices.show', $invoice)->with('success', 'Saved.');
    }

    public function show(ServiceInvoice $serviceInvoice): Response
    {
        $this->authorize('view', $serviceInvoice);
        $serviceInvoice->load([
            'customer:id,name,billing_email,email',
            'items:id,service_invoice_id,description,quantity,unit_price_cents,line_total_cents,sort',
            'payments:id,ulid,service_invoice_id,amount_cents,method,reference,reversed_at,created_at',
        ]);

        $orderId = $serviceInvoice->getAttribute('work_order_id');
        $order = is_numeric($orderId) ? WorkOrder::query()->find((int) $orderId) : null;

        return Inertia::render('App/Invoices/Show', [
            'invoice' => [
                'ulid' => $serviceInvoice->ulid,
                'number' => $serviceInvoice->number,
                'status' => $serviceInvoice->status->value,
                'customer' => $serviceInvoice->customer?->name,
                'customer_email' => $this->text($serviceInvoice->customer?->getAttribute('billing_email'))
                    ?? $this->text($serviceInvoice->customer?->getAttribute('email')),
                'billing' => $this->billingLines($serviceInvoice),
                'work_order' => $order instanceof WorkOrder ? [
                    'ulid' => $order->ulid,
                    'number' => $order->number,
                    'title' => $order->title,
                ] : null,
                'subtotal_cents' => $serviceInvoice->subtotal_cents,
                'tax_cents' => $serviceInvoice->tax_cents,
                'total_cents' => $serviceInvoice->total_cents,
                'amount_paid_cents' => $serviceInvoice->amount_paid_cents,
                'balance_cents' => $serviceInvoice->total_cents - $serviceInvoice->amount_paid_cents,
                'currency' => $serviceInvoice->currency,
                'void_reason' => $serviceInvoice->void_reason,
                'issued_at' => $serviceInvoice->issued_at?->toDateString(),
                'due_at' => $serviceInvoice->due_at?->toDateString(),
                'overdue' => $this->isOverdue($serviceInvoice),
                'items' => $serviceInvoice->items->map(fn (ServiceInvoiceItem $item): array => [
                    'description' => $item->description,
                    'quantity' => (string) $item->quantity,
                    'unit_price_cents' => $item->unit_price_cents,
                    'line_total_cents' => $item->line_total_cents,
                ])->values(),
                'payments' => $serviceInvoice->payments->map(fn (ServicePayment $payment): array => [
                    'ulid' => $payment->ulid,
                    'amount_cents' => $payment->amount_cents,
                    'method' => $payment->method,
                    'reference' => $payment->reference,
                    'reversed' => $payment->reversed_at !== null,
                ])->values(),
            ],
        ]);
    }

    public function update(ServiceInvoiceUpdateRequest $request, ServiceInvoice $serviceInvoice): RedirectResponse
    {
        /** @var list<array{description: string, quantity: string, unit_price_cents: int}> $lines */
        $lines = $request->validated('lines');
        $this->documents->updateDraft($serviceInvoice, $lines);

        return back()->with('success', 'Saved.');
    }

    public function send(Request $request, ServiceInvoice $serviceInvoice): RedirectResponse
    {
        $this->authorize('send', $serviceInvoice);
        $customerId = $serviceInvoice->getAttribute('customer_id');
        $customer = is_numeric($customerId) ? Customer::query()->find((int) $customerId) : null;
        $billing = $customer?->getAttribute('billing_email');
        $fallback = $customer?->getAttribute('email');
        $email = is_string($billing) && $billing !== '' ? $billing : $fallback;

        if (! is_string($email) || $email === '') {
            throw ValidationException::withMessages(['invoice' => 'This customer has no billing email.']);
        }

        $uuid = $request->string('client_uuid')->toString();
        $key = 'invoice:'.$serviceInvoice->id.':sent'.($uuid !== '' ? ':'.$uuid : '');

        if ($serviceInvoice->status === ServiceInvoiceStatus::Draft) {
            $invoice = $this->documents->sendInvoice($serviceInvoice);
        } elseif (in_array($serviceInvoice->status, [ServiceInvoiceStatus::Sent, ServiceInvoiceStatus::PartiallyPaid, ServiceInvoiceStatus::Paid], true)) {
            if (CompanyNotification::query()->where('event_key', $key)->exists()) {
                return back()->with('success', 'Saved.');
            }

            $invoice = $this->documents->resendInvoice($serviceInvoice);
        } else {
            throw ValidationException::withMessages(['invoice' => 'This invoice cannot be sent. Nothing was saved.']);
        }

        $path = $invoice->pdf_path;

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages(['invoice' => 'The invoice PDF could not be prepared.']);
        }

        $companyId = $invoice->getAttribute('company_id');
        $company = is_numeric($companyId) ? Company::query()->find((int) $companyId) : null;

        if (! $company instanceof Company) {
            throw ValidationException::withMessages(['invoice' => 'This invoice cannot be sent.']);
        }

        $this->notifier->send(
            $company,
            $key,
            'invoice_sent',
            $email,
            new ServiceInvoiceMail(
                'Invoice '.$invoice->number,
                'Invoice '.$invoice->number,
                'Your invoice is attached.',
                $this->documents->diskName(),
                $path,
                $invoice->number.'.pdf',
            ),
            true,
        );

        $notice = CompanyNotification::query()->where('event_key', $key)->value('status');
        $message = match ($notice) {
            'failed' => 'Email could not be sent. Download the PDF from this page.',
            null, 'skipped' => 'Email is turned off in Job settings. Download the PDF from this page.',
            default => 'Invoice sent to '.$email.'.',
        };

        return back()->with('success', $message);
    }

    public function pay(ServiceInvoicePaymentRequest $request, ServiceInvoice $serviceInvoice): RedirectResponse
    {
        $actor = $request->user();

        if ($actor === null) {
            abort(403);
        }

        $this->documents->recordPayment(
            $serviceInvoice,
            (int) $request->validated('amount_cents'),
            (string) $request->validated('method'),
            $request->validated('reference'),
            $actor,
        );

        return back()->with('success', 'Saved.');
    }

    public function void(ServiceInvoiceVoidRequest $request, ServiceInvoice $serviceInvoice): RedirectResponse
    {
        $this->documents->voidInvoice($serviceInvoice, (string) $request->validated('reason'));

        return back()->with('success', 'Saved.');
    }

    public function discard(Request $request, ServiceInvoice $serviceInvoice): RedirectResponse
    {
        $this->authorize('update', $serviceInvoice);
        $this->documents->discardDraft($serviceInvoice);

        return to_route('app.invoices.index')->with('success', 'Draft discarded.');
    }

    public function duplicate(Request $request, ServiceInvoice $serviceInvoice): RedirectResponse
    {
        $this->authorize('create', ServiceInvoice::class);
        $copy = $this->documents->duplicateInvoice($serviceInvoice);

        return to_route('app.invoices.show', $copy)->with('success', 'Draft created.');
    }

    public function reverse(ServiceInvoiceReversalRequest $request, ServiceInvoice $serviceInvoice, string $payment): RedirectResponse
    {
        $actor = $request->user();

        if ($actor === null) {
            abort(403);
        }

        $row = ServicePayment::query()
            ->where('ulid', $payment)
            ->where('service_invoice_id', $serviceInvoice->id)
            ->firstOrFail();
        $this->documents->reversePayment($serviceInvoice, $row, (string) $request->validated('reason'), $actor);

        return back()->with('success', 'Saved.');
    }

    public function download(Request $request, ServiceInvoice $serviceInvoice): StreamedResponse
    {
        $this->authorize('view', $serviceInvoice);
        $path = $this->documents->pdf($serviceInvoice);
        $disk = $this->documents->diskName();

        return Storage::disk($disk)->download($path, $serviceInvoice->number.'.pdf', [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function isOverdue(ServiceInvoice $invoice): bool
    {
        if (! in_array($invoice->status, [ServiceInvoiceStatus::Sent, ServiceInvoiceStatus::PartiallyPaid], true)) {
            return false;
        }

        return $invoice->due_at !== null && $invoice->due_at->toDateString() < now()->toDateString();
    }

    /**
     * @param  Collection<int, Customer>  $customers
     * @return array{outstanding_cents: int, overdue_cents: int, paid_month_cents: int, average_days: int|null, drafts: int, counts: array<string, int>, customers: list<array{name: string, open_count: int, balance_cents: int, overdue_cents: int}>}
     */
    private function summary(Collection $customers): array
    {
        $today = now()->toDateString();
        $totals = ServiceInvoice::query()->selectRaw(
            "COALESCE(SUM(CASE WHEN status IN ('sent', 'partially_paid') THEN total_cents - amount_paid_cents ELSE 0 END), 0) as outstanding_cents,
            COALESCE(SUM(CASE WHEN status IN ('sent', 'partially_paid') AND due_at IS NOT NULL AND due_at < ? THEN total_cents - amount_paid_cents ELSE 0 END), 0) as overdue_cents,
            COALESCE(SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END), 0) as drafts,
            COUNT(*) as all_count,
            COALESCE(SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END), 0) as draft_count,
            COALESCE(SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END), 0) as sent_count,
            COALESCE(SUM(CASE WHEN status = 'partially_paid' THEN 1 ELSE 0 END), 0) as partial_count,
            COALESCE(SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END), 0) as paid_count,
            COALESCE(SUM(CASE WHEN status = 'void' THEN 1 ELSE 0 END), 0) as void_count",
            [$today],
        )->first();

        $start = now()->startOfMonth()->toDateTimeString();
        $diff = DB::connection()->getDriverName() === 'sqlite'
            ? 'julianday(service_payments.created_at) - julianday(service_invoices.issued_at)'
            : 'DATEDIFF(service_payments.created_at, service_invoices.issued_at)';
        $payments = ServicePayment::query()
            ->join('service_invoices', function ($join): void {
                $join->on('service_invoices.id', '=', 'service_payments.service_invoice_id')
                    ->on('service_invoices.company_id', '=', 'service_payments.company_id');
            })
            ->whereNull('service_invoices.deleted_at')
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN service_payments.created_at >= ? THEN service_payments.amount_cents ELSE 0 END), 0) as paid_month_cents,
                AVG(CASE WHEN service_invoices.issued_at IS NOT NULL THEN {$diff} END) as average_days",
                [$start],
            )
            ->first();

        $names = $customers->mapWithKeys(fn (Customer $customer): array => [(int) $customer->getAttribute('id') => $customer->name]);
        $open = ServiceInvoice::query()
            ->whereIn('status', [ServiceInvoiceStatus::Sent, ServiceInvoiceStatus::PartiallyPaid])
            ->selectRaw(
                'customer_id, COUNT(*) as open_count, COALESCE(SUM(total_cents - amount_paid_cents), 0) as balance_cents, COALESCE(SUM(CASE WHEN due_at IS NOT NULL AND due_at < ? THEN total_cents - amount_paid_cents ELSE 0 END), 0) as overdue_cents',
                [$today],
            )
            ->groupBy('customer_id')
            ->orderByDesc('balance_cents')
            ->limit(6)
            ->get();

        $days = $payments?->getAttribute('average_days');

        return [
            'outstanding_cents' => (int) ($totals?->getAttribute('outstanding_cents') ?? 0),
            'overdue_cents' => (int) ($totals?->getAttribute('overdue_cents') ?? 0),
            'paid_month_cents' => (int) ($payments?->getAttribute('paid_month_cents') ?? 0),
            'average_days' => is_numeric($days) ? (int) round((float) $days) : null,
            'drafts' => (int) ($totals?->getAttribute('drafts') ?? 0),
            'counts' => [
                'all' => (int) ($totals?->getAttribute('all_count') ?? 0),
                'draft' => (int) ($totals?->getAttribute('draft_count') ?? 0),
                'sent' => (int) ($totals?->getAttribute('sent_count') ?? 0),
                'partially_paid' => (int) ($totals?->getAttribute('partial_count') ?? 0),
                'paid' => (int) ($totals?->getAttribute('paid_count') ?? 0),
                'void' => (int) ($totals?->getAttribute('void_count') ?? 0),
            ],
            'customers' => array_values($open->map(function (ServiceInvoice $invoice) use ($names): array {
                $customerId = $invoice->getAttribute('customer_id');

                return [
                    'name' => is_numeric($customerId) ? (string) ($names[(int) $customerId] ?? 'Customer') : 'Customer',
                    'open_count' => (int) $invoice->getAttribute('open_count'),
                    'balance_cents' => (int) $invoice->getAttribute('balance_cents'),
                    'overdue_cents' => (int) $invoice->getAttribute('overdue_cents'),
                ];
            })->all()),
        ];
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return list<string>
     */
    private function billingLines(ServiceInvoice $invoice): array
    {
        $name = $this->text($invoice->getAttribute('billing_name'));
        $customer = $invoice->customer?->name;

        return array_values(array_filter([
            $name !== null && $name !== $customer ? $name : null,
            $this->text($invoice->getAttribute('billing_line_1')),
            $this->place($invoice),
        ]));
    }

    private function place(ServiceInvoice $invoice): ?string
    {
        $parts = array_values(array_filter([
            $this->text($invoice->getAttribute('billing_city')),
            $this->text($invoice->getAttribute('billing_region')),
            $this->text($invoice->getAttribute('billing_postal_code')),
        ]));

        return $parts === [] ? null : implode(', ', $parts);
    }
}
