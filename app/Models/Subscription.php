<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property SubscriptionStatus $status
 * @property BillingInterval $interval
 * @property int $company_id
 * @property int $plan_id
 * @property int $price_per_seat_cents_snapshot
 * @property int $min_seats_snapshot
 * @property int|null $max_seats_snapshot
 * @property int|null $seat_limit
 * @property string $ulid
 * @property string $currency
 * @property string|null $provider
 * @property string|null $provider_customer_id
 * @property string|null $provider_subscription_id
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $current_period_start
 * @property Carbon|null $current_period_end
 * @property Carbon|null $grace_ends_at
 * @property Carbon|null $canceled_at
 */
class Subscription extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'plan_id',
        'status',
        'price_per_seat_cents_snapshot',
        'currency',
        'interval',
        'min_seats_snapshot',
        'max_seats_snapshot',
        'seat_limit',
        'trial_ends_at',
        'current_period_start',
        'current_period_end',
        'grace_ends_at',
        'canceled_at',
        'provider',
        'provider_customer_id',
        'provider_subscription_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'interval' => BillingInterval::class,
            'price_per_seat_cents_snapshot' => 'integer',
            'min_seats_snapshot' => 'integer',
            'max_seats_snapshot' => 'integer',
            'seat_limit' => 'integer',
            'trial_ends_at' => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'grace_ends_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return HasMany<SubscriptionEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class);
    }

    public function seatCap(): ?int
    {
        return $this->seat_limit ?? $this->max_seats_snapshot;
    }
}
