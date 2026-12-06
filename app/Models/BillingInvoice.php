<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property InvoiceStatus $status
 * @property int $company_id
 * @property int|null $subscription_id
 * @property string $ulid
 * @property string $number
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property int $subtotal_cents
 * @property int $tax_cents
 * @property int $total_cents
 * @property int $seats_billed
 * @property int $unit_price_cents
 * @property string $idempotency_key
 * @property Carbon|null $due_at
 * @property Carbon|null $paid_at
 */
class BillingInvoice extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'subscription_id',
        'number',
        'period_start',
        'period_end',
        'status',
        'subtotal_cents',
        'tax_cents',
        'total_cents',
        'seats_billed',
        'unit_price_cents',
        'due_at',
        'paid_at',
        'idempotency_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'period_start' => 'date',
            'period_end' => 'date',
            'subtotal_cents' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
            'seats_billed' => 'integer',
            'unit_price_cents' => 'integer',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return HasMany<BillingInvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BillingInvoiceItem::class);
    }

    /**
     * @return HasMany<BillingPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(BillingPayment::class);
    }
}
