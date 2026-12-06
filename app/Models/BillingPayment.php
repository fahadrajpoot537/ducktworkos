<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $company_id
 * @property int $billing_invoice_id
 * @property int $amount_cents
 * @property string $method
 * @property string|null $reference
 * @property int|null $recorded_by
 * @property string|null $provider
 * @property string $ulid
 */
class BillingPayment extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'billing_invoice_id',
        'amount_cents',
        'method',
        'reference',
        'recorded_by',
        'provider',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<BillingInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }
}
