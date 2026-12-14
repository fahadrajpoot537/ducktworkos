<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $ulid
 * @property string $name
 */
class WorkOrderChecklist extends Model
{
    use BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $fillable = ['name'];

    /**
     * @return HasMany<WorkOrderChecklistItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderChecklistItem::class);
    }
}
