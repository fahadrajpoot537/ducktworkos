<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceInvoiceStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property ServiceInvoiceStatus $status
 * @property string $ulid
 * @property string $number
 * @property string $invoice_type
 * @property int $subtotal_cents
 * @property int $tax_cents
 * @property int $total_cents
 * @property int $amount_paid_cents
 * @property string $currency
 * @property string|null $void_reason
 * @property string|null $pdf_path
 * @property Carbon|null $issued_at
 * @property Carbon|null $due_at
 */
class ServiceInvoice extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['void_reason'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ServiceInvoiceStatus::class,
            'issued_at' => 'datetime',
            'due_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<ServiceInvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ServiceInvoiceItem::class);
    }

    /**
     * @return HasMany<ServicePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(ServicePayment::class);
    }
}
