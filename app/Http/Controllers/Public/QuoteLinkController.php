<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Enums\QuoteStatus;
use App\Http\Requests\Public\QuoteDecisionRequest;
use App\Models\Company;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Services\Operations\CommercialDocuments;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class QuoteLinkController
{
    public function __construct(private readonly CommercialDocuments $documents) {}

    public function show(string $token): Response
    {
        $quote = $this->documents->findByToken($token);
        $this->tenant($quote);

        if ($this->documents->quoteHasLapsed($quote)) {
            return Inertia::render('Public/Quote', [
                'token' => $token,
                'expired' => true,
                'quote' => $this->payload($quote),
            ]);
        }

        if ($quote->status !== QuoteStatus::Sent) {
            abort(404);
        }

        return Inertia::render('Public/Quote', [
            'token' => $token,
            'expired' => false,
            'quote' => $this->payload($quote),
        ]);
    }

    public function decide(QuoteDecisionRequest $request, string $token): Response
    {
        $quote = $this->documents->findByToken($token);
        $this->tenant($quote);

        if ($this->documents->quoteHasLapsed($quote)) {
            return Inertia::render('Public/Quote', [
                'token' => $token,
                'expired' => true,
                'quote' => $this->payload($quote),
            ]);
        }

        if ($quote->status !== QuoteStatus::Sent) {
            abort(404);
        }

        try {
            $this->documents->decideQuote(
                $quote,
                (string) $request->validated('decision'),
                (string) $request->validated('name'),
                (string) $request->ip(),
            );
        } catch (ValidationException $exception) {
            if (array_key_exists('quote', $exception->errors())) {
                abort(404);
            }

            throw $exception;
        }

        return Inertia::render('Public/QuoteThanks', [
            'decision' => (string) $request->validated('decision'),
        ]);
    }

    private function tenant(Quote $quote): void
    {
        $companyId = $quote->getAttribute('company_id');

        if (is_numeric($companyId)) {
            app(TenantContext::class)->set((int) $companyId);
        }
    }

    /**
     * @return array{number: string, company: string, total_cents: int, currency: string, valid_until: string|null, items: array<int, array{description: string, quantity: string, line_total_cents: int}>}
     */
    private function payload(Quote $quote): array
    {
        $company = Company::query()->find($quote->getAttribute('company_id'));
        $items = QuoteItem::query()->where('quote_id', $quote->id)->orderBy('sort')->get();

        return [
            'number' => $quote->number,
            'company' => $company instanceof Company ? $company->name : '',
            'total_cents' => $quote->total_cents,
            'currency' => $quote->currency,
            'valid_until' => $quote->valid_until?->toDateString(),
            'items' => $items->map(fn (QuoteItem $item): array => [
                'description' => $item->description,
                'quantity' => (string) $item->quantity,
                'line_total_cents' => $item->line_total_cents,
            ])->all(),
        ];
    }
}
