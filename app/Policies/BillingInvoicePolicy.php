<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BillingInvoice;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class BillingInvoicePolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'subscription.view') || $this->allows($user, 'subscription.manage-billing');
    }

    public function view(User $user, BillingInvoice $invoice): bool
    {
        return $this->allows($user, 'subscription.view', $invoice) || $this->allows($user, 'subscription.manage-billing', $invoice);
    }
}
