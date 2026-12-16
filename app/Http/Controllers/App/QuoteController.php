<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\QuoteStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\QuoteConvertRequest;
use App\Http\Requests\App\QuoteSendRequest;
use App\Http\Requests\App\QuoteStoreRequest;
use App\Http\Requests\App\QuoteUpdateRequest;
use App\Mail\QuoteMail;
use App\Models\Company;
use App\Models\CompanyNotification;
use App\Models\Customer;
use App\Models\Equipment;
use App\Models\Location;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\WorkOrder;
use App\Models\WorkOrderLaborEntry;
use App\Models\WorkOrderMaterialEntry;
use App\Models\WorkOrderPriority;
use App\Models\WorkOrderType;
use App\Services\Operations\CommercialDocuments;
use App\Services\Operations\CompanyNotifier;
use App\Services\Operations\WorkOrderFactory;
use App\Support\Billing\Cents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class QuoteController extends Controller
{
    public function __construct(
        private readonly CommercialDocuments $documents,
        private readonly WorkOrderFactory $orders,
        private readonly CompanyNotifier $notifier,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Quote::class);
        $status = $request->string('status')->toString();
        $customer = $request->string('customer')->toString();

        $today = now()->toDateString();
        $quotes = Quote::query()
            ->select(['id', 'ulid', 'number', 'status', 'customer_id', 'total_cents', 'valid_until', 'public_token_expires_at'])
            ->with(['customer:id,name'])
            ->when($status === 'expired', function ($query) use ($today): void {
                $query->where(function ($query) use ($today): void {
                    $query->where('status', QuoteStatus::Expired->value)
                        ->orWhere(function ($query) use ($today): void {
                            $query->where('status', QuoteStatus::Sent->value)
                                ->whereNotNull('valid_until')
                                ->whereDate('valid_until', '<', $today);
                        });
                });
            })
            ->when($status === 'sent', function ($query) use ($today): void {
                $query->where('status', QuoteStatus::Sent->value)
                    ->where(function ($query) use ($today): void {
                        $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', $today);
                    });
            })
            ->when($status !== '' && ! in_array($status, ['expired', 'sent'], true), fn ($query) => $query->where('status', $status))
            ->when($customer !== '', function ($query) use ($customer): void {
                $customerId = Customer::query()->where('ulid', $customer)->value('id');
                $query->where('customer_id', is_numeric($customerId) ? (int) $customerId : 0);
            })
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('App/Quotes/Index', [
            'quotes' => $quotes->through(fn (Quote $quote): array => [
                'ulid' => $quote->ulid,
                'number' => $quote->number,
                'status' => $this->documents->displayedQuoteStatus($quote),
                'customer' => $quote->customer?->name,
                'total_cents' => $quote->total_cents,
                'valid_until' => $quote->valid_until?->toDateString(),
            ]),
            'filters' => ['status' => $status, 'customer' => $customer],
            'customers' => Customer::query()->orderBy('name')->get(['ulid', 'name']),
            'statuses' => ['draft', 'sent', 'accepted', 'declined', 'expired'],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Quote::class);

        $customers = Customer::query()->orderBy('name')->get(['id', 'ulid', 'name']);
        $customerUlids = $customers->mapWithKeys(fn (Customer $customer): array => [$customer->id => $customer->ulid]);

        return Inertia::render('App/Quotes/Form', [
            'customers' => $customers->map(fn (Customer $customer): array => [
                'ulid' => $customer->ulid,
                'name' => $customer->name,
            ])->values(),
            'locations' => Location::query()->orderBy('name')->get(['ulid', 'name', 'customer_id'])->map(function (Location $location) use ($customerUlids): array {
                $customerUlid = $customerUlids->get($location->customer_id);

                return [
                    'ulid' => $location->ulid,
                    'name' => $location->name,
                    'customer_ulid' => is_string($customerUlid) ? $customerUlid : '',
                ];
            })->values(),
            'work_orders' => WorkOrder::query()->orderByDesc('id')->limit(50)->get(['ulid', 'number', 'title']),
        ]);
    }

    public function store(QuoteStoreRequest $request): RedirectResponse
    {
        $mode = (string) $request->validated('mode');
        $validUntil = $request->validated('valid_until');
        $until = is_string($validUntil) ? $validUntil : null;

        if ($mode === 'standalone') {
            $customer = Customer::query()->where('ulid', $request->validated('customer_ulid'))->firstOrFail();
            $locationId = null;
            $locationUlid = $request->validated('location_ulid');

            if (is_string($locationUlid) && $locationUlid !== '') {
                $location = Location::query()->where('ulid', $locationUlid)->firstOrFail();

                if ((int) $location->customer_id !== (int) $customer->id) {
                    throw ValidationException::withMessages(['location_ulid' => 'That location does not belong to this customer.']);
                }

                $locationId = $location->id;
            }

            /** @var list<array{description: string, quantity: string, unit_price_cents: int}> $lines */
            $lines = $request->validated('lines');
            $quote = $this->documents->createStandaloneQuote($customer, $locationId, $lines, $until);
        } else {
            $order = WorkOrder::query()->where('ulid', $request->validated('work_order_ulid'))->firstOrFail();
            $price = $request->validated('unit_price_cents');
            $quote = $this->documents->createQuote($order, $this->linesFor($order, $mode, is_numeric($price) ? (int) $price : 0), $until);
        }

        return redirect()->route('app.quotes.show', $quote)->with('success', 'Saved.');
    }

    public function show(Quote $quote): Response
    {
        $this->authorize('view', $quote);
        $quote->load([
            'customer:id,name,email,billing_email',
            'items:id,quote_id,description,quantity,unit_price_cents,line_total_cents,sort',
        ]);
        $billing = $quote->customer?->getAttribute('billing_email');
        $fallback = $quote->customer?->getAttribute('email');
        $recipient = is_string($billing) && $billing !== '' ? $billing : (is_string($fallback) && $fallback !== '' ? $fallback : null);

        return Inertia::render('App/Quotes/Show', [
            'quote' => [
                'ulid' => $quote->ulid,
                'number' => $quote->number,
                'status' => $this->documents->displayedQuoteStatus($quote),
                'customer' => $quote->customer?->name,
                'recipient' => $recipient,
                'subtotal_cents' => $quote->subtotal_cents,
                'tax_cents' => $quote->tax_cents,
                'total_cents' => $quote->total_cents,
                'currency' => $quote->currency,
                'valid_until' => $quote->valid_until?->toDateString(),
                'accepted_by_name' => $quote->accepted_by_name,
                'has_location' => is_numeric($quote->getAttribute('location_id')),
                'items' => $quote->items->map(fn (QuoteItem $item): array => [
                    'description' => $item->description,
                    'quantity' => (string) $item->quantity,
                    'unit_price_cents' => $item->unit_price_cents,
                    'line_total_cents' => $item->line_total_cents,
                ])->values(),
            ],
            'types' => WorkOrderType::query()->where('is_active', true)->orderBy('name')->get(['ulid', 'name']),
            'priorities' => WorkOrderPriority::query()->where('is_active', true)->orderBy('rank')->get(['ulid', 'name']),
            'locations' => Customer::query()->whereKey($quote->getAttribute('customer_id'))->first()
                ? Location::query()->where('customer_id', $quote->getAttribute('customer_id'))->orderBy('name')->get(['ulid', 'name'])
                : [],
        ]);
    }

    public function update(QuoteUpdateRequest $request, Quote $quote): RedirectResponse
    {
        /** @var list<array{description: string, quantity: string, unit_price_cents: int}> $lines */
        $lines = $request->validated('lines');
        $validUntil = $request->validated('valid_until');
        $this->documents->updateDraftQuote($quote, $lines, is_string($validUntil) ? $validUntil : null);

        return back()->with('success', 'Saved.');
    }

    public function send(QuoteSendRequest $request, Quote $quote): RedirectResponse
    {
        $this->authorize('send', $quote);
        $customerId = $quote->getAttribute('customer_id');
        $customer = is_numeric($customerId) ? Customer::query()->find((int) $customerId) : null;
        $billing = $customer?->getAttribute('billing_email');
        $fallback = $customer?->getAttribute('email');
        $email = is_string($billing) && $billing !== '' ? $billing : $fallback;

        if (! is_string($email) || $email === '') {
            throw ValidationException::withMessages(['quote' => 'This customer has no billing email.']);
        }

        $companyId = $quote->getAttribute('company_id');
        $company = is_numeric($companyId) ? Company::query()->find((int) $companyId) : null;

        if (! $company instanceof Company) {
            throw ValidationException::withMessages(['quote' => 'This quote cannot be sent.']);
        }

        $eventKey = 'quote:'.$quote->id.':sent:'.$request->string('client_uuid')->toString();
        $link = null;
        $status = 'duplicate';

        DB::transaction(function () use ($quote, $company, $email, $eventKey, &$link, &$status): void {
            Quote::query()->whereKey($quote->id)->lockForUpdate()->first();

            if (CompanyNotification::query()->where('event_key', $eventKey)->exists()) {
                return;
            }

            $sent = $this->documents->sendQuote($quote);
            $link = url('/quote/'.$sent['token']);
            $this->notifier->remember(
                $company,
                $eventKey,
                'quote_sent',
                $email,
                new QuoteMail('Quote '.$sent['quote']->number, 'Quote '.$sent['quote']->number, 'Review and respond to this quote: '.$link),
                true,
                true,
            );
            $notice = CompanyNotification::query()->where('event_key', $eventKey)->value('status');
            $status = is_string($notice) ? $notice : 'queued';
        });

        $message = match ($status) {
            'skipped' => 'Email is turned off in Job settings. Give the customer this link.',
            'failed' => 'Email could not be sent. Give the customer this link.',
            'duplicate' => 'This send was already recorded.',
            default => 'Quote sent to '.$email.'.',
        };
        $redirect = back()->with('success', $message);

        return is_string($link) ? $redirect->with('quote_url', $link) : $redirect;
    }

    public function duplicate(Request $request, Quote $quote): RedirectResponse
    {
        $this->authorize('create', Quote::class);
        $copy = $this->documents->duplicateQuote($quote);

        return to_route('app.quotes.show', $copy)->with('success', 'Draft created.');
    }

    public function convert(QuoteConvertRequest $request, Quote $quote): RedirectResponse
    {
        if ($quote->status !== QuoteStatus::Accepted) {
            throw ValidationException::withMessages(['quote' => 'Accept the quote before creating a job.']);
        }

        $customer = Customer::query()->find($quote->getAttribute('customer_id'));
        $companyId = $quote->getAttribute('company_id');
        $company = is_numeric($companyId) ? Company::query()->find((int) $companyId) : null;
        $actor = $request->user();

        if (! $customer instanceof Customer || $company === null || $actor === null) {
            throw ValidationException::withMessages(['quote' => 'This quote cannot become a job.']);
        }

        $location = $this->locationFor($quote, $request->validated('location_ulid'), $customer);
        $type = WorkOrderType::query()->where('ulid', $request->validated('type_ulid'))->firstOrFail();
        $priority = WorkOrderPriority::query()->where('ulid', $request->validated('priority_ulid'))->firstOrFail();
        $order = $this->orders->create(
            $company,
            $customer,
            $location,
            null,
            [],
            $type,
            $priority,
            'Quote '.$quote->number,
            null,
            null,
            null,
            $actor,
            'quote',
            'quote',
            $quote->id,
        );

        return redirect()->route('app.work-orders.show', $order)->with('success', 'Saved.');
    }

    private function locationFor(Quote $quote, mixed $locationUlid, Customer $customer): Location
    {
        $locationId = $quote->getAttribute('location_id');

        if (is_numeric($locationId)) {
            $location = Location::query()->find((int) $locationId);

            if ($location instanceof Location && (int) $location->customer_id === (int) $customer->id) {
                return $location;
            }
        }

        if (! is_string($locationUlid) || $locationUlid === '') {
            throw ValidationException::withMessages(['location_ulid' => 'Choose a location for this job.']);
        }

        $location = Location::query()->where('ulid', $locationUlid)->first();

        if (! $location instanceof Location || (int) $location->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages(['location_ulid' => 'That location does not belong to this customer.']);
        }

        return $location;
    }

    private function replacementDescription(Equipment $unit): string
    {
        $parts = [];

        foreach ([$unit->getAttribute('unit_tag'), $unit->manufacturer, $unit->model] as $part) {
            if (is_string($part) && $part !== '') {
                $parts[] = $part;
            }
        }

        $tonnage = $unit->tonnage;

        if (is_string($tonnage) && $tonnage !== '') {
            $parts[] = $tonnage.' ton';
        }

        return $parts === [] ? 'Replacement unit' : implode(' ', $parts);
    }

    /**
     * @return list<array{description: string, quantity: string, unit_price_cents: int}>
     */
    private function linesFor(WorkOrder $order, string $mode, int $price = 0): array
    {
        if ($mode === 'replacement') {
            $unit = $order->equipment;

            if (! $unit instanceof Equipment) {
                $unit = $order->units()->first();
            }

            if (! $unit instanceof Equipment) {
                throw ValidationException::withMessages(['work_order_ulid' => 'Add the unit to this job before quoting a replacement.']);
            }

            return [[
                'description' => $this->replacementDescription($unit),
                'quantity' => '1',
                'unit_price_cents' => $price,
            ]];
        }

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
            $lines[] = [
                'description' => $order->title,
                'quantity' => '1',
                'unit_price_cents' => 0,
            ];
        }

        return $lines;
    }
}
