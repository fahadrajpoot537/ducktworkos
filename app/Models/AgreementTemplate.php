<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $ulid
 * @property string $name
 * @property string $slug
 * @property string $cadence
 * @property int $interval_months
 * @property int $visits_per_year
 * @property string $included_labor_hours
 * @property int $materials_cap_cents
 * @property int $default_price_cents
 * @property int|null $sla_response_hours
 * @property string|null $exclusions
 * @property bool $is_active
 */
class AgreementTemplate extends Model
{
    use BelongsToCompany, HasPublicUlid, SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'cadence',
        'interval_months',
        'visits_per_year',
        'included_labor_hours',
        'materials_cap_cents',
        'exclusions',
        'sla_response_hours',
        'default_price_cents',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'included_labor_hours' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
