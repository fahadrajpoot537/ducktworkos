<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $ulid
 * @property int $version
 * @property string $status
 * @property int $contingency_bps
 * @property int $subtotal_cents
 * @property int $total_cents
 * @property Carbon|null $locked_at
 * @property Carbon|null $approved_at
 * @property string|null $approved_by_name
 */
class ProjectEstimate extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = ['contingency_bps', 'approved_by_name'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ProjectEstimateLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ProjectEstimateLine::class);
    }
}
