<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\BillingInvoice;
use App\Models\BillingPayment;
use App\Models\User;
use RuntimeException;

final class NullGateway implements BillingGateway
{
    public function name(): string
    {
        return 'none';
    }

    public function recordPayment(BillingInvoice $invoice, int $amountCents, string $method, ?string $reference, ?User $actor): BillingPayment
    {
        throw new RuntimeException('No billing provider is configured.');
    }
}
