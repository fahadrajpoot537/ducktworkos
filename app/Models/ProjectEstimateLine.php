<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $category
 * @property string $description
 * @property string $quantity
 * @property int $unit_cost_cents
 * @property int $unit_price_cents
 * @property int $markup_bps
 * @property int $line_total_cents
 */
class ProjectEstimateLine extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'category',
        'description',
        'quantity',
        'unit_cost_cents',
        'unit_price_cents',
        'markup_bps',
        'line_total_cents',
        'sort',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
    }
}
