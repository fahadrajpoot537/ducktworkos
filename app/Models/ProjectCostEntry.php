<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $ulid
 * @property string $category
 * @property string $description
 * @property string $quantity
 * @property int $unit_cost_cents
 * @property int $total_cents
 * @property string|null $source_type
 * @property Carbon|null $spent_on
 */
class ProjectCostEntry extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = ['category', 'description', 'vendor', 'quantity', 'unit_cost_cents', 'total_cents'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'spent_on' => 'date',
        ];
    }
}
