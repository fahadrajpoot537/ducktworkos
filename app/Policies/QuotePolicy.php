<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Quote;
use App\Models\User;
use App\Policies\Concerns\ChecksCompanyPermission;

final class QuotePolicy
{
    use ChecksCompanyPermission;

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'quotes.view');
    }

    public function view(User $user, Quote $quote): bool
    {
        return $this->allows($user, 'quotes.view', $quote);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'quotes.create');
    }

    public function update(User $user, Quote $quote): bool
    {
        return $this->allows($user, 'quotes.manage', $quote);
    }

    public function send(User $user, Quote $quote): bool
    {
        return $this->allows($user, 'quotes.send', $quote);
    }

    public function convert(User $user, Quote $quote): bool
    {
        return $this->allows($user, 'work-orders.create', $quote);
    }
}
