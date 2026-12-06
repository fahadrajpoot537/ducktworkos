<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingInterval;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * @property BillingInterval $billing_interval
 * @property int $price_per_seat_cents
 * @property int $min_seats
 * @property int|null $max_seats
 * @property int $trial_days
 * @property int $grace_days
 * @property bool $is_active
 * @property bool $is_public
 * @property int $sort_order
 * @property array<int, string> $features
 * @property string $ulid
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string $currency
 * @property Carbon|null $deleted_at
 */
class Plan extends Model
{
    use HasPublicUlid, SoftDeletes;

    protected static function booted(): void
    {
        static::forceDeleting(function (): void {
            throw new RuntimeException('Plans are archived, not deleted.');
        });
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'currency',
        'price_per_seat_cents',
        'billing_interval',
        'min_seats',
        'max_seats',
        'trial_days',
        'grace_days',
        'is_active',
        'is_public',
        'sort_order',
        'features',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_per_seat_cents' => 'integer',
            'min_seats' => 'integer',
            'max_seats' => 'integer',
            'trial_days' => 'integer',
            'grace_days' => 'integer',
            'is_active' => 'boolean',
            'is_public' => 'boolean',
            'sort_order' => 'integer',
            'billing_interval' => BillingInterval::class,
            'features' => 'array',
        ];
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public static function defaultPlan(): ?self
    {
        $slug = PlatformSetting::get('billing.default_plan_slug');

        if ($slug === null || $slug === '') {
            return null;
        }

        return static::query()->where('slug', $slug)->where('is_active', true)->first();
    }
}
