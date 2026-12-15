<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ServiceInvoice;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class ServiceInvoicePolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'service-invoices.view');
    }

    public function view(User $user, ServiceInvoice $invoice): bool
    {
        return $this->allows($user, 'service-invoices.view', $invoice);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'service-invoices.create');
    }

    public function update(User $user, ServiceInvoice $invoice): bool
    {
        return $this->allows($user, 'service-invoices.create', $invoice);
    }

    public function send(User $user, ServiceInvoice $invoice): bool
    {
        return $this->allows($user, 'service-invoices.send', $invoice);
    }

    public function pay(User $user, ServiceInvoice $invoice): bool
    {
        return $this->allows($user, 'service-invoices.record-payment', $invoice);
    }

    public function void(User $user, ServiceInvoice $invoice): bool
    {
        return $this->allows($user, 'service-invoices.void', $invoice);
    }
}
