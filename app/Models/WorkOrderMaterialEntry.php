<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $ulid
 * @property string $description
 * @property string $quantity
 * @property int $unit_cost_cents
 * @property int $unit_price_cents
 * @property int $markup_bps
 * @property bool $billable
 * @property bool $taxable
 * @property string|null $client_uuid
 */
class WorkOrderMaterialEntry extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'description',
        'sku',
        'quantity',
        'unit_cost_cents',
        'unit_price_cents',
        'markup_bps',
        'billable',
        'taxable',
        'client_uuid',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'billable' => 'boolean',
            'taxable' => 'boolean',
        ];
    }
}
