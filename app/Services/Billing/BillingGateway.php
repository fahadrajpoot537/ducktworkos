<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\User;

interface BillingGateway
{
    public function name(): string;

    public function recordPayment(BillingInvoice $invoice, int $amountCents, string $method, ?string $reference, ?User $actor): BillingPayment;
}
