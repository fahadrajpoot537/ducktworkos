<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $ulid
 * @property string $name
 * @property int $planned_amount_cents
 * @property bool $billing_milestone
 * @property string $status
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
        return ['billing_milestone' => 'boolean'];
    }
}
