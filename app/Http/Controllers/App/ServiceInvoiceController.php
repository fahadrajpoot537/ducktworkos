<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\WorkOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ServiceInvoiceGenerateRequest;
use App\Http\Requests\App\ServiceInvoicePaymentRequest;
use App\Http\Requests\App\ServiceInvoiceUpdateRequest;
use App\Http\Requests\App\ServiceInvoiceVoidRequest;
use App\Mail\ServiceInvoiceMail;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ServiceInvoice;
use App\Models\ServiceInvoiceItem;
use App\Models\ServicePayment;
use App\Models\WorkOrder;
use App\Services\Operations\CommercialDocuments;
use App\Services\Operations\CompanyNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            ->select(['id', 'ulid', 'number', 'status', 'customer_id', 'total_cents', 'amount_paid_cents', 'issued_at'])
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

        return Inertia::render('App/Invoices/Index', [
            'invoices' => $invoices->through(fn (ServiceInvoice $invoice): array => [
                'ulid' => $invoice->ulid,
                'number' => $invoice->number,
                'status' => $invoice->status->value,
                'customer' => $invoice->customer?->name,
                'total_cents' => $invoice->total_cents,
                'amount_paid_cents' => $invoice->amount_paid_cents,
                'issued_at' => $invoice->issued_at?->toDateString(),
            ]),
            'filters' => [
                'status' => $status,
                'customer' => $customer,
                'date_from' => $from,
                'date_to' => $to,
            ],
            'customers' => Customer::query()->orderBy('name')->get(['ulid', 'name']),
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
            'payments:id,service_invoice_id,amount_cents,method,reference,created_at',
        ]);

        return Inertia::render('App/Invoices/Show', [
            'invoice' => [
                'ulid' => $serviceInvoice->ulid,
                'number' => $serviceInvoice->number,
                'status' => $serviceInvoice->status->value,
                'customer' => $serviceInvoice->customer?->name,
                'subtotal_cents' => $serviceInvoice->subtotal_cents,
                'tax_cents' => $serviceInvoice->tax_cents,
                'total_cents' => $serviceInvoice->total_cents,
                'amount_paid_cents' => $serviceInvoice->amount_paid_cents,
                'currency' => $serviceInvoice->currency,
                'void_reason' => $serviceInvoice->void_reason,
                'issued_at' => $serviceInvoice->issued_at?->toIso8601String(),
                'items' => $serviceInvoice->items->map(fn (ServiceInvoiceItem $item): array => [
                    'description' => $item->description,
                    'quantity' => (string) $item->quantity,
                    'unit_price_cents' => $item->unit_price_cents,
                    'line_total_cents' => $item->line_total_cents,
                ])->values(),
                'payments' => $serviceInvoice->payments->map(fn (ServicePayment $payment): array => [
                    'amount_cents' => $payment->amount_cents,
                    'method' => $payment->method,
                    'reference' => $payment->reference,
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

        $invoice = $this->documents->sendInvoice($serviceInvoice);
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
            'invoice:'.$invoice->id.':sent',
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
        );

        return back()->with('success', 'Saved.');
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
}
