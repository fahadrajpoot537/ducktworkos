<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $ulid
 * @property string $name
 * @property int $sequence
 * @property int $planned_amount_cents
 * @property string $status
 * @property int $completion_percent
 * @property Carbon|null $planned_start
 * @property Carbon|null $planned_end
 */
class ProjectPhase extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'sequence', 'planned_amount_cents', 'status', 'completion_percent'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planned_start' => 'date',
            'planned_end' => 'date',
        ];
    }
}
