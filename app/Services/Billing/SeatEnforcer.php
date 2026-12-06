<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
use App\Enums\TechnicianStatus;
use App\Models\SeatSnapshot;
use App\Models\Subscription;
use App\Models\Technician;
use Illuminate\Validation\ValidationException;

final class SeatEnforcer
{
    public function __construct(private readonly SeatCalculator $seats) {}

    public function assertCanActivate(Subscription $subscription, int $activeCount): void
    {
        if (in_array($subscription->status, [SubscriptionStatus::Suspended, SubscriptionStatus::Canceled], true)) {
            throw ValidationException::withMessages([
                'status' => 'This workspace cannot add technicians while the subscription is '.$subscription->status->value.'.',
            ]);
        }

        $cap = $subscription->seatCap();

        if ($cap !== null && $activeCount >= $cap) {
            throw ValidationException::withMessages([
                'status' => 'Seat limit reached. Upgrade the plan to add another technician.',
            ]);
        }
    }

    public function snapshot(Subscription $subscription, int $activeSeats, string $kind): void
    {
        $quote = $this->seats->quote($subscription, $activeSeats);

        $row = new SeatSnapshot([
            'captured_on' => now()->toDateString(),
            'kind' => $kind,
            'active_seats' => $quote['active'],
            'billable_seats' => $quote['billable'],
        ]);
        $row->company_id = $subscription->company_id;
        $row->save();
    }

    public function lockedActiveCount(): int
    {
        return Technician::query()
            ->where('status', TechnicianStatus::Active)
            ->lockForUpdate()
            ->count();
    }
}
