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
 * @property bool $billing_milestone
 * @property string $status
 * @property int $completion_percent
 * @property Carbon|null $planned_on
 */
class ProjectMilestone extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'sequence', 'planned_amount_cents', 'status', 'completion_percent', 'billing_milestone'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'billing_milestone' => 'boolean',
            'planned_on' => 'date',
        ];
    }
}
